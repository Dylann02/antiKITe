CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(80) NOT NULL,
    `description` VARCHAR(255) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_roles_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(120) NOT NULL,
    `prenom` VARCHAR(120) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `role_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `roles` (`name`, `description`) VALUES
    ('visiteur', 'Accès aux pages publiques'),
    ('utilisateur', 'Accès aux pages privées'),
    ('gestionnaire', 'Accès aux pages privées'),
    ('admin', 'Accès aux pages privées');

INSERT INTO `users` (`nom`, `prenom`, `email`, `password`, `role_id`)
SELECT 'Visiteur', 'Compte', 'visiteur@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       `roles`.`id`
FROM `roles`
WHERE `roles`.`name` = 'visiteur'
  AND NOT EXISTS (SELECT 1 FROM `users` WHERE `email` = 'visiteur@example.test');

INSERT INTO `users` (`nom`, `prenom`, `email`, `password`, `role_id`)
SELECT 'Utilisateur', 'Compte', 'utilisateur@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       `roles`.`id`
FROM `roles`
WHERE `roles`.`name` = 'utilisateur'
  AND NOT EXISTS (SELECT 1 FROM `users` WHERE `email` = 'utilisateur@example.test');

INSERT INTO `users` (`nom`, `prenom`, `email`, `password`, `role_id`)
SELECT 'Gestionnaire', 'Compte', 'gestionnaire@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       `roles`.`id`
FROM `roles`
WHERE `roles`.`name` = 'gestionnaire'
  AND NOT EXISTS (SELECT 1 FROM `users` WHERE `email` = 'gestionnaire@example.test');

INSERT INTO `users` (`nom`, `prenom`, `email`, `password`, `role_id`)
SELECT 'Admin', 'Compte', 'admin@example.test',
       '$2y$12$Kd/CIGglEBeTkobjLntxM.yvSRG/zH0ua9Ag.Uk.aMwtxRWQMeaDK',
       `roles`.`id`
FROM `roles`
WHERE `roles`.`name` = 'admin'
  AND NOT EXISTS (SELECT 1 FROM `users` WHERE `email` = 'admin@example.test');
