RENAME TABLE `roles` TO `role`;
ALTER TABLE `role` CHANGE COLUMN `name` `libelle` VARCHAR(80) NOT NULL;
ALTER TABLE `users` CHANGE COLUMN `password` `password_hash` VARCHAR(255) NOT NULL;
ALTER TABLE `users` ADD COLUMN `telephone` VARCHAR(50) NULL AFTER `email`;

CREATE TABLE IF NOT EXISTS `adresse` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `rue` VARCHAR(255) NOT NULL,
    `ville` VARCHAR(120) NOT NULL,
    `code_postal` VARCHAR(32) NOT NULL,
    `pays` VARCHAR(120) NOT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_adresse_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `categorie` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `libelle` VARCHAR(120) NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `produit` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(180) NOT NULL,
    `description` TEXT NULL,
    `image` VARCHAR(255) NULL,
    `prix` DECIMAL(10, 2) NOT NULL,
    `stock` INT UNSIGNED NOT NULL DEFAULT 0,
    `epoque` VARCHAR(100) NULL,
    `etat` VARCHAR(100) NULL,
    `categorie_id` INT UNSIGNED NOT NULL,
    `actif` BOOLEAN NOT NULL DEFAULT TRUE,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_produit_categorie` FOREIGN KEY (`categorie_id`) REFERENCES `categorie` (`id`),
    CONSTRAINT `fk_produit_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `panier` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_panier_user` (`user_id`),
    CONSTRAINT `fk_panier_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `detail_panier` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `panier_id` INT UNSIGNED NOT NULL,
    `produit_id` INT UNSIGNED NOT NULL,
    `quantite` INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_detail_panier_produit` (`panier_id`, `produit_id`),
    CONSTRAINT `fk_detail_panier_panier` FOREIGN KEY (`panier_id`) REFERENCES `panier` (`id`),
    CONSTRAINT `fk_detail_panier_produit` FOREIGN KEY (`produit_id`) REFERENCES `produit` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `commande` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `adresse_id` INT UNSIGNED NOT NULL,
    `total` DECIMAL(10, 2) NOT NULL,
    `statut` VARCHAR(50) NOT NULL,
    `date_commande` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `gestionnaire_id` INT UNSIGNED NULL,
    `date_validation` DATETIME NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_commande_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
    CONSTRAINT `fk_commande_adresse` FOREIGN KEY (`adresse_id`) REFERENCES `adresse` (`id`),
    CONSTRAINT `fk_commande_gestionnaire` FOREIGN KEY (`gestionnaire_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `detail_commande` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `commande_id` INT UNSIGNED NOT NULL,
    `produit_id` INT UNSIGNED NOT NULL,
    `quantite` INT UNSIGNED NOT NULL,
    `prix_unitaire` DECIMAL(10, 2) NOT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_detail_commande_commande` FOREIGN KEY (`commande_id`) REFERENCES `commande` (`id`),
    CONSTRAINT `fk_detail_commande_produit` FOREIGN KEY (`produit_id`) REFERENCES `produit` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
