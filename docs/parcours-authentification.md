# Parcours d'authentification et accès aux pages

Ce document décrit le fonctionnement actuel de la connexion AniKiTe : du chargement de l'application à la page accessible selon le rôle, y compris les contrôles du middleware, la session, les modèles PDO et les opérations disponibles dans les espaces de la boutique.

## Vue d'ensemble

```mermaid
flowchart TD
    A["public/index.php"] --> B["bootstrap.php : configuration, session, base de données"]
    B --> C["routes.php : enregistrement des routes et middleware"]
    C --> D["GET /login"]
    D --> E["AuthController::showLogin()"]
    E --> F["Vue PHP auth/login.php"]
    F --> G["POST /login : email, mot de passe, jeton CSRF"]
    G --> H{"Jeton CSRF valide ?"}
    H -- Non --> I["HTTP 400 : requête refusée"]
    H -- Oui --> J["UserModel::authenticate()"]
    J --> K{"Email et mot de passe valides ?"}
    K -- Non --> L["AuditLogModel enregistre l'action sans identifiant saisi"]
    L --> L2["Réafficher le login avec un message d'erreur"]
    K -- Oui --> M["Renouveler la session et enregistrer auth_user"]
    M --> N{"Rôle"}
    N -- visiteur --> O["/catalogue"]
    N -- utilisateur --> P["/panier"]
    N -- gestionnaire --> Q["/gestionnaire"]
    N -- admin --> R["/admin"]
    O --> S["Middleware vérifie la session et le rôle"]
    P --> S
    Q --> S
    R --> S
    S --> T["Le contrôleur de la fonctionnalité rend la vue PHP autorisée"]
```

## 1. Démarrage de l'application

Le point d'entrée est [`public/index.php`](../public/index.php). Il charge [`app/config/bootstrap.php`](../app/config/bootstrap.php), qui :

1. charge l'autoloader Composer ;
2. lit `.env`, puis fusionne ses valeurs autorisées avec `app/config/config.php` ;
3. configure Flight et ses vues PHP ;
4. charge les services et routes de l'application ;
5. démarre le routeur.

Dans [`app/config/services.php`](../app/config/services.php), l'application crée la connexion `SimplePdo` si `database.driver` est configuré, puis configure la session Flight et l'injection des dépendances.

Un jeton CSRF aléatoire est créé dans la session lorsqu'il n'en existe pas. Les routes de connexion et les pages sont déclarées dans [`app/config/routes.php`](../app/config/routes.php) uniquement si la base de données est activée. Le middleware [`SecurityHeadersMiddleware`](../app/Middleware/SecurityHeadersMiddleware.php) est appliqué au groupe de routes.

| Méthode et route | Action |
|---|---|
| `GET /` | Affiche le formulaire de connexion |
| `GET /login` | Affiche le formulaire de connexion |
| `POST /login` | Vérifie le jeton CSRF puis les identifiants |
| `POST /logout` | Vérifie le jeton CSRF puis ferme la session |

Ces routes d'authentification n'ont pas de middleware de rôle. Les en-têtes de sécurité s'appliquent tout de même au groupe.

Pour préparer une base neuve ou appliquer les migrations en attente :

```bash
php runway migrate
```

La migration SQLite [`20261207233000_create_users_and_roles.sql`](../migrations/20261207233000_create_users_and_roles.sql) crée les tables de départ `roles` et `users`, puis insère les comptes de démonstration. [`20261208110500_complete_shop_schema.sql`](../migrations/20261208110500_complete_shop_schema.sql) renomme `roles` en `role`, renomme le libellé du rôle en `libelle` et crée les tables de la boutique. [`20261208113717_add_product_image_url.sql`](../migrations/20261208113717_add_product_image_url.sql) ajoute l'URL d'image des produits. [`20261211150000_create_audit_log.sql`](../migrations/20261211150000_create_audit_log.sql) crée le journal des actions sensibles. [`20261211160000_create_order_status_history.sql`](../migrations/20261211160000_create_order_status_history.sql) crée l'historique des statuts de commande. Des migrations `.mysql.sql` correspondantes sont utilisées avec MySQL.

