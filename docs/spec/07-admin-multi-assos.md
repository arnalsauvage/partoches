# 📜 Spec Domaine 07 — Administration, Multi-Associations & Migrations

> Voir [`SPEC.md`](../../SPEC.md), `ADR-09` et `ADR-10`.

## Règles Métier (`RG-36` → `RG-42`)

- **RG-36 — Accès Administration & 8 Onglets** : `params.php` (réservé `estAdmin()`) est structuré en 8 onglets Design System sans style inline : *Général*, *Base & SQL*, *Sauvegardes*, *Santé & Audits*, *Logs*, *Diagnostic*, *Footer & Roadbook*, et *Clés API* (affiché et actionnable **uniquement** pour le super-admin `privilege >= 3` ou `loginParam`, voir [`09-api-homelab.md`](./09-api-homelab.md)).
- **RG-37 — Configuration Multi-Instances (`params.ini`, `ADR-09`)** : `FichierIni::getParamsIniPath()` résout `data/conf/params.ini` en local (Docker) comme en prod (Hostinger). Les paramètres d'instance clés sont : `titreSite`, `sousTitreSite`, `urlSite`, `logoSite`, `theme` (`canopee` par défaut ou `top5`, assaini par regex `^[a-z0-9_-]+$`), `proxyAllowedOrigin` (`none` pour désactiver), `EmailAdmin`, `display_errors` (toggle admin, `0` en production).
- **RG-38 — Thèmes Visuels Isolés** : Lorsque `theme != canopee` et que `src/public/css/theme-{theme}.css` existe, `envoieHead()` et `listeMedias.php` chargent cette feuille après le Design System de base et posent `<body class="theme-{theme}">`. Zéro impact sur l'instance par défaut Canopée.
- **RG-39 — Favicon Dynamique Hors Git (`ADR-10`)** : `AdminService::generateFaviconFromLogo()` (action AJAX `regenere_favicon`) redimensionne `images/navigation/{logoSite}` via GD (avec transparence) vers `data/site/favicon.png` (64×64) et `data/site/apple-touch-icon.png` (180×180). `data/site/` est exclu de Git et du déploiement FTP ; `getFaviconTagsHtml()` le sert en priorité avec `?v=filemtime`.
- **RG-40 — Moteur de Migrations SQL Idempotentes** : Tout changement DDL est un script numéroté dans `src/data/database/migrations/` (`000_align_legacy_schema.sql` → `008_create_api_keys_table.sql`), exécutable depuis l'onglet *Diagnostic* (`AdminService::runPendingMigrations()`) ou en CLI via `scripts/migrate_top5_v1_to_v2.php --ini=...`. Chaque script exécuté est journalisé dans `migrations`.
- **RG-41 — Sauvegardes & Audits de Santé** : L'administration permet l'export complet ZIP (`BackupService` : SQL + `data/` + `params.ini` + `manifest.json`), l'export SQL `.sql.gz`, l'audit des liens morts (`audit_liens.php`), la détection des fichiers orphelins & doublons MD5 (`audit_orphelins.php` / `DataAuditService`), la régénération des vignettes WebP et la reconstruction de `media`.
- **RG-42 — Sécurisation des Dossiers Sensibles** : Sur les hébergements web, `data/conf/`, `data/logs/`, `data/backups/` et `data/database/` doivent bloquer tout accès HTTP direct (`Require all denied` → HTTP 403).

## Contrats Principaux
- Pages : `params.php`, `audit_liens.php`, `audit_orphelins.php`, `backup_export.php`, `../audit/imagesCheck.php`, `../todo/todo_admin.php`
- Scripts CLI : `scripts/migrate_top5_v1_to_v2.php`, `scripts/check.php`
- Tests : `tests/FichierIniTest.php`, `tests/BackupServiceTest.php`, `tests/DataAuditServiceTest.php`, `tests/MultiInstanceThemeTest.php`, `tests/FooterTest.php`, `tests/HtmlTest.php`
