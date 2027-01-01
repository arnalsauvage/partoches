# 🗓️ CHANGELOG — Projet Partoches

Le format de ce fichier s'appuie sur [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/).

---

## [Unreleased]

### Ajouté
- **Golden Tests critiques (`US-092`) & outillage post-rétro** :
  - `tests/golden/SchemaCompatibilityGoldenTest.php` (18 tables canoniques, détection statique anti-`fetch_row()` et anti-`strum.nom`, migrations `000`→`008` idempotentes).
  - `tests/golden/MosaicHslGoldenTest.php` (ordres HSL déterministes `rainbow`, `brightness`, `warm_cold`, dimensions 400×400 & 600×600).
  - `tests/golden/SongbookPdfGoldenTest.php` (couverture PNG + sommaire UTF-8 accentué + import FPDI `2.6.12`).
  - `scripts/db_status.php` (commande `composer check:db`) et ajout de `nodejs` dans `Dockerfile` (hors Git, avec `rm -rf /var/lib/apt/lists/*`).

### Sécurité
- **Résolution alertes Dependabot (`US-091`)** : mise à jour `cypress` `^13.17.0` → `^16.7.0` + `npm audit fix` (`0 vulnerabilities`, 7 alertes dont 1 critique résolues) ; mise à jour `setasign/fpdi` `2.6.7` → `2.6.12` (2 alertes FPDI résolues ; 1 alerte moyenne `tecnickcom/tcpdf < 7.0.0` `GHSA-w76r-cf73-c2vx` documentée non exploitable et suivie en `US-098`).

### Corrigé
- **Hotfix live prod Canopée — `Cache-Control` API v1 & legacy** : ajout de `Cache-Control: no-store, no-cache, must-revalidate, private` et `Pragma: no-cache` sur les réponses JSON et téléchargements (`ApiV1Controller`, `src/public/api/v1/index.php`, `publish_song.php`, `add_youtube_link.php`) pour neutraliser `ExpiresDefault "access plus 2 days"` du `.htaccess`, tout en conservant `public, max-age=300` sur `/api/v1/openapi.json`.

### Ajouté *(précédent)*
- **Clés API Homelab & API REST v1 OpenAPI 3.1 (`US-097`, `ADR-12`)** :
  - Migration SQL idempotente `008_create_api_keys_table.sql` (table `api_key`, auto-bootstrap `ApiKeyRepository::ensureSchema()`), clés `ptk_<8hex>_<48hex>` stockées en `key_prefix` + `SHA-256(raw_key)` avec comparaison `hash_equals()` et affichage unique à la création.
  - 8 scopes granulaires (`catalog:read`, `audio:read`, `songs:write`, `documents:write`, `tags:write`, `playlists:write`, `links:write`, `songs:delete`) + 3 presets 1 clic (*Lecture seule*, *Script / Éditeur*, *Admin complet*).
  - 8e onglet *Clés API* dans `params.php` réservé au super-admin (`privilege >= 3` ou `loginParam`), gestion AJAX (`params_api_keys.js`), copie clé/curl, révocation/réactivation, zéro `<form>` imbriqué, zéro `style="..."` inline, thèmes Canopée et Top 5.
  - API REST v1 stateless (`src/public/api/v1/index.php`, `PARTOCHES_API_STATELESS = true`, zéro `session_start()` ni cookie `PHPSESSID`, routage `.htaccess` + transmission `HTTP_AUTHORIZATION`, headers `Authorization: Bearer` et `X-API-Key`).
  - Découverte IA agentique (`GET /api/v1/openapi.json` public en OpenAPI 3.1.0, `GET /api/v1/ping`) et surface complète : Chansons (`GET`/`POST`/`PATCH`/`DELETE` + `POST /songs/publish` composite atomique), Documents (`GET`/`POST` multipart ou JSON versionné `-v{N}` + `GET /documents/{docId}/download` protégé `audio:read`), Tags, Playlists, Liens externes et Songbooks (lecture).
  - Garde-fous IA : création en brouillon par défaut (`publication = 0`), suppression verrouillée derrière `songs:delete`, rate limit glissant par clé (`ApiRateLimiter`, 120 req/min, `X-RateLimit-*`, HTTP 429), journal d'audit NDJSON sans secret (`ApiAuditLogger` → `DATA_DIR/logs/api_audit.log`).
  - Transition douce sur `publish_song.php` et `add_youtube_link.php` (clés `ptk_*` en priorité sans fallback legacy si invalide/révoquée ; purge du secret en dur historique de `add_youtube_link.php`).
  - Tests : `tests/ApiKeyServiceTest.php`, `tests/ApiV1Test.php`, `tests/ApiV1HttpTest.php` et `cypress/e2e/19_api_keys_admin.cy.js`.
