-- 000_align_legacy_schema.sql
-- Alignement idempotent d'un schéma historique Partoches v1 (ex: Top 5) vers le socle v2 (Canopée).
-- Sûr à exécuter aussi bien sur une base v1 que sur une base v2 déjà à jour.

-- 1. Table chanson : colonnes cover, publication, tonalite_originale
ALTER TABLE `chanson`
  ADD COLUMN IF NOT EXISTS `cover` VARCHAR(255) DEFAULT NULL AFTER `tonalite`,
  ADD COLUMN IF NOT EXISTS `publication` TINYINT(1) DEFAULT 1 AFTER `cover`,
  ADD COLUMN IF NOT EXISTS `tonalite_originale` VARCHAR(3) DEFAULT NULL AFTER `publication`;

-- 2. Table strum : colonnes nom, swing
ALTER TABLE `strum`
  ADD COLUMN IF NOT EXISTS `nom` VARCHAR(255) DEFAULT NULL AFTER `strum`,
  ADD COLUMN IF NOT EXISTS `swing` VARCHAR(50) DEFAULT 'non' AFTER `description`;

-- 3. Table utilisateur : élargissement des colonnes char(64) héritées vers varchar(255)
ALTER TABLE `utilisateur`
  MODIFY COLUMN `login` VARCHAR(255) NOT NULL,
  MODIFY COLUMN `mdp` VARCHAR(255) NOT NULL,
  MODIFY COLUMN `prenom` VARCHAR(255) DEFAULT NULL,
  MODIFY COLUMN `nom` VARCHAR(255) DEFAULT NULL,
  MODIFY COLUMN `image` VARCHAR(255) DEFAULT 'utilisateur/defaut.png';

-- 4. Table document : élargissement nom & version
ALTER TABLE `document`
  MODIFY COLUMN `nom` VARCHAR(255) NOT NULL,
  MODIFY COLUMN `version` INT(11) DEFAULT 1;

-- 5. Table songbook : élargissement nom, description (tinytext -> text), image
ALTER TABLE `songbook`
  MODIFY COLUMN `nom` VARCHAR(255) NOT NULL,
  MODIFY COLUMN `description` TEXT DEFAULT NULL,
  MODIFY COLUMN `image` VARCHAR(255) DEFAULT NULL;

-- 6. Table media : datePub en datetime
ALTER TABLE `media`
  MODIFY COLUMN `datePub` DATETIME DEFAULT CURRENT_TIMESTAMP;

-- 7. Table lienurl : alignement de la casse nomtable -> nomTable et idtable -> idTable (critique pour fetch_assoc PHP)
SET @dbname = DATABASE();

SET @stmt_nomtable = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = 'lienurl'
     AND BINARY COLUMN_NAME = 'nomtable') > 0,
  "ALTER TABLE `lienurl` CHANGE COLUMN `nomtable` `nomTable` VARCHAR(255) DEFAULT 'chanson'",
  "SELECT 1"
));
PREPARE stmt1 FROM @stmt_nomtable;
EXECUTE stmt1;
DEALLOCATE PREPARE stmt1;

SET @stmt_idtable = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = 'lienurl'
     AND BINARY COLUMN_NAME = 'idtable') > 0,
  "ALTER TABLE `lienurl` CHANGE COLUMN `idtable` `idTable` INT(11) DEFAULT NULL",
  "SELECT 1"
));
PREPARE stmt2 FROM @stmt_idtable;
EXECUTE stmt2;
DEALLOCATE PREPARE stmt2;

ALTER TABLE `lienurl`
  MODIFY COLUMN `type` VARCHAR(50) DEFAULT NULL;

-- 8. Normalisation propre des types dans lienurl (vidéo / Video / Vidéo  -> Vidéo, URL égarée dans type -> Vidéo)
UPDATE `lienurl`
SET `type` = 'Vidéo'
WHERE LOWER(TRIM(`type`)) IN ('video', 'vidéo')
   OR `type` LIKE 'http%youtube%'
   OR `type` LIKE 'http%youtu.be%';

-- 9. Table lienstrumchanson : élargissement de ordre (tinyint -> int)
ALTER TABLE `lienstrumchanson`
  MODIFY COLUMN `ordre` INT(11) DEFAULT 0;
