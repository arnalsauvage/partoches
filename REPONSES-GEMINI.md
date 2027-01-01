# 🤠 Réponses & Actions — Django

## Session du 1er Janvier 2027 (suite) — Plan d'actions post-rétro (`Cache-Control` prod + `US-091` + `US-092` + Outillage)

### 🎯 Demande
Exécuter le plan d'actions issu de la rétrospective `US-097` : recette live, sécurité Dependabot (`US-091`), Golden Tests (`US-092`) et outillage développeur.

### 🛠️ Actions réalisées
1. **Recette live prod & Hotfix `Cache-Control`** :
   - `https://partoches.canopee-musique.fr/api/v1/openapi.json` → `HTTP 200 OK`, OpenAPI `3.1.0` valide, zéro `PHPSESSID`.
   - `https://partoches.canopee-musique.fr/api/v1/ping` (sans clé) → `HTTP 401 Unauthorized`, zéro `PHPSESSID`, **bug détecté** : `Cache-Control: public, max-age=172800` injecté par `ExpiresDefault` du `.htaccess`.
   - `https://partoches.top5.re/api/v1/openapi.json` → `HTTP 404` (normal : CI/CD FTP ne déploie que Canopée, suivi en `US-093`).
   - Correction dans `ApiV1Controller.php`, `src/public/api/v1/index.php`, `publish_song.php` et `add_youtube_link.php` (`no-store, no-cache, must-revalidate, private` + `Pragma: no-cache`, exception `public, max-age=300` préservée sur `/openapi.json`), vérifiée dans `ApiV1Test` et `ApiV1HttpTest`.