Le chemin SQLite défini par `DB_SQLITE_PATH` peut être absolu ou relatif à la racine du projet. Les migrations et le serveur doivent utiliser la même configuration et donc la même base.

## 2. Affichage du formulaire

`GET /login` appelle `AuthController::showLogin()`, qui rend [`app/views/auth/login.php`](../app/views/auth/login.php).

La vue reçoit notamment :

- l'URL de base de l'application ;
- l'utilisateur courant, s'il est déjà connecté ;
- le jeton CSRF de la session ;
- le message d'erreur et l'email à réafficher après un échec ;
- un indicateur autorisant l'affichage des comptes de démonstration.

Le formulaire utilise une requête `POST` vers `/login`. La vue est en PHP/HTML classique et ses valeurs dynamiques sont échappées avec `htmlspecialchars`. Les styles sont dans [`public/assets/css/app.css`](../public/assets/css/app.css).

### Comptes de démonstration

En développement avec le débogage activé (`app.env=development` et `app.debug=true`), le bas du formulaire affiche :

| Rôle | Identifiant |
|---|---|
| Visiteur | `visiteur@example.test` |
| Utilisateur | `utilisateur@example.test` |
| Gestionnaire | `gestionnaire@example.test` |
| Administrateur | `admin@example.test` |

Le mot de passe commun de ces comptes est `test`. La migration stocke un hash du mot de passe ; elle ne stocke pas le mot de passe en clair.

La section des identifiants est masquée hors du mode développement avec débogage. Cela ne remplace pas la préparation au déploiement : ces comptes sont réservés aux tests locaux et doivent être remplacés ou supprimés avant une mise en production. Le débogage doit également rester désactivé en production.

## 3. Traitement de `POST /login`

La méthode `AuthController::login()` exécute les étapes suivantes :

1. Lit `email`, `password` et `csrf_token` depuis les données de la requête.
2. Compare le jeton envoyé avec celui de la session au moyen de `hash_equals`.
   - S'il est absent ou invalide, la requête s'arrête avec HTTP 400.
3. Appelle [`User::authenticate()`](../app/Model/User.php).
4. En cas d'identifiants incorrects, enregistre une action `login_failed` sans conserver l'adresse saisie, puis réaffiche le formulaire avec le message « Identifiant ou mot de passe incorrect. ».
5. En cas de succès :
   - renouvelle l'identifiant de session (`regenerate(true)`) ;
   - stocke dans `auth_user` l'identifiant, le nom, l'email et le rôle ;
   - génère et stocke un nouveau jeton CSRF ;
   - redirige l'utilisateur selon son rôle.

Le modèle `User` normalise l'email (suppression des espaces et passage en minuscules), charge l'utilisateur et son rôle associé, puis valide le mot de passe avec `password_verify`. Le mot de passe n'est pas ajouté à `auth_user`. Les accès SQL se trouvent dans les modèles ; les contrôleurs appellent leurs méthodes.

### Données utilisées pour l'authentification

- `role` contient le libellé du rôle (`visiteur`, `utilisateur`, `gestionnaire` ou `admin`).
- `users` contient `nom`, `prenom`, `email`, le hash du mot de passe et `role_id`.
- `users.role_id` référence `role.id`. C'est le libellé du rôle lié qui est enregistré dans `auth_user` après authentification.
- Le modèle charge l'utilisateur puis son rôle associé ; une table manquante provoque donc une erreur SQL avant même la validation du mot de passe.

### Redirections après connexion

| Rôle retourné par la base | Destination |
|---|---|
| `visiteur` | `/catalogue` |
| `utilisateur` | `/panier` |
| `gestionnaire` | `/gestionnaire` |
| `admin` | `/admin` |

