-- Migration 008 : Création de la table api_key pour les clés API homelab / IA (US-097)
-- Idempotente et compatible bases historiques (pas de FK vers utilisateur).

CREATE TABLE IF NOT EXISTS `api_key` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `key_prefix` VARCHAR(24) NOT NULL,
    `key_hash` CHAR(64) NOT NULL,
    `scopes` TEXT NOT NULL,
    `user_id` INT(11) NOT NULL DEFAULT 1,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `last_used_at` DATETIME NULL DEFAULT NULL,
    `last_used_ip` VARCHAR(45) NULL DEFAULT NULL,
    `usage_count` INT(11) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_api_key_prefix` (`key_prefix`),
    UNIQUE KEY `uniq_api_key_hash` (`key_hash`),
    KEY `idx_api_key_active` (`is_active`),
    KEY `idx_api_key_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
