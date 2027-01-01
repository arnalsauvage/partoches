-- Migration 007 : Création des tables tag et lienchansontag (US-096)
-- Idempotente et compatible bases historiques (pas de FK vers chanson).

CREATE TABLE IF NOT EXISTS `tag` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `nom` VARCHAR(80) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `categorie` VARCHAR(50) NOT NULL DEFAULT 'Thème',
    `couleur` VARCHAR(30) NOT NULL DEFAULT 'ciel',
    `date_creation` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_tag_slug` (`slug`),
    KEY `idx_tag_categorie` (`categorie`),
    KEY `idx_tag_nom` (`nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lienchansontag` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `id_chanson` INT(11) NOT NULL,
    `id_tag` INT(11) NOT NULL,
    `date_ajout` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_chanson_tag` (`id_chanson`, `id_tag`),
    KEY `idx_lct_chanson` (`id_chanson`),
    KEY `idx_lct_tag` (`id_tag`),
    CONSTRAINT `fk_lct_tag` FOREIGN KEY (`id_tag`) REFERENCES `tag` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `tag` (`nom`, `slug`, `categorie`, `couleur`) VALUES
    ('bossa', 'bossa', 'Style', 'menthe'),
    ('rock', 'rock', 'Style', 'corail'),
    ('slow', 'slow', 'Style', 'lavande'),
    ('cœurs brisés', 'coeurs-brises', 'Thème', 'rose'),
    ('queer', 'queer', 'Thème', 'lilas'),
    ('engagé', 'engage', 'Thème', 'peche'),
    ('écolo', 'ecolo', 'Thème', 'pistache'),
    ('chanson française', 'chanson-francaise', 'Thème', 'ciel'),
    ('bestof2026', 'bestof2026', 'Sélection', 'citron');