Un rôle non reconnu par cette table de redirection revient à `/login`. Il doit également être considéré comme non autorisé par le middleware.

## 4. Routes et restrictions d'accès

Toutes les pages protégées sont contrôlées côté serveur. Les liens cachés dans la navigation ne constituent pas une protection : un utilisateur peut saisir directement une URL, et le middleware doit quand même refuser l'accès.

| Route | Middleware d'accès | Rôles autorisés |
|---|---|---|
| `GET /catalogue` | `AuthMiddleware` | `visiteur`, `utilisateur`, `gestionnaire`, `admin` |
| `GET /panier` | `PanierAccessMiddleware` | `utilisateur` |
| `POST /panier/ajouter` | `PanierAccessMiddleware` | `utilisateur` |
| `POST /panier/quantite` | `PanierAccessMiddleware` | `utilisateur` |
| `POST /panier/retirer` | `PanierAccessMiddleware` | `utilisateur` |
| `GET /gestionnaire` | `ManagerAccessMiddleware` | `gestionnaire` |
| `POST /gestionnaire/produits` | `ManagerAccessMiddleware` | `gestionnaire` |
| `POST /gestionnaire/commandes/valider` | `ManagerAccessMiddleware` | `gestionnaire` |
| `GET /admin` | `AdminAccessMiddleware` | `admin` |
| `GET /admin/journal` | `AdminAccessMiddleware` | `admin` |
| `GET /admin/commande?id=…` | `AdminAccessMiddleware` | `admin` |
| `POST /admin/utilisateurs/role` | `AdminAccessMiddleware` + CSRF | `admin` |
| `POST /admin/produits/supprimer-definitivement` | `AdminAccessMiddleware` + CSRF | `admin` |

Les trois middlewares spécialisés héritent de [`AuthMiddleware`](../app/Middleware/AuthMiddleware.php) et remplacent sa liste de rôles autorisés :

- [`PanierAccessMiddleware`](../app/Middleware/PanierAccessMiddleware.php) autorise uniquement `utilisateur` ;
- [`ManagerAccessMiddleware`](../app/Middleware/ManagerAccessMiddleware.php) autorise uniquement `gestionnaire` ;
- [`AdminAccessMiddleware`](../app/Middleware/AdminAccessMiddleware.php) autorise uniquement `admin`.

Pour chaque route protégée, le middleware :

1. lit `auth_user` dans la session ;
2. redirige vers `/login` si `auth_user` est absent ou n'est pas un tableau ;
3. relit le rôle courant en base à partir de l'identifiant de l'utilisateur et synchronise la session ; un compte supprimé ou invalide est déconnecté ;
4. renvoie HTTP 403 si le rôle courant est inconnu ou interdit pour cette route ; sinon, laisse le contrôleur continuer.

Le catalogue accepte les quatre rôles connus, mais il n'est pas accessible sans connexion. Cette vérification en base fait également appliquer immédiatement une rétrogradation de rôle aux sessions déjà ouvertes.

## 5. Rendu des pages

Après l'autorisation, un contrôleur spécialisé choisit la vue à rendre et lui transmet l'utilisateur de session :

| Route | Vue |
|---|---|
| `/catalogue` | `CatalogueController` → `app/views/shop/catalogue.php` |
| `/panier` | `PanierController` → `app/views/shop/panier.php` |
| `/gestionnaire` | `GestionnaireController` → `app/views/shop/manager.php` |
| `/admin` | `AdminController` → `app/views/shop/admin.php` |
| `/admin/journal` | `AdminController` → `app/views/shop/admin-journal.php` |
| `/admin/commande?id=…` | `AdminController` → `app/views/shop/admin-order.php` |

