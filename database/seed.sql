INSERT OR IGNORE INTO role (libelle) VALUES
    ('visiteur'),
    ('utilisateur'),
    ('gestionnaire'),
    ('admin');

INSERT INTO users (nom, prenom, email, password_hash, role_id)
SELECT 'Visiteur', 'Compte', 'visiteur@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       role.id
FROM role
WHERE role.libelle = 'visiteur'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'visiteur@example.test');

INSERT INTO users (nom, prenom, email, password_hash, role_id)
SELECT 'Utilisateur', 'Compte', 'utilisateur@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       role.id
FROM role
WHERE role.libelle = 'utilisateur'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'utilisateur@example.test');

INSERT INTO users (nom, prenom, email, password_hash, role_id)
SELECT 'Gestionnaire', 'Compte', 'gestionnaire@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       role.id
FROM role
WHERE role.libelle = 'gestionnaire'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'gestionnaire@example.test');

INSERT INTO users (nom, prenom, email, password_hash, role_id)
SELECT 'Administrateur', 'Compte', 'admin@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       role.id
FROM role
WHERE role.libelle = 'admin'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'admin@example.test');

INSERT INTO categorie (libelle)
SELECT 'Horlogerie'
WHERE NOT EXISTS (SELECT 1 FROM categorie WHERE libelle = 'Horlogerie');

INSERT INTO categorie (libelle)
SELECT 'Céramique'
WHERE NOT EXISTS (SELECT 1 FROM categorie WHERE libelle = 'Céramique');

INSERT INTO categorie (libelle)
SELECT 'Luminaires'
WHERE NOT EXISTS (SELECT 1 FROM categorie WHERE libelle = 'Luminaires');

INSERT INTO categorie (libelle)
SELECT 'Miroirs'
WHERE NOT EXISTS (SELECT 1 FROM categorie WHERE libelle = 'Miroirs');

INSERT INTO categorie (libelle)
SELECT 'Argenterie'
WHERE NOT EXISTS (SELECT 1 FROM categorie WHERE libelle = 'Argenterie');

INSERT INTO categorie (libelle)
SELECT 'Mobilier'
WHERE NOT EXISTS (SELECT 1 FROM categorie WHERE libelle = 'Mobilier');

INSERT INTO categorie (libelle)
SELECT 'Curiosités'
WHERE NOT EXISTS (SELECT 1 FROM categorie WHERE libelle = 'Curiosités');

INSERT INTO produit (nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by)
SELECT 'Pendule cartel Louis XV', 'Pendule ancienne de style Louis XV.', 1850.00, 1, 'XVIIIe',
       'Bon état', categorie.id, 1, users.id
FROM categorie
INNER JOIN role ON role.libelle = 'admin'
INNER JOIN users ON users.role_id = role.id
WHERE categorie.libelle = 'Horlogerie'
  AND NOT EXISTS (SELECT 1 FROM produit WHERE nom = 'Pendule cartel Louis XV');

INSERT INTO produit (nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by)
SELECT 'Vase couvert Sèvres bleu cobalt', 'Vase décoratif en céramique.', 1290.00, 1, 'XIXe',
       'Très bon état', categorie.id, 1, users.id
FROM categorie
INNER JOIN role ON role.libelle = 'admin'
INNER JOIN users ON users.role_id = role.id
WHERE categorie.libelle = 'Céramique'
  AND NOT EXISTS (SELECT 1 FROM produit WHERE nom = 'Vase couvert Sèvres bleu cobalt');

