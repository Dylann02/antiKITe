#!/usr/bin/env bash
set -eu

BASE_URL=${BASE_URL:-http://localhost:8000}
BASE_URL=${BASE_URL%/}

response_body=$(mktemp)
response_headers=$(mktemp)
trap 'rm -f "$response_body" "$response_headers"' EXIT

request_and_assert() {
    expected_status=$1
    path=$2
    json_expression=$3
    method=${4:-GET}
    data=${5:-}
    extra_header_args=()
    if [ -n "$data" ]; then
        extra_header_args+=('-H' 'Content-Type: application/json')
    fi
    curl_args=(-sS -D "$response_headers" -o "$response_body" -w '%{http_code}' -X "$method")
    if [ -n "$data" ]; then
        curl_args+=('-d' "$data")
    fi
    actual_status=$(curl "${curl_args[@]}" "${extra_header_args[@]}" "$BASE_URL$path")

    if [ "$actual_status" != "$expected_status" ]; then
        echo "$path returned HTTP $actual_status; expected $expected_status." >&2
        cat "$response_body" >&2
        exit 1
    fi
}

assert_json_response() {
    path=$1
    json_expression=$2
    if ! grep -qi '^Content-Type:[[:space:]]*application/json' "$response_headers"; then
        echo "$path did not return an application/json Content-Type." >&2
        exit 1
    fi
    if ! jq -e "$json_expression" "$response_body" >/dev/null; then
        echo "$path did not return the expected valid JSON." >&2
        cat "$response_body" >&2
        exit 1
    fi
}

assert_header_matches() {
    header_pattern=$1
    if ! grep -Ei "$header_pattern" "$response_headers"; then
        echo "The response did not include the expected header: $header_pattern" >&2
        exit 1
    fi
}

request_and_assert 200 /api/v1/commandes '.data | type == "array"'
assert_json_response /api/v1/commandes '.data | type == "array"'
assert_header_matches '^Deprecation:[[:space:]]*true'
assert_header_matches '^Sunset:[[:space:]]*Wed, 30 Jun 2027 23:59:59 GMT'
assert_header_matches '^Link:[[:space:]]*</api/v2/commandes>; rel="successor-version"'
existing_id=$(jq -r '.data[0].id // empty' "$response_body")
if [ -z "$existing_id" ]; then
    echo "No orders are available. Seed at least one order to test the existing-order route." >&2
    exit 1
fi
missing_id=2147483647
while jq -e --argjson id "$missing_id" 'any(.data[]; .id == $id)' "$response_body" >/dev/null; do
    missing_id=$((missing_id - 1))
done

request_and_assert 200 "/api/v1/commandes/$existing_id" '.data | (.id | type == "number")'
assert_json_response "/api/v1/commandes/$existing_id" '.data | (.id | type == "number")'
request_and_assert 404 "/api/v1/commandes/$missing_id" '.erreur == "Commande introuvable."'
assert_json_response "/api/v1/commandes/$missing_id" '.erreur == "Commande introuvable."'
request_and_assert 404 /api/v1/route-inexistante '.erreur == "Route introuvable."'
assert_json_response /api/v1/route-inexistante '.erreur == "Route introuvable."'
request_and_assert 400 /api/v1/commandes/not-an-id '.erreur == "Identifiant de commande invalide."' GET
assert_json_response /api/v1/commandes/not-an-id '.erreur == "Identifiant de commande invalide."'

# POST /api/v1/commandes — création (201 + Location)
request_and_assert 201 /api/v1/commandes '' POST '{"client":"Rakoto","montant":15000,"statut":"en_attente","date_cmd":"2026-12-15"}'
assert_header_matches '^Location:[[:space:]]*/api/v1/commandes/[0-9]+'
created_id=$(grep -i '^Location:' "$response_headers" | sed 's#.*/commandes/##' | tr -d '\r\n ')
if [ -z "$created_id" ] || [ "$created_id" = "$existing_id" ]; then
    echo "The Location header did not expose a usable new order id." >&2
    exit 1
fi
if ! jq -e '.data.id == '"$created_id" "$response_body" >/dev/null 2>&1; then
    echo "The created-order response did not echo the new resource." >&2
    cat "$response_body" >&2
    exit 1
fi

request_and_assert 400 /api/v1/commandes '.erreur == "Corps JSON invalide."' POST '{"client":'
assert_json_response /api/v1/commandes '.erreur == "Corps JSON invalide."'
request_and_assert 400 /api/v1/commandes '.erreur == "client : obligatoire ; montant : entier positif attendu"' POST '{}'
assert_json_response /api/v1/commandes '.erreur == "client : obligatoire ; montant : entier positif attendu"'

# PUT /api/v1/commandes/@id — modification (200) puis échecs 400/404
request_and_assert 200 "/api/v1/commandes/$created_id" '' PUT '{"client":"Rakoto","montant":18000,"statut":"payee","date_cmd":"2026-12-15"}'
assert_json_response "/api/v1/commandes/$created_id" '.data.status == "Validée"'
request_and_assert 400 "/api/v1/commandes/$created_id" '.erreur == "montant : entier positif attendu"' PUT '{"montant":"abc"}'
assert_json_response "/api/v1/commandes/$created_id" '.erreur == "montant : entier positif attendu"'
request_and_assert 400 "/api/v1/commandes/$created_id" '.erreur == "statut : valeur non autorisée"' PUT '{"statut":"annulee"}'
assert_json_response "/api/v1/commandes/$created_id" '.erreur == "statut : valeur non autorisée"'
request_and_assert 400 "/api/v1/commandes/$created_id" '.erreur == "date_cmd : format AAAA-MM-JJ attendu"' PUT '{"date_cmd":"15/12/2026"}'
assert_json_response "/api/v1/commandes/$created_id" '.erreur == "date_cmd : format AAAA-MM-JJ attendu"'
request_and_assert 404 "/api/v1/commandes/$missing_id" '.erreur == "Commande introuvable."' PUT '{"montant":10}'
assert_json_response "/api/v1/commandes/$missing_id" '.erreur == "Commande introuvable."'

# DELETE /api/v1/commandes/@id — suppression (204) puis échec 404
request_and_assert 204 "/api/v1/commandes/$created_id" '' DELETE
request_and_assert 404 "/api/v1/commandes/$created_id" '.erreur == "Commande introuvable."' DELETE
assert_json_response "/api/v1/commandes/$created_id" '.erreur == "Commande introuvable."'

# Méthodes toujours non autorisées : 405 + Allow dynamique
request_and_assert 405 /api/v1/commandes '.erreur == "Méthode HTTP non autorisée."' PATCH
assert_json_response /api/v1/commandes '.erreur == "Méthode HTTP non autorisée."'
assert_header_matches '^Allow:[[:space:]]*GET, POST'
request_and_assert 405 "/api/v1/commandes/$existing_id" '.erreur == "Méthode HTTP non autorisée."' PATCH
assert_json_response "/api/v1/commandes/$existing_id" '.erreur == "Méthode HTTP non autorisée."'
assert_header_matches '^Allow:[[:space:]]*GET, PUT, DELETE'

# Une version inexistante reste un 404 JSON (géré par le notFound de l’API).
request_and_assert 404 /api/v9/commandes '.erreur == "Route introuvable."'
assert_json_response /api/v9/commandes '.erreur == "Route introuvable."'

echo "API v1 checks passed."