La navigation de [`app/views/partials/header.php`](../app/views/partials/header.php) affiche le catalogue à tous les utilisateurs connectés et masque les liens spécifiques selon le rôle. Cette logique améliore l'interface, mais les middlewares restent l'autorité pour l'accès réel.

### Modèles liés aux tables

Les modèles sont des classes PDO simples qui reçoivent la connexion partagée par injection. Ils utilisent des requêtes préparées et retournent des lignes associatives ; les contrôleurs ne contiennent pas de SQL. Il n'y a pas de couche de services métier.

| Modèle | Table |
|---|---|
| [`RoleModel`](../app/Model/RoleModel.php) | `role` |
| [`UserModel`](../app/Model/UserModel.php) | `users` |
| [`AuditLogModel`](../app/Model/AuditLogModel.php) | `audit_log` |
| [`AdresseModel`](../app/Model/AdresseModel.php) | `adresse` |
| [`CategorieModel`](../app/Model/CategorieModel.php) | `categorie` |
| [`ProduitModel`](../app/Model/ProduitModel.php) | `produit` |
| [`PanierModel`](../app/Model/PanierModel.php) | `panier` |
| [`DetailPanierModel`](../app/Model/DetailPanierModel.php) | `detail_panier` |
| [`CommandeModel`](../app/Model/CommandeModel.php) | `commande` |
| [`OrderStatusHistoryModel`](../app/Model/OrderStatusHistoryModel.php) | `historique_statut_commande` |
| [`DetailCommandeModel`](../app/Model/DetailCommandeModel.php) | `detail_commande` |
| [`PostModel`](../app/Model/PostModel.php) | `posts` |

### Espace gestionnaire

`GET /gestionnaire` appelle `GestionnaireController::index()`. Le contrôleur demande à `CategorieModel::allForSelect()` les catégories du formulaire et à `CommandeModel::managerOverview()` les totaux par statut et les cinq commandes récentes. La vue [`app/views/shop/manager.php`](../app/views/shop/manager.php) n'accède pas à la base et échappe toutes les valeurs affichées.

- `POST /gestionnaire/produits` vérifie le jeton CSRF et les champs, vérifie que la catégorie existe, puis appelle `ProduitModel::createForManager()`. Le produit est associé à l'identifiant du gestionnaire connecté et est activé à la création.
- `POST /gestionnaire/commandes/valider` vérifie le jeton CSRF, puis appelle `CommandeModel::validateForManager()`. Seule une commande « En attente » peut passer à « Validée » ; l'identifiant du gestionnaire et la date de validation sont enregistrés.
- `POST /gestionnaire/commandes/expedier` ne permet que la transition « Validée » → « Expédiée ».
- La création enregistre l’état initial « En attente ». Les transitions autorisées (« En attente » → « Validée » → « Expédiée ») et leur historique sont appliqués ensemble dans une transaction ; une transition refusée n’ajoute aucune entrée.
- Les deux POST sont dans le groupe protégé par `ManagerAccessMiddleware` et exigent un jeton CSRF. Après une opération réussie, ils redirigent vers le tableau de bord et affichent un message temporaire en session ; une erreur de saisie réaffiche le formulaire avec les valeurs fournies.

Le catalogue et le panier utilisent les modèles `ProduitModel` et `PanierModel`. Les opérations d'ajout, de changement de quantité et de retrait du panier restent protégées par le middleware utilisateur et le jeton CSRF. Le tableau de bord admin charge ses indicateurs depuis `AdminDashboardModel`.

L’administrateur peut modifier le rôle d’un autre utilisateur depuis `/admin`.
La mise à jour et l’entrée `role_changed` sont enregistrées dans la même
transaction. Les suppressions/archivages de produits sont journalisés avec
l’initiateur et le nom du produit. Le journal `/admin/journal` est paginé et
filtrable par action, utilisateur et date ; les actions réussies ne contiennent
aucun mot de passe, jeton ou adresse e-mail de connexion.