- **Tags catégorisés pastel & Vue Playlist Automatique (`US-096`, `ADR-11`)** :
  - Migration SQL idempotente `007_create_tags_tables.sql` (tables `tag` et `lienchansontag`, 9 tags pré-installés : `bossa`, `rock`, `slow`, `cœurs brisés`, `queer`, `engagé`, `écolo`, `chanson française`, `bestof2026`).
  - Module SOLID `src/public/php/tag/` (`TagRepository`, `TagService`, `tag_ajax.php`, `tag_liste.php`, `TagListeRenderer`) + scripts JS dédiés (`chanson_tags.js`, `tag_admin.js`).
  - UX 2 clics sur `chanson_voir.php` (panneau de boutons pastel par catégorie, création rapide à la volée, retrait au survol avec confirmation et adaptation tactile `@media (hover: none)`).
  - Vue playlist automatique `playlist_voir.php?tag=<slug>` via le template unifié `playlist_voir_view.phtml` (mini-mosaïque 2×2 des pochettes, tris, respect strict de `RG-01`).
  - Critère `id_tag` dans les playlists dynamiques (`playlist_form_view.phtml`, `playlist_get.php`, `playlist.php`) et correction du filtrage `lienstrumchanson` (`idChanson`/`idStrum`) + filtre `publication = 1`.
  - Barre *Explorer par Tags* sur `playlist_liste.php`, bouton *Tags* sur `chanson_liste.php`, page `tag_liste.php` avec renommage/édition/suppression réservés `PRIVILEGE_ADMIN` (`>= 3`).
  - 10 couleurs pastel CSS texte noir `#1a1a1a` (zéro `style="..."` inline) harmonisées Canopée et Top 5.
  - Suite `tests/TagServiceTest.php` (6 tests), test fonctionnel HTTP `tests/TagFunctionalTest.php` (2 tests), scénario E2E navigateur `cypress/e2e/18_tags_workflow.cy.js` (4 tests) et 2 nouvelles routes Smoke/HTML Lint (`tag_liste.php`, `playlist_voir.php?tag=bossa`).
  - Alignement de `TagService::canAdminTags()` sur `menu.php:98` (`PRIVILEGE_ADMIN >= 3` ou compte super-admin `loginParam` configuré dans `params.ini`), détecté par Cypress.
- **Go-Live officiel `https://partoches.top5.re/` (`US-090`)** : bascule atomique de la v2 en production, archivage hors-web de la v1 (`backup_v1_20261227`), conservation intacte de la BDD v1 en secours, redirection permanente 301 de `v2.partoches.top5.re` vers `partoches.top5.re`, recette live 11/11 verte.
- Adoption de la **Méthode Arnal v3.0 (*Spec-Driven & Agent-Ready*)** : création de `AGENTS.md`, `SPEC.md` + `docs/spec/`, `DECISIONS.md`, `BACKLOG.md` (racine), `CHANGELOG.md`, et boucle déterministe unifiée (`composer check`).
- **Couverture de code réelle (`PCOV`)** : installation de `pcov` dans `Dockerfile`, configuration `<coverage>` dans `phpunit.xml` et commande `composer coverage`.
- **Sécurisation & tests API Compagnon (`RG-25`)** : extraction SOLID de `PublishSongService` (token Bearer via ENV/`params.ini` + `hash_equals`, URL publique dynamique `urlSite`, requêtes préparées) et nouvelle suite `tests/ApiEndpointsTest.php` (5 tests).

### Supprimé
- **Purge de 72 fichiers de code mort** (~18 366 lignes) : anciennes bibliothèques `src/public/php/lib/fpdf/` et `fpdi/` (remplacées par Composer, `ADR-06`), 7 doublons Bootstrap legacy dans `js/` et `css/` (`ADR-05`), et 6 outils/scripts obsolètes (`audit_fichiers.php`, `audit_compare.php`, `cloc.php`, `documentChercheTest.php`, `testLogger.php`, `tunebat_scraper.php`).

### Modifié
- Éradication des 8 derniers `SELECT *` métier (`Document.php`, `Strum.php`, `playlist.php`) au profit de projections de colonnes nommées (`ADR-08`).

### Corrigé
- **Hotfix production Canopée (`Strum.php`)** : retrait de la colonne inutilisée `nom` dans les projections `SELECT` de `Strum::chercheStrumParId()` et `Strum::chercheStrumParChaine()` (provoquait `Unknown column 'nom' in 'SELECT'` sur `chanson_voir.php` lorsque la table `strum` ne possède pas de colonne `nom`).

---

## [2.5.0] — 2026-12-26

