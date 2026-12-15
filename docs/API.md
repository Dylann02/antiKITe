# API REST des commandes

L'API partage le modèle `CommandeModel` et la base de données de l'application.
Les routes sont servies par le point d'entrée existant `public/index.php`.

## Accès et versions

L'API est publique : aucun compte, rôle ou cookie de session n'est nécessaire
pour appeler ses routes. Les réponses, y compris les erreurs, sont au format
JSON. Seuls les champs sélectionnés par le Presenter sont exposés; les
identifiants client, adresse et gestionnaire ainsi que les données personnelles
ne sont pas renvoyés.

Cette première étape expose uniquement la v1. Elle n'est pas dépréciée.
Le mécanisme `DeprecationMiddleware` peut annoncer ultérieurement une date de
dépréciation et de fin de support par les en-têtes HTTP `Deprecation` et
`Sunset` lorsqu'une version est ajoutée à `api.deprecated_versions` dans
`app/config/config.php`. Cette configuration est vide par défaut.

## Routes disponibles

| Méthode | URL | Description |
|---|---|---|
| `GET` | `/api/v1/commandes` | Liste les commandes |
| `GET` | `/api/v1/commandes/{id}` | Lit une commande |

`id` doit être un entier positif. Les méthodes d'écriture (`POST`, `PUT`,
`PATCH`, `DELETE`) ne sont pas encore implémentées : elles répondent `405`
avec `Allow: GET`. Aucune règle métier de création, de modification ou de
suppression n'est ajoutée. Toute route inexistante sous `/api` retourne aussi
un `404` JSON (`{"error":{"code":"not_found","message":"Route introuvable."}}`),
sans changer la réponse HTML des routes web inconnues.

## Exemples de requêtes

```sh
curl -i http://localhost:8000/api/v1/commandes
curl -i http://localhost:8000/api/v1/commandes/1
```

Les champs renvoyés sont sélectionnés explicitement. Les identifiants client,
d'adresse et de gestionnaire, les données personnelles et les colonnes internes
ne sont pas exposés.

## Exemples de réponses

### v1 — liste (HTTP 200)

```json
{
  "data": [
    {
      "id": 1,
      "date": "2026-12-01 10:00:00",
      "status": "En attente",
      "total": 125.5
    }
  ]
}
```

Une liste vide renvoie `{"data":[]}`.

### v1 — commande introuvable (HTTP 404)

```json
{
  "error": {
    "code": "not_found",
    "message": "Commande introuvable."
  }
}
```

## Codes HTTP

| Code | Signification |
|---|---|
| `200` | Lecture réussie |
| `201` | Ressource créée (helper prêt, aucune route de création pour l'instant) |
| `204` | Succès sans contenu (helper prêt) |
| `400` | Identifiant invalide |
| `404` | Commande introuvable |
| `405` | Méthode d'écriture non implémentée |
| `422` | Données invalides (helper prêt, aucune écriture pour l'instant) |
| `500` | Erreur interne, sans détails SQL ni détails serveur |

## Tests

L'application doit être démarrée avec `composer start`, et la base locale doit
contenir au moins une commande pour tester les lectures d'une commande
existante. Les routes et scripts de test ne nécessitent aucune connexion :

```sh
bash tests/v1.sh
```

Les scripts nécessitent `curl` et `jq`.
