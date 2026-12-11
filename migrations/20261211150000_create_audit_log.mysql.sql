CREATE TABLE IF NOT EXISTS `audit_log` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `action` VARCHAR(40) NOT NULL,
    `actor_user_id` INT UNSIGNED NULL,
    `target_user_id` INT UNSIGNED NULL,
    `product_id` INT UNSIGNED NULL,
    `product_name` VARCHAR(180) NULL,
    `old_role` VARCHAR(80) NULL,
    `new_role` VARCHAR(80) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_log_created_at` (`created_at`),
    KEY `idx_audit_log_action` (`action`),
    KEY `idx_audit_log_actor_user_id` (`actor_user_id`),
    KEY `idx_audit_log_target_user_id` (`target_user_id`),
    CONSTRAINT `fk_audit_log_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_audit_log_target` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_audit_log_product` FOREIGN KEY (`product_id`) REFERENCES `produit` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
