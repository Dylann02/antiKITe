CREATE TABLE IF NOT EXISTS `historique_statut_commande` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `commande_id` INT UNSIGNED NOT NULL,
    `ancien_statut` VARCHAR(50) NULL,
    `nouveau_statut` VARCHAR(50) NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `date_changement` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_historique_statut_commande_order_date` (`commande_id`, `date_changement`, `id`),
    CONSTRAINT `fk_historique_statut_commande_order`
        FOREIGN KEY (`commande_id`) REFERENCES `commande` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_historique_statut_commande_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
