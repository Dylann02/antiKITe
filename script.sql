
-- Table des rôles
CREATE TABLE IF NOT EXISTS roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    description TEXT
);

-- Table des utilisateurs
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    prenom TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password TEXT NOT NULL,
    role_id INTEGER NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (role_id) REFERENCES roles(id)
);

-- Activer les clés étrangères
PRAGMA foreign_keys = ON;

INSERT OR IGNORE INTO roles (name, description) VALUES
    ('visiteur', 'Accès aux pages publiques'),
    ('utilisateur', 'Accès aux pages privées'),
    ('gestionnaire', 'Accès aux pages privées'),
    ('admin', 'Accès aux pages privées');

INSERT INTO users (nom, prenom, email, password, role_id)
SELECT 'Visiteur', 'Compte', 'visiteur@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       id FROM roles WHERE name = 'visiteur'
       AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'visiteur@example.test');

INSERT INTO users (nom, prenom, email, password, role_id)
SELECT 'Utilisateur', 'Compte', 'utilisateur@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       id FROM roles WHERE name = 'utilisateur'
       AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'utilisateur@example.test');

INSERT INTO users (nom, prenom, email, password, role_id)
SELECT 'Gestionnaire', 'Compte', 'gestionnaire@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       id FROM roles WHERE name = 'gestionnaire'
       AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'gestionnaire@example.test');

INSERT INTO users (nom, prenom, email, password, role_id)
SELECT 'Admin', 'Compte', 'admin@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       id FROM roles WHERE name = 'admin'
       AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'admin@example.test');
