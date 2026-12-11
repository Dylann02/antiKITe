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

INSERT INTO produit
    (nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by)
SELECT 'Pendule cartel Louis XV', 'Pendule ancienne en bois sculpté et doré.',
       1850.00, 1, 'XVIIIe siècle', 'Bon état', c.id, 1, u.id
FROM categorie c JOIN users u ON u.email = 'gestionnaire@example.test'
WHERE c.libelle = 'Horlogerie';

INSERT INTO produit
    (nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by)
SELECT 'Fauteuil médaillon Louis XVI', 'Fauteuil en bois sculpté, tissu récemment restauré.',
       1450.00, 2, 'XVIIIe siècle', 'Restauré', c.id, 1, u.id
FROM categorie c JOIN users u ON u.email = 'gestionnaire@example.test'
WHERE c.libelle = 'Mobilier';

INSERT INTO produit
    (nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by)
SELECT 'Vase couvert en porcelaine', 'Vase décoratif à motifs floraux peints à la main.',
       720.00, 1, 'XIXe siècle', 'Très bon état', c.id, 1, u.id
FROM categorie c JOIN users u ON u.email = 'gestionnaire@example.test'
WHERE c.libelle = 'Céramique';

INSERT INTO produit
    (nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by)
SELECT 'Service à thé en argent', 'Ensemble comprenant théière, sucrier et pot à lait.',
       890.00, 1, 'XIXe siècle', 'Bon état', c.id, 1, u.id
FROM categorie c JOIN users u ON u.email = 'gestionnaire@example.test'
WHERE c.libelle = 'Argenterie';

INSERT INTO produit
    (nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by)
SELECT 'Lampe Art déco en opaline', 'Lampe à poser avec abat-jour en opaline.',
       540.00, 2, 'Années 1930', 'Très bon état', c.id, 1, u.id
FROM categorie c JOIN users u ON u.email = 'gestionnaire@example.test'
WHERE c.libelle = 'Luminaires';

INSERT INTO produit
    (nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by)
SELECT 'Globe terrestre sur pied', 'Globe ancien monté sur un pied en bois.',
       1120.00, 1, 'XIXe siècle', 'Bon état', c.id, 1, u.id
FROM categorie c JOIN users u ON u.email = 'gestionnaire@example.test'
WHERE c.libelle = 'Curiosités';