2. **Sécurité Dependabot (`US-091`)** :
   - `npm install --save-dev cypress@^16.7.0 && npm audit fix` → **`found 0 vulnerabilities`** (7 vulnérabilités dont 1 critique `cross-spawn` résolues).
   - `composer update setasign/fpdi` (installé en `root` dans Docker car `www-data` n'avait pas les droits `chmod` sur le bind-mount) → `setasign/fpdi` `v2.6.7` → **`v2.6.12`** (2 alertes FPDI résolues).
   - `composer audit` → **1 seule alerte moyenne restante** (`tecnickcom/tcpdf < 7.0.0`, `PKSA-2q83-1815-s24b` / `GHSA-w76r-cf73-c2vx`, SSRF via redirections HTTP), non exploitable ici (`SongbookPdf` ne charge que des fichiers locaux dans `data/`) et bloquée en `6.x` par la compatibilité FPDI `2.6.x` (suivie en `US-098`).
3. **Golden Tests critiques (`US-092`)** :
   - `tests/golden/SchemaCompatibilityGoldenTest.php` (18 tables canoniques, interdiction statique `fetch_row()` et `strum.nom`, migrations `000`→`008` idempotentes).
   - `tests/golden/MosaicHslGoldenTest.php` (ordres HSL déterministes `rainbow`, `brightness`, `warm_cold`, dimensions JPEG `400×400` et `600×600`).
   - `tests/golden/SongbookPdfGoldenTest.php` (couverture PNG + sommaire UTF-8 accentué + import FPDI `2.6.12`).
4. **Outillage développeur** : `scripts/db_status.php` (renommé depuis `check_db.php` pour éviter la règle `.gitignore` `scripts/check_*.php`, commande `composer check:db`) et ajout de `nodejs` + nettoyage apt dans `Dockerfile` (hors Git).
   - Note honnête sur `db_status.php` en local : 18/18 tables présentes, `0` clé API de test, mais `000_align_legacy_schema.sql` est signalée en attente (base Docker créée avant `000`, exit `1`).
5. **Résultats bruts vérifiés** :
   - `docker exec site-partoches composer check` → **100 % PASS** (`205` fichiers PHP/PHTML lintés, `235` tests PHPUnit / `1 684` assertions / `2` skipped pré-existants, `60/60` Smoke Tests & HTML Lint / `703` assertions).
   - `npm audit` → **`found 0 vulnerabilities`**.
   - `docker exec site-partoches composer audit` → `1` advisory moyenne (`tecnickcom/tcpdf < 7.0.0`).
   - `npx cypress run --spec "cypress/e2e/18_tags_workflow.cy.js,cypress/e2e/19_api_keys_admin.cy.js"` → **5/5 PASS (13 s, Cypress 16.7.0, 0 screenshot d'échec)**.

---

## Session du 1er Janvier 2027 — `US-097` : Clés API Homelab & API REST v1 OpenAPI 3.1

### 🎯 Demande
Permettre aux applications du homelab (ex. `crd-to-pdf`) et à des agents IA d'interagir avec Partoches via des clés API gérables par application.

### 🛠️ Actions réalisées
1. **Spec-First (`docs/spec/09-api-homelab.md`, `SPEC.md`, `04-medias-audio-proxy.md`, `07-admin-multi-assos.md`, `DECISIONS.md` `ADR-12`, `AGENTS.md`)** : passage à 18 tables MariaDB, règles `RG-49` → `RG-56`, arbitrages PO (`A1` scopes granulaires + 3 presets, `A2` API v1 complète, `A3` transition douce legacy, `A4` brouillon par défaut + `songs:delete` + audit NDJSON + rate limit).
2. **Migration SQL & Socle Stateless** : création et application de `008_create_api_keys_table.sql` (`api_key`, sans FK vers `utilisateur`, vérifiée en BDD locale), ajout de `'api'` dans `src/autoload.php` et `src/public/autoload.php`, support `PARTOCHES_API_STATELESS` dans `utilssi.php`, réécriture `/api/v1/*` + transmission `HTTP_AUTHORIZATION` dans `src/public/.htaccess`.
3. **Socle Clés API & Garde-fous (`src/public/php/api/`)** : `ApiKeyRepository` (auto-bootstrap idempotent, 100 % requêtes préparées, jamais de `key_hash` exposé hors auth), `ApiKeyService` (format `ptk_<8hex>_<48hex>`, `SHA-256`, 8 scopes, 3 presets, droit super-admin strict `privilege >= 3` ou `loginParam`), `ApiAuthService` (`Bearer` + `X-API-Key`, `hash_equals()`), `ApiAuditLogger` (NDJSON `api_audit.log` sans secret), `ApiRateLimiter` (120 req/min par clé, `flock`).
4. **API REST v1 & OpenAPI 3.1 (`src/public/api/v1/index.php`)** : `ApiDocumentService` (upload versionné `-v{N}` multipart ou JSON, validation MIME `finfo`, pochette + vignettes WebP, index `media`, protection audio `audio:read`), `ApiCatalogService` (tags, playlists, liens, songbooks lecture — sans `strum.nom` pour compatibilité prod Canopée et `swing` string), `ApiSongService` (CRUD, recherche, `POST /songs/publish` composite atomique), `ApiOpenApiGenerator` (`3.1.0`), `ApiV1Controller`.
5. **Transition Douce Legacy** : `src/public/api/publish_song.php` et `src/public/php/api/add_youtube_link.php` passés en stateless avec validation prioritaire `ptk_*` (zéro fallback legacy si invalide/révoquée), fallback ENV/`params.ini`, et purge du secret en dur de `add_youtube_link.php`.
6. **Administration 8e onglet *Clés API*** : `params.php` (4 actions AJAX super-admin), `params_view.phtml` (zéro `<form>` imbriqué, zéro `style="..."` inline), `src/public/js/params_api_keys.js`, styles Canopée (`params.css`) et Top 5 (`theme-top5.css`).
7. **Qualification déterministe (résultats bruts)** :
   - `node -c src/public/js/params_api_keys.js` & `params.js` → `NODE_C_OK` (exit 0).
   - `Select-String 'style="'` sur tous les fichiers créés/modifiés → 0 occurrence.
   - `docker exec site-partoches composer check` → **100 % PASS** (`201` fichiers PHP/PHTML lintés, `229` tests PHPUnit / `1 464` assertions / `2` skipped pré-existants dont `ApiKeyServiceTest`, `ApiV1Test` et `ApiV1HttpTest`, `60/60` Smoke Tests & HTML Lint / `703` assertions).
   - `npx cypress run --spec cypress/e2e/19_api_keys_admin.cy.js` → **1/1 PASS (3 s, 0 screenshot d'échec)**.

---

## Session du 1er Janvier 2027 — `US-096` : Tags catégorisés pastel & Vue Playlist Automatique

### 🎯 Demande
Ajouter un système de tags multi-valeurs sur les chansons (styles, thèmes, sélections), affichés sur la fiche chanson en badges pastel écrits en noir, avec ajout en 2 clics (+ création à la volée), retrait au survol avec confirmation, choix de couleur pastel, renommage/édition/suppression par l'admin, 9 tags pré-installés, et vue playlist automatique au clic sur un tag.

### 🛠️ Actions réalisées
1. **Spec-First (`SPEC.md`, `docs/spec/08-tags.md`, `01`, `03`, `DECISIONS.md` `ADR-11`, `AGENTS.md`)** : passage à 17 tables MariaDB, règles `RG-43` → `RG-48`, arbitrages consignés (`1A`, `2B`, `3`, `4A`, droits Admin `>= 3`).
2. **Migration SQL & Autoloaders** : création et application de `007_create_tags_tables.sql` (`tag` + `lienchansontag`, sans FK vers `chanson` pour compatibilité legacy, 9 tags initiaux pré-installés), ajout de `'tag'` dans `src/autoload.php` et `src/public/autoload.php`.
3. **Module SOLID `src/public/php/tag/`** : `TagRepository.php` (100 % requêtes préparées), `TagService.php` (slug UTF-8, palette 10 couleurs pastel, séparation stricte `canEditTags` ≥ 2 vs `canAdminTags` ≥ 3), `tag_ajax.php` (JSON UTF-8 tamponné), `tag_liste.php`, `TagListeRenderer.php`, `views/tag_liste_view.phtml`, `src/public/js/tag_admin.js`.
4. **Fiche Chanson (`chanson_voir`)** : affichage des tags pastel cliquables + panneau « + Ajouter un tag » (2 clics + création rapide + pastilles couleur) + croix de suppression au survol (et visible sur tactile) avec confirmation (`src/public/js/chanson_tags.js`). Purge des liaisons dans `Chanson::delete()`.
5. **Vue Playlist Automatique & Intégration Catalogue** : extraction unifiée de `src/public/php/playlist/views/playlist_voir_view.phtml`, support `?tag=<slug>` dans `playlist_voir.php` (mini-mosaïque 2×2, tris, respect `RG-01`), critère `id_tag` dans les playlists dynamiques (`playlist_form_view.phtml`, `playlist_get.php`, `playlist.php`), barre *Explorer par Tags* sur `playlist_liste.php`, bouton *Tags* sur `chanson_liste.php`.
6. **Design System Canopée & Top 5** : 10 classes `.tag-color-*` (texte noir `#1a1a1a`, zéro `style="..."` inline) dans `styles-communs.css` + déclinaison sombre/or/rouge dans `theme-top5.css`.
7. **Qualification déterministe** : `tests/TagServiceTest.php` (6 tests) + `tests/TagFunctionalTest.php` (2 tests HTTP cURL complets) + `cypress/e2e/18_tags_workflow.cy.js` (4 scénarios E2E navigateur réel : création/renommage/couleur pastel, ajout 2 clics + création à la volée + playlist auto + retrait confirmé/annulé, barre d'exploration + restrictions Invité, suppression Admin + nettoyage) + 2 routes ajoutées à `SongbookSmokeTest.php`.
   - **Vrai bug terrain intercepté par Cypress** : dans `dbPartoches`, le compte `admin` (`loginParam`) a `privilege = 2`. Alignement de `TagService::canAdminTags()` sur `menu.php:98` (`privilege >= 3` **ou** `user === loginParam`, en gardant les éditeurs ordinaires bloqués en `403`).
   - **Résultats bruts** : `node -c` OK ; `npx cypress run --spec cypress/e2e/18_tags_workflow.cy.js` → **4/4 PASS (13 s, 0 screenshot d'échec)** ; `docker exec site-partoches composer check` → **100 % PASS** (`187` fichiers PHP/PHTML lintés, `219` tests PHPUnit / `1 318` assertions / `2` skipped pré-existants, `60/60` Smoke Tests & HTML Lint / `684` assertions).

---

## Session du 27 Décembre 2026 (suite) — Songbook du moment Top 5 & Fix Erreur 500 `pdf.php`

### 🎯 Demande
Générer 6 partitions en charte **Top 5** préfixées `top5-` (`New York with you`, `I'm Flying High`, `Calle en Panam`, `Manu Chao`, `Wonderful Life`, `Le Youki`), publier sur `v2.partoches.top5.re`, générer la couverture SVG/PNG du Songbook #132, et corriger l'erreur 500 lors de la génération du PDF complet.

### 🛠️ Actions réalisées
- Création et passage au linter (`--check`) des 6 fichiers `.crd` (`top5-*.crd`) dans `crd-to-pdf`, extraction/téléchargement des 6 pochettes, compilation `--style top5 --force` et contrôle visuel de chaque PDF A4.
- **Publication sur Partoches Top 5 (`ID #783`)** : création de la fiche [New York with you](https://partoches.top5.re/php/chanson/chanson_voir.php?id=783) (`Téléphone`, `1984`, `162 bpm`, `4/4`, `binaire`, `A`).
- **Publications sur Partoches Top 5 V2 (`ID #786`, `#787`, `#788`)** : création et publication de [Manu Chao](https://v2.partoches.top5.re/php/chanson/chanson_voir.php?id=786), [Wonderful Life](https://v2.partoches.top5.re/php/chanson/chanson_voir.php?id=787) et [Le Youki](https://v2.partoches.top5.re/php/chanson/chanson_voir.php?id=788) avec visuels WebP, PDF et CRD versionnés `-v1`.
- **Couverture Songbook #132 (Janvier 2027)** : génération de [`coverSongBookDuMoment-jan2027.svg`](file:///C:/Users/medin/mes-datas/SynologyDrive/musique/top-5/saison-13-2026-2027/coverSongBookDuMoment-jan2027.svg) et [`coverSongBookDuMoment-jan2027.png`](file:///C:/Users/medin/mes-datas/SynologyDrive/musique/top-5/saison-13-2026-2027/coverSongBookDuMoment-jan2027.png) (mosaïque « égrenée » 3×4 des 12 pochettes dans l'ordre, pivotées de ±3° à ±8°).
- **Fix Erreur 500 génération PDF Songbook ([`src/public/php/lib/pdf.php`](file:///c:/Users/medin/mes-datas/projets-dev/apps-php/partoches/src/public/php/lib/pdf.php))** :
  - Diagnostic confirmé via `/data/logs/songbook_gen.log` sur `v2.partoches.top5.re` : arrêt net à `exec($cmd, ...)` de `ensureCompatibility()` sur `Les-Cornichons---Nino-Ferrer-v1.pdf`, `exec()` étant désactivé sur Hostinger (erreur fatale `\Error` en PHP 8.2 non rattrapée par `catch (Exception)`).
  - Ajout de `if (!function_exists('exec'))` dans `ensureCompatibility()` et passage à `catch (\Throwable $e)` dans `appendPdfFile()` et `SongbookPdfService::create()`. Syntaxe validée (`php -l` dans `partoches-web`).
- **Fix Sommaire UTF-8 TCPDF ([`src/public/php/lib/pdf.php`](file:///c:/Users/medin/mes-datas/projets-dev/apps-php/partoches/src/public/php/lib/pdf.php#L76-L123))** : suppression de `mb_convert_encoding(..., 'ISO-8859-1', 'UTF-8')` dans `addCover()` et `addTableOfContents()` (vestige FPDF qui rendait invalide en UTF-8 tout titre accentué comme *I'm flying high - adaptation Ça plane pour moi*, provoquant une ligne vide dans le Sommaire).

---

## Session du 28 Décembre 2026 — Go-Live Officiel `https://partoches.top5.re/` (`US-090`)

### 🎯 Demande
Activer définitivement Partoches v2 sur `https://partoches.top5.re/` et cacher la v1 hors du web tout en la gardant en sauvegarde de secours.

### 🛠️ Actions réalisées
1. **Contrôle pré-bascule** : vérification factuelle des deux bases (`u715493341_dbPartoches` vs `u715493341_partoches_v2`) confirmant que la v2 contenait déjà toutes les données v1 + 5 nouvelles chansons (`#784`→`#788`), le songbook `#132` et 1 strum supplémentaire → conservation intégrale de `u715493341_partoches_v2`.
2. **Bascule atomique SSH sur Hostinger** :
   - Déplacement hors-web de la v1 dans `/home/u715493341/domains/partoches.top5.re/backup_v1_20261227/` (100 % cachée du web, rollback en 10 s possible, BDD v1 conservée intacte).
   - Promotion atomique de `v2/` vers `public_html/` + purge des anciens dossiers morts `php/lib/fpdf` et `php/lib/fpdi`.
   - Mise à jour de `urlSite = https://partoches.top5.re/` dans `public_html/data/conf/params.ini` (`chmod 600`).
   - Redirection permanente `HTTP 301` de `https://v2.partoches.top5.re/*` vers `https://partoches.top5.re/*`.
3. **Recette HTTPS en direct (11/11 PASS)** :
   - Accueil, catalogue chansons, fiche `#788` (*Le Youki*), songbooks, playlists, strums, atelier Diagrammes, favicon Top 5 : tous `HTTP 200` / 0 erreur PHP.
   - Fichier Word `.docx` : `Content-Type` Office + `Content-Disposition: attachment` OK.
   - `/data/conf/params.ini` : `HTTP 403 Forbidden` ✅.
   - `https://v2.partoches.top5.re/...` : `HTTP 301` ➔ `https://partoches.top5.re/...` ✅.

---

## Session du 27 Décembre 2026 — Purge Code Mort, PCOV Coverage & Sécurisation `publish_song.php`

### 🎯 Demande
Exécuter l'Option 1 (purge du code mort certain + derniers `SELECT *`) puis l'Option 2 (installation `PCOV` dans Docker pour mesurer la vraie couverture `%` + sécurisation & tests de `api/`).

### 🛠️ Actions réalisées
1. **Option 1 — Purge Code Mort & Fin des `SELECT *` (commit `e6b7e79`)** :
   - Suppression de **72 fichiers morts** (**-18 366 lignes**) : `src/public/php/lib/fpdf/`, `src/public/php/lib/fpdi/` (remplacés par Composer `ADR-06`), 7 doublons Bootstrap legacy dans `js/`/`css/` (`ADR-05`), et 6 outils obsolètes (`audit_fichiers.php`, `audit_compare.php`, `cloc.php`, `documentChercheTest.php`, `testLogger.php`, `tunebat_scraper.php`).
   - Éradication des 8 derniers `SELECT *` métier (`Document.php`, `Strum.php`, `playlist.php`) + mise à jour du mock `DocumentTest.php`.
2. **Option 2 — Couverture réelle `PCOV` & Sécurisation API Compagnon (`RG-25`)** :
   - Installation de `pcov` dans `Dockerfile` (image `partoches-web:latest` reconstruite en 8 s grâce à `.dockerignore`), ajout de `<coverage>` dans `phpunit.xml` et du script `composer coverage`.
   - Extraction SOLID de `PublishSongService` (`src/public/php/api/PublishSongService.php`) + refonte de `src/public/api/publish_song.php` : token Bearer résolu via `PUBLISH_API_TOKEN` / `params.ini` avec `hash_equals()`, URL publique dynamique `urlSite`, requêtes préparées 100 % `prepare()`.
   - Ajout de `tests/ApiEndpointsTest.php` (5 tests — `PublishSongService` couvert à **75,56 %**).
   - Mise à jour Spec-First de `SPEC.md §5` et `docs/spec/04-medias-audio-proxy.md`, `AGENTS.md`, `CHANGELOG.md`.
   - **Validation (`composer check` + `composer coverage`)** : 178 fichiers PHP lintés (0 erreur), **207 / 207 tests PHPUnit** (1 118 assertions), **56 / 56 Smoke Tests & HTML Lint** (626 assertions), couverture PCOV mesurée : **24,74 % lignes** (`2 399 / 9 695`) / **43,43 % méthodes** (`185 / 426`) sur le périmètre unitaire (services métier clés entre 58 % et 100 %).

---

## Session du 26 Décembre 2026 — Adoption Méthode Arnal v3.0 (`US-089`, `[MODIF-CONSTITUTION]`) & Pré-prod Top 5 (`US-088`)

### 🎯 Demandes
1. Faire monter en version **`partoches.top5.re`** vers le socle moderne Partoches (déploiement Blue/Green sans coupure, identité visuelle Top 5 basée sur son logo, favicon dynamique hors Git, atelier Diagrammes, correctifs `.docx` et menu *Playlists*).
2. Appliquer la nouvelle **Méthode Arnal v3.0 (*Spec-Driven & Agent-Ready*)** (`S:\Projects\00-methode-projets\`) au projet Partoches (*Bootstrap Spec*, boucle déterministe `composer check`, hygiène Git & NAS).

### 🛠️ Actions réalisées
1. **Socle Multi-Associations & Pré-prod `https://v2.partoches.top5.re/` (`US-088`, `ADR-09`, `ADR-10`)** :
   - Migration SQL idempotente `000_align_legacy_schema.sql` + CLI `scripts/migrate_top5_v1_to_v2.php` (`--ini=`) : 6/6 migrations OK sur `u715493341_partoches_v2` (724 chansons, 2 785 documents, 86 songbooks, 372/372 strums résolus, 41 comptes actifs, 187 `Vidéo` normalisés).
   - Identité visuelle Top 5 (`theme-top5.css`, `logo-top5.png`, sélecteur `theme = canopee|top5` dans `params.php`) + dé-hardcodage Canopée (`configMysql.php`, `html.php`, `chanson_meta.php`, `MediaService.php`, `getdoc.php`, `listeMedias.php`).
   - Favicon dynamique hors Git (`AdminService::generateFaviconFromLogo()` → `data/site/favicon.png` 64×64 + `apple-touch-icon.png` 180×180, exclu de Git et CI/CD).
   - Atelier Diagrammes moderne Canopée déployé sur `v2/html/diagrammes/` avec bandeau *« Un outil proposé par Canopée Musique pour Top 5 — Club Ukulélé »* et redirections 301 legacy (`pageDiagrammes.htm`).
   - Synchronisation de `US-086` (duplication modale) et `US-087` (playlists sur `chanson_voir`) vers `v2.partoches.top5.re`.
   - Correctifs partagés (poussés aussi vers Canopée) : types MIME + `Content-Disposition: attachment` sur `.docx`/Office (`.htaccess`), menu *Playlists* visible à tous (`menu.php`).
2. **Migration vers Méthode Arnal v3.0 (`US-089`, `[MODIF-CONSTITUTION]`)** :
   - **Lot 1 (Socle IA & Piliers)** : création de `AGENTS.md` (57 lignes), `DECISIONS.md` (`ADR-01` → `ADR-10`), `BACKLOG.md` (racine), `CHANGELOG.md`, mise à jour `README.md`, unification du journal sur `REPONSES-GEMINI.md` (`gemini-log.md` archivé dans `documentation/gemini-log/2026-12-archive-pre-v3.md`), allègement de `GEMINI.MD` en fichier-pont (`[MODIF-CONSTITUTION]` approuvée par le PO).
   - **Lot 2 (Bootstrap Spec)** : rédaction de `SPEC.md` (maître) + `docs/spec/01..07-*.md` (43 règles `RG-00` → `RG-42`, modèle BDD 15 tables, contrats I/O, hors-périmètre, 5 dettes explicites).
   - **Lot 3 (Boucle Déterministe & Docker WebP)** : création de `scripts/check.php` + script `composer check` (lint PHP + lint JS + PHPUnit + Smoke Tests/HTML Lint), câblage dans `.github/workflows/ci-cd.yml`, reconstruction image Docker avec `libwebp`.
   - **Lot 4 & 5 (Hygiène Git & NAS)** : ancrage `.gitignore` (`/src/public/data/...`, `/scratch/`, `*.csv`), rangement des 9 scripts racine dans `scripts/legacy-audit/`, structuration NAS `S:\Projects\partoches\` (`archives/`, `assets/`, `data-backups/`, `ressources/`), audit `npm audit` (0 vulnérabilité prod, 7 devDependencies suivies en `US-091`).

---

## Session du 13 Novembre 2026 — US-087 : Affichage des playlists associées sur la page chanson (`chanson_voir`)

### 🎯 Demande
Sur la page d'une chanson (`chanson_voir.php`), afficher les playlists dans lesquelles cette chanson est citée : vignette de la playlist, titre, et clic sur la vignette menant vers la playlist.

### 🛠️ Actions réalisées
1. **Couche Persistance (`ChansonRepository.php`)** :
   - Ajout de `ChansonRepository::getPlaylists(int $idChanson): ?mysqli_result`.
   - Requête préparée joignant `playlist` et `lienchansonplaylist` pour récupérer les playlists contenant le morceau.

2. **Couche Service (`ChansonService.php`)** :
   - Injection de la liste des playlists associées dans le tableau `$viewData`.
   - Ajout du helper `ChansonService::getPlaylistThumbnailUrl(array $pl): string` pour résoudre l'URL de la vignette (mosaïques `mosaic_*.jpg`, images téléversées, fallbacks BDD ou placeholder).

3. **Couche Vue (`chanson_voir_view.phtml`)** :
   - Ajout d'une section « Playlists associées » en grille responsive (2 à 6 colonnes selon écran).
   - Vignette cliquable avec effet de survol Canopée, titre tronqué et redirection directe vers `playlist_voir.php?id={id}`.
   - Placeholder visuel harmonisé avec icône de liste musicale si aucune image n'est configurée pour la playlist.
   - Masquage automatique de la section si le morceau n'est cité dans aucune playlist.

4. **Design System Canopée (`styles-communs.css`)** :
   - Classes CSS dédiées : `.playlist-thumb`, `.playlist-img-voir`, `.playlist-thumb-placeholder`, `.playlist-caption-title`.
   - Zéro attribut `style="..."` (conformité Constitution).

5. **Tests Unitaires (`tests/ChansonTest.php`)** :
   - Ajout de `testChansonPlaylists()` validant la détection des playlists, la résolution de vignettes et le nettoyage complet.

## Session du 13 Novembre 2026 — US-086 : Formulaire modal de duplication sélective d'une chanson

### 🎯 Demande
Remplacer la duplication directe par un formulaire interactif (modale) permettant à l'administrateur de choisir ce qu'il souhaite copier :
- **Informations générales** : conservées avec possibilité d'éditer le titre.
- **Fichiers attachés (documents)** : liste à cocher, décochés par défaut (avec boutons Tout cocher / Tout décocher).
- **Rythmiques (strums)** : idem, décochés par défaut (avec boutons Tout cocher / Tout décocher).
- **Liens et vidéos (lienurl)** : idem, décochés par défaut (avec boutons Tout cocher / Tout décocher).

### 🛠️ Actions réalisées
1. **Modale AJAX (`chanson_dupliquer_modal_ajax.php`)** :
   - Contrôle d'accès strict `estAdmin()`.
   - Champ de saisie pour modifier le titre de la chanson dupliquée (pré-rempli avec le nom actuel).
   - Panneaux récapitulatifs clairs avec compteurs d'éléments.
   - Listes à cocher (Bootstrap 3) avec boutons « Tout cocher » et « Tout décocher » pour chaque section : documents attachés, rythmiques et liens web/vidéos.
   - Respect strict du Design System Canopée (zéro attribut `style="..."`).

2. **Logique JavaScript (`src/public/js/chanson_dupliquer.js`)** :
   - `ouvrirModalDupliquer(idChanson)` : ouverture asynchrone de la modale avec spinner de chargement et gestion d'erreurs AJAX.
   - `cocherTous(classeCheck, etat)` : bascule dynamique de sélection pour chaque groupe de cases à cocher.

3. **Service Métier (`Chanson::dupliqueChanson` dans `Chanson.php`)** :
   - Mise à jour de la signature :
     `public static function dupliqueChanson(int $idChanson, array $selectedDocIds = [], array $selectedStrumIds = [], array $selectedLienIds = [], ?string $nouveauNom = null): int`
   - Application du nouveau titre s'il est spécifié.
   - Copie sélective en base et physique des fichiers attachés vers le dossier de la nouvelle chanson (`src/public/data/chansons/{newId}/`).
   - Copie sélective des liens URLs (`LienUrl`) et des rythmiques (`LienStrumChanson`).

4. **Contrôleur (`chanson_post.php`)** :
   - Réception et filtrage des tableaux d'identifiants (`doc_ids`, `strum_ids`, `lien_ids`) et du titre (`nom`).
   - Appel sécurisé de `Chanson::dupliqueChanson(...)`.

5. **Vue Liste (`chanson_liste.php`)** :
   - Déclencheur du bouton Dupliquer mis à jour avec `onclick="ouvrirModalDupliquer({$_id});"`.
   - Intégration du squelette HTML de la modale `#modalDupliquerChanson` et du script `chanson_dupliquer.js`.

6. **Styles Design System (`styles-communs.css`)** :
   - Ajout des classes utilitaires `.dupliquer-btn-group-toggle`, `.dupliquer-item-label`, `.modal-duplication-loading`.

7. **Tests Unitaires (`tests/ChansonTest.php`)** :
   - Mise à jour du test `testDupliqueChanson()` : validation du comportement par défaut (rien n'est copié en dehors des métadonnées) et de la copie sélective personnalisée (fichiers, strums, liens, nouveau titre).

---

## Session du 13 Novembre 2026 — US-086 : Duplication d'une chanson en vue liste

### 🎯 Demande
Dans la liste des chansons (`chanson_liste.php?vue=liste`), permettre à l'administrateur de dupliquer une chanson en publiant tous ses attributs et liens associés, mais sans les documents attachés.

### 🛠️ Actions réalisées
1. **Service Métier (`Chanson.php`)** :
   - Ajout de la méthode statique `Chanson::dupliqueChanson(int $idChanson): int`.
   - Copie intégrale des métadonnées : titre, interprète, année, tempo, mesure, pulsation, tonalité, tonalité originale, pochette (`cover`), contributeur (`idUser`), publication à 1 (publié), date à ce jour, hits réinitialisés à 0.
   - Duplication des liens externes (`LienUrl`) et des rythmiques (`LienStrumChanson`).
   - Exclusion stricte des documents attachés (aucune entrée créée dans la table `document`, aucun fichier physique copié).
   - Verrouillage de sécurité : contrôle `estAdmin()`.

2. **Contrôleur (`chanson_post.php`)** :
   - Prise en charge du mode `mode=DUP`.
   - Vérification des privilèges administrateur via `estAdmin()`.
   - Redirection vers `chanson_form.php?id=$newId&msg=OK_DUP` avec message Toastr.

3. **Vue Liste (`chanson_liste.php`)** :
   - Ajout du bouton Dupliquer pour l'administrateur avec l'icône `glyphicon-duplicate`.
   - Groupement propre avec le bouton Supprimer via `<div class='btn-group btn-group-xs'>`.
   - Boîte de confirmation JS `confirm(...)` pour éviter les clics involontaires.
   - Respect strict du Design System (0 style inline ajouté).

4. **Notifications & Ergonomie (`ChansonFormNewRenderer.php`, `chanson_form_classic.php` & `chanson_liste.php`)** :
   - Prise en compte du paramètre `msg=OK_DUP` pour afficher un toast de succès Toastr.

5. **Tests (`tests/ChansonTest.php`)** :
   - Ajout du test unitaire `testDupliqueChanson` validant les attributs, les liens, les strums et l'absence de documents attachés.

6. **Déploiement & CI/CD** :
   - Commit `571d2b4` : `feat(chanson): duplication d'une chanson en vue liste pour l'admin [monmac]` poussé sur `origin/master`.
   - Pipeline GitHub Actions validé avec succès (Lint + tests PHPUnit).
   - Déploiement automatique FTP vers Hostinger (`partoches.canopee-musique.fr`) exécuté avec succès.