### Ajouté
- **Architecture Multi-Associations (`ADR-09`)** : un seul code source Git pour Canopée Musique et Top 5 Club Ukulélé, piloté par `params.ini` (`theme`, `proxyAllowedOrigin`, `titreSite`, `urlSite`, `logoSite`).
- **Identité visuelle Top 5 (`theme-top5.css` + `logo-top5.png`)** : palette officielle Noir `#040101`/`#141212`, Jaune Or `#EEB91B`, Rouge `#EA1A22`, Blanc chaud `#FEF8F8` + sélecteur de thème dans `params.php`.
- **Favicon dynamique hors Git (`ADR-10`)** : génération GD `64×64` + `apple-touch-icon` `180×180` dans `data/site/` depuis l'administration (`AdminService::generateFaviconFromLogo()`), exclue de Git et du déploiement FTP.
- **Migration Top 5 v1 → v2** : migration SQL idempotente `000_align_legacy_schema.sql`, script CLI répétable `scripts/migrate_top5_v1_to_v2.php` (mode `--ini=`), et guide Hostinger Blue/Green (`documentation/migration-top5-hostinger.md`).
- **Pré-production Top 5 en ligne** : déploiement complet et migration de 724 chansons, 2 785 documents, 86 songbooks, 372 strums et 41 comptes sur `https://v2.partoches.top5.re/` avec atelier Diagrammes moderne (*« Un outil proposé par Canopée Musique pour Top 5 »*).
- Suite de tests unitaires `tests/MultiInstanceThemeTest.php` (6 tests).

### Corrigé
- **Menu « Playlists »** : rendu visible à tous les visiteurs et membres dans `menu.php` (les actions d'édition restent réservées aux éditeurs/admins).
- **Téléchargement des fichiers Office (`.docx`, `.doc`, `.odt`, `.pptx`, `.xlsx`, `.rtf`)** : déclaration des types MIME explicites et `Content-Disposition: attachment` dans `src/public/.htaccess` (résout l'affichage binaire `PK...` sous LiteSpeed/Hostinger).
- **Auto-migration défensive `configMysql.php`** : vérification de `chanson.cover` avant `chanson.publication`.

---

## [2.4.0] — 2026-11-13

### Ajouté
- **US-087** : Affichage des playlists associées sur la fiche chanson (`chanson_voir.php`) avec vignettes cliquables et tests unitaires.
- **US-086** : Duplication sélective d'une chanson via modale interactive réservée aux administrateurs (choix des documents, strums, liens et titre).
- **API Compagnon** : endpoints `publish_song.php` (publication par défaut en brouillon) et `get_cover`.

---

## [2.3.0] — 2026-11-11

### Ajouté
- **US-085 — Clean Assoc BDD** : éradication à 100 % de `fetch_row()` et `SELECT *` dans `src/public/php/` au profit de projections nommées `fetch_assoc()`.
- **US-084** : Mosaïques multi-formats NxN (2×2 à 5×5) et harmonisation chromatique HSL (Arc-en-ciel, Luminosité, Chaud/Froid) avec prévisualisation AJAX pour les playlists.
- **US-083** : Recherche autocomplétée prédictive de morceaux pour playlist (dès 4 caractères) et téléversement sécurisé d'illustration personnalisée.
- Génération automatique à la volée des vignettes WebP manquantes (`Image::getThumbnailUrl()`).

### Corrigé
- Inversion historique `id_chanson` / `id_playlist` dans `lienChansonPlaylist.php` avec auto-réparation opportuniste.
- Robustesse du flux JSON AJAX mosaïque sous PHP 8.2.

---

## [2.2.0] — 2026-11-09

### Ajouté
- **US-082** : Connexion persistante sécurisée 14 jours (« Se souvenir de moi », standard OWASP Selector/Validator, migration `006_create_auth_token_table.sql`).
- Refonte ergonomique en 7 onglets de la page d'administration (`params.php` / `params_view.phtml`) avec toggle `display_errors`.
- Lecteur audio pédagogique interactif (vitesse `0.5x` à `1.25x`, boucle, sauts ±5s, timeline).

### Corrigé
- Éradication des chemins relatifs `../../../` au profit de `FichierIni::getParamsIniPath()` et `DATA_DIR`.
- Bouclier WAF ModSecurity Hostinger (403 sur apostrophes dans noms de fichiers uploadés) via assainissement frontend + backend.
- Passage des embeds YouTube sur `youtube-nocookie.com` avec `loading="lazy"`.

---

## [2.1.0] — 2026-09-30

### Ajouté
- **US-003** : Module de sauvegarde globale ZIP (BDD + `/data` + `params.ini`) et export SQL `.sql.gz`.
- **US-002** : Audit et détection des fichiers orphelins & doublons MD5 dans `/data`.
- **#10** : Restriction d'accès aux pistes audio MP3 aux membres connectés + autorisation proxy pour `ateliers.canopee-musique.fr`.
- **US-001** : Suite de tests E2E Cypress (`01_auth` → `04_songbook`).
- **US-000** : Inscription utilisateur autonome avec confirmation par email (`003_add_activation_token_to_utilisateur.sql`).

---

## [2.0.0] — 2026-04-30

### Ajouté
- Socle SOLID (Contrôleur / Service / Vue `.phtml`), Design System Canopée (zéro `style="..."` inline), moteur de migrations SQL (`AdminService`).
- Génération PDF Songbooks via **TCPDF + FPDI + Ghostscript** (`ADR-06`) avec purge automatique `/data/temp/`.
- Audit des liens externes morts (`audit_liens.php`) et sécurisation des dossiers sensibles.