Le détail d’une commande et son historique des statuts sont accessibles
uniquement à l’administrateur depuis le tableau de bord. L’historique est
chronologique et identifie l’utilisateur à l’origine de chaque changement.

## 6. Déconnexion

La déconnexion utilise `POST /logout` et le même jeton CSRF :

1. un jeton invalide entraîne HTTP 400 ;
2. `auth_user` est supprimé de la session ;
3. l'identifiant de session est renouvelé et un nouveau jeton CSRF est enregistré ;
4. l'utilisateur est redirigé vers `/login`.

Le formulaire de déconnexion est présent dans l'en-tête des pages connectées.

## 7. Cas fréquents à diagnostiquer

### Erreur `no such table: users`

L'application et la commande de migration doivent pointer vers la même base. Vérifier `DB_DRIVER`, `DB_SQLITE_PATH` ou les paramètres de connexion MySQL, puis lancer `php runway migrate` depuis la racine du projet. Un chemin SQLite relatif est résolu depuis cette racine, pas depuis le répertoire courant du serveur.

Si la migration apparaît déjà comme appliquée dans `_migrations` alors que la table manque, ne supprimez pas la base à l'aveugle : vérifiez d'abord le fichier de base réellement utilisé et l'état de `_migrations`.

### Identifiants refusés

- Confirmer que la migration des rôles et utilisateurs a été appliquée sur la base utilisée par l'application.
- Vérifier l'email (le modèle ignore la casse et les espaces extérieurs).
- Pour la démonstration locale, utiliser le mot de passe `test`.

### Redirection vers `/login`

La route protégée n'a pas trouvé d'identité `auth_user` dans la session. Se reconnecter, puis vérifier que le navigateur conserve les cookies de session.

### Réponse HTTP 403

La session existe, mais son rôle n'est pas autorisé pour la route demandée. Utiliser le compte correspondant au rôle ou retourner vers la page permise.

## Fichiers principaux

- Routes et groupes de middleware : [`app/config/routes.php`](../app/config/routes.php)
- Authentification, redirections et déconnexion : [`app/Controller/AuthController.php`](../app/Controller/AuthController.php)
- Recherche utilisateur et vérification du mot de passe : [`app/Model/UserModel.php`](../app/Model/UserModel.php)
- Modèles de la boutique : [`app/Model/`](../app/Model)
- Catalogue : [`app/Controller/CatalogueController.php`](../app/Controller/CatalogueController.php)
- Panier : [`app/Controller/PanierController.php`](../app/Controller/PanierController.php)
- Espace gestionnaire : [`app/Controller/GestionnaireController.php`](../app/Controller/GestionnaireController.php)
- Tableau de bord administrateur : [`app/Controller/AdminController.php`](../app/Controller/AdminController.php)
- Journal des actions : [`app/Model/AuditLogModel.php`](../app/Model/AuditLogModel.php), [`app/views/shop/admin-journal.php`](../app/views/shop/admin-journal.php)
- Contrôle d'accès général : [`app/Middleware/AuthMiddleware.php`](../app/Middleware/AuthMiddleware.php)
- Contrôles de rôle : [`app/Middleware/PanierAccessMiddleware.php`](../app/Middleware/PanierAccessMiddleware.php), [`app/Middleware/ManagerAccessMiddleware.php`](../app/Middleware/ManagerAccessMiddleware.php), [`app/Middleware/AdminAccessMiddleware.php`](../app/Middleware/AdminAccessMiddleware.php)
- Comptes et tables de démonstration : [`migrations/20261207233000_create_users_and_roles.sql`](../migrations/20261207233000_create_users_and_roles.sql)
- Tests des redirections : [`tests/Unit/AuthControllerTest.php`](../tests/Unit/AuthControllerTest.php)
- Tests d'accès par rôle : [`tests/Unit/RoleAccessMiddlewareTest.php`](../tests/Unit/RoleAccessMiddlewareTest.php)
