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
    actual_status=$(curl -sS \
        -D "$response_headers" -o "$response_body" \
        -w '%{http_code}' -X "$method" "$BASE_URL$path")

    if [ "$actual_status" != "$expected_status" ]; then
        echo "$path returned HTTP $actual_status; expected $expected_status." >&2
        cat "$response_body" >&2
        exit 1
    fi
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

request_and_assert 200 /api/v1/commandes '.data | type == "array"'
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
request_and_assert 404 "/api/v1/commandes/$missing_id" '.error.code == "not_found"'
request_and_assert 404 /api/v1/route-inexistante '.error.message == "Route introuvable."'
request_and_assert 400 /api/v1/commandes/not-an-id '.error.code == "bad_request"'
request_and_assert 405 /api/v1/commandes '.error.code == "method_not_allowed"' POST
if ! grep -qi '^Allow:[[:space:]]*GET' "$response_headers"; then
    echo "The 405 response did not include Allow: GET." >&2
    exit 1
fi

echo "API v1 checks passed."
