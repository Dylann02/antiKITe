# antiKITe

Application de vente d’antiquités réalisée avec PHP et FlightPHP. Elle propose
un catalogue, un panier, la gestion des commandes et des espaces selon le rôle
de l’utilisateur.

## Prérequis

- PHP avec les extensions PDO et PDO SQLite
- Composer
- SQLite, pour exécuter les scripts SQL (`sqlite3`)

## Installation et lancement

Depuis la racine du projet, installez les dépendances, créez la base et
chargez les données de démonstration :

```bash
composer install
cp .env.example .env
sqlite3 database.sqlite < database/schema.sql
sqlite3 database.sqlite < database/seed.sql
composer start
```

Ouvrez ensuite [http://localhost:8000](http://localhost:8000). Le serveur
utilise la base SQLite `database.sqlite` par défaut. Le script de données évite
de réinsérer les comptes et les exemples déjà présents.

Pour utiliser un autre fichier SQLite, modifiez `DB_SQLITE_PATH` dans `.env`.
Les chemins relatifs sont résolus depuis la racine du projet.

## Comptes de démonstration

Les comptes ci-dessous ont tous le mot de passe `test` :

| Rôle | Adresse e-mail |
|---|---|
| Visiteur | `visiteur@example.test` |
| Utilisateur | `utilisateur@example.test` |
| Gestionnaire | `gestionnaire@example.test` |
| Administrateur | `admin@example.test` |

Ces comptes sont réservés au développement local. Ne les utilisez pas en
production.

## Principales pages

- `/login` : connexion
- `/catalogue` : catalogue des antiquités
- `/panier` : panier et commandes de l’utilisateur
- `/gestionnaire` : gestion des produits et des commandes
- `/admin` : tableau de bord administrateur
- `/admin/journal` : journal paginé des actions sensibles, réservé à l’administrateur
- `/admin/commande?id=<id>` : détail et chronologie des statuts d’une commande, réservé à l’administrateur

L’accès aux pages est déterminé par le rôle du compte connecté.

Le journal conserve les connexions échouées, les suppressions ou archivages de
produits et les changements de rôle. Il ne contient ni mot de passe, ni jeton,
ni adresse e-mail tentée. Depuis `/admin`, un administrateur peut également
attribuer un rôle à un autre compte ; cette opération est journalisée.

Les statuts suivent les transitions serveur `En attente → Validée → Expédiée`.
L’état initial et chaque transition sont historisés avec l’utilisateur et la
date, puis affichés chronologiquement dans le détail admin de la commande.

## Base de données

- [`database/schema.sql`](database/schema.sql) crée les tables et leurs relations.
- [`database/seed.sql`](database/seed.sql) ajoute les rôles, les comptes de
  démonstration, les catégories et des produits d’exemple.

Pour reconstruire la base de développement à partir de zéro, sauvegardez ou
renommez d’abord `database.sqlite`, puis relancez les deux commandes `sqlite3`
de la section Installation et lancement. Les migrations Runway constituent
une autre méthode d’évolution de la base ; ne les appliquez pas sur une base
créée directement avec `database/schema.sql`.

Les modèles de l’application sont des classes PDO avec des requêtes préparées.
Les contrôleurs sont séparés par fonctionnalité ; il n’y a pas de couche de
services métier.

### Suppression des produits

Le retrait d’un produit par un gestionnaire est logique : `deleted_at` est
renseigné, le produit disparaît du catalogue et ses lignes de panier sont
retirées. Les détails de commande sont conservés comme historique. La
suppression définitive est réservée à l’espace administrateur et est bloquée
tant qu’un détail de commande référence le produit. Les produits archivés
restent visibles à l’administrateur pour cette opération.

La table `audit_log` est créée par le schéma SQLite et par la migration
Runway `20261211150000_create_audit_log`. Pour une base Runway existante,
appliquez les migrations en attente avec `php runway migrate`.

Pour une base existante gérée par Runway, appliquez la migration avec
`php runway migrate`. Pour une base créée avec `database/schema.sql`, la colonne
est ajoutée par le schéma ; ne lancez pas ensuite les migrations sur cette base.

## Tests

```bash
composer test
composer analyse
# ou les deux
composer check
```
