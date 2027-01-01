# 🧭 Journal des Décisions d'Architecture — Partoches

> **Mémoire du *pourquoi* (Mini-ADR — Méthode Arnal v3.0).**  
> Consigner ici chaque choix structurant **et les options volontairement écartées**, afin qu'aucune future session humaine ou IA ne revienne dessus sans décision explicite du PO (`[ADR-REVISION]`).

---

## Index

| ID | Date | Décision | Statut |
|---|---|---|---|
| `ADR-01` | 2026-03 | Accès BDD natif (`mysqli` / PDO), pas d'ORM | 🔒 Actif |
| `ADR-02` | 2026-03 | PHP 8.2 vanilla, pas de framework | 🔒 Actif |
| `ADR-03` | 2026-03 | JS vanilla (+ jQuery/Bootstrap 3 existants), pas de framework SPA | 🔒 Actif |
| `ADR-04` | 2026-04 | Migration progressive vers SOLID (Contrôleur / Service / Vue `.phtml`) | 🔒 Actif |
| `ADR-05` | 2026-04 | Dépendances front-end identifiées dans `src/public/vendor/` | 🔒 Actif |
| `ADR-06` | 2026-04 | Génération PDF Songbooks via TCPDF + FPDI + Ghostscript | ✅ Actif |
| `ADR-07` | 2026-11 | Connexion persistante 14j selon le standard OWASP Selector / Validator | ✅ Actif |
| `ADR-08` | 2026-11 | Éradication de `fetch_row()` et `SELECT *` au profit de projections nommées `fetch_assoc()` | ✅ Actif |
| `ADR-09` | 2026-12 | Architecture Multi-Associations : 1 codebase Git unique, surcharge par `params.ini` + thèmes CSS | ✅ Actif |
| `ADR-10` | 2026-12 | Favicon par instance générée dans `data/site/` (hors Git) et déploiement Blue/Green par sous-domaine | ✅ Actif |
| `ADR-11` | 2027-01 | Tags relationnels (`tag` + `lienchansontag`), palette pastel CSS sans inline style & vue playlist virtuelle `?tag=<slug>` | ✅ Actif |
| `ADR-12` | 2027-01 | Clés API préfixées SHA-256 (`ptk_*`), scopes granulaires & API REST v1 stateless OpenAPI 3.1 | ✅ Actif |

---

## ADR-01 — Accès BDD natif, pas d'ORM
- **Date** : 2026-03
- **Statut** : 🔒 Actif (Figé)
- **Contexte** : Base MariaDB historique (2018) avec 15 tables métier et requêtes de filtrage/jointures spécifiques.
- **Décision** : Utiliser `mysqli` / PDO natif en requêtes préparées uniquement, sans ORM.
- **Pourquoi** : Simplicité, contrôle SQL direct, zéro surcoût sur hébergement mutualisé Hostinger.
- **Options écartées** : Doctrine / Eloquent — écartées car surdimensionnées pour un schéma de 15 tables et coûteuses à migrer depuis l'existant.
- **Impact** : `src/public/php/lib/configMysql.php`, Repositories et modèles métier.

## ADR-02 — PHP 8.2 vanilla, pas de framework PHP
- **Date** : 2026-03
- **Statut** : 🔒 Actif (Figé)
- **Contexte** : Application en production depuis 2018 déployée par FTP/SSH sur mutualisé Hostinger.
- **Décision** : Rester en PHP 8.2 vanilla avec autoloader maison (`src/public/autoload.php`).
- **Pourquoi** : Maîtrise totale, légèreté, déploiement trivial sans étape de build serveur, dette technique maîtrisée.
- **Options écartées** : Symfony / Laravel — écartées car elles imposeraient une réécriture intégrale à haut risque de régression.
- **Impact** : Ensemble de `src/public/php/`.

## ADR-03 — JS vanilla, pas de framework front-end SPA
- **Date** : 2026-03
- **Statut** : 🔒 Actif (Figé)
- **Contexte** : Pages rendues côté serveur (PHP/PHTML) avec interactions ciblées (AJAX, lecteur audio, modales, mosaïques).
- **Décision** : Conserver JS vanilla (et jQuery/Bootstrap 3 déjà présents) isolé en un fichier `src/public/js/<feature>.js` par fonctionnalité.
- **Pourquoi** : Cohérence avec la stack, pas de pipeline bundler complexe, chargement rapide.
- **Options écartées** : React / Vue / Angular — écartées car inutiles pour du rendu serveur multi-pages.
- **Impact** : `src/public/js/`.

## ADR-04 — Migration progressive vers SOLID (3 couches)
- **Date** : 2026-04
- **Statut** : 🔒 Actif (Figé)
- **Contexte** : Fichiers historiques de type God Object mêlant SQL, logique métier et `echo` HTML.
- **Décision** : Toute nouvelle fonctionnalité ou refonte se découpe en Contrôleur (`.php`), Service/Repository (`.php`) et Vue (`.phtml`), sans `style="..."` inline.
- **Pourquoi** : Testabilité PHPUnit, lisibilité, maintenance durable par humains et agents IA.
- **Options écartées** : Réécriture big-bang — écartée pour éviter toute interruption de service.
- **Impact** : `src/public/php/*`, `src/public/css/`.

## ADR-05 — Dépendances front-end dans `src/public/vendor/`
- **Date** : 2026-04
- **Statut** : 🔒 Actif (Figé)
- **Contexte** : Dépendances Bootstrap, jQuery, jQuery UI, Toastr dispersées historiquement.
- **Décision** : Isoler les bibliothèques externes front-end dans `src/public/vendor/` (versionnées pour le déploiement mutualisé).
- **Pourquoi** : Parité local/prod garantie sans dépendre d'un CDN tiers pour le socle critique.
- **Options écartées** : Chargement 100 % CDN — écarté pour fiabilité hors-ligne / résilience.
- **Impact** : `src/public/vendor/`, `src/public/php/lib/html.php`.

## ADR-06 — Génération PDF Songbooks via TCPDF + FPDI + Ghostscript
- **Date** : 2026-04
- **Statut** : ✅ Actif
- **Contexte** : Les partitions PDF modernes (v1.5+ / flux compressés) échouaient avec l'ancien FPDF/FPDI gratuit.
- **Décision** : Normaliser les PDF sources via Ghostscript (`data/temp/`) puis assembler via TCPDF + FPDI, avec purge automatique > 24h.
- **Pourquoi** : Compatibilité universelle sur Hostinger (binaire `gs` présent) sans licence payante FPDI PDF-Parser.
- **Options écartées** : FPDI PDF-Parser commercial — écarté pour coût ; moteur Chrome headless — indisponible sur mutualisé.
- **Impact** : `src/public/php/songbook/SongbookPdf.php`, `Dockerfile`, `composer.json`.

## ADR-07 — Connexion persistante 14 jours (OWASP Selector / Validator)
- **Date** : 2026-11-09
- **Statut** : ✅ Actif
- **Contexte** : Besoin de « Rester connecté (14 jours) » sans stocker de mot de passe ni d'ID prédictible en cookie.
- **Décision** : Table `auth_token` (migration `006`) + `AuthTokenService` stockant `selector` (32 hex) et `SHA-256(validator)` ; comparaison `hash_equals` + cookie `HttpOnly` / `SameSite=Lax` / `Secure`.
- **Pourquoi** : Résistant aux attaques timing et aux fuites de base de données, révocable instantanément à la déconnexion.
- **Options écartées** : Cookie contenant identifiant chiffré ou hash statique — écartées car rejouables et non révocables par session.
- **Impact** : `src/public/php/utilisateur/AuthTokenService.php`, `src/data/database/migrations/006_create_auth_token_table.sql`.

## ADR-08 — Éradication de `fetch_row()` et `SELECT *` (US-085)
- **Date** : 2026-11-11
- **Statut** : ✅ Actif
- **Contexte** : Des ordres de colonnes différents entre bases historiques et migrations ont provoqué des bugs d'inversion silencieux (`lienchansonplaylist`).
- **Décision** : Projections SQL explicites et `fetch_assoc()` partout dans `src/public/php/` (avec retour hybride associatif+indexé sur les wrappers legacy).
- **Pourquoi** : Indépendance totale vis-à-vis de l'ordre physique des colonnes MariaDB entre instances (Canopée, Top 5, dev local).
- **Options écartées** : Imposer un ordre physique strict de colonnes sur toutes les BDD — fragile et cassant lors des migrations v1 → v2.
- **Impact** : Ensemble des modèles et services PHP, `000_align_legacy_schema.sql` (alignement casse `nomTable`/`idTable`).

## ADR-09 — Architecture Multi-Associations : 1 codebase Git, surcharge par `params.ini` + thèmes CSS
- **Date** : 2026-12-26
- **Statut** : ✅ Actif
- **Contexte** : Montée de version de `partoches.top5.re` vers le socle moderne Partoches Canopée sans créer un second fork à maintenir.
- **Décision** : Un seul dépôt Git sert Canopée et Top 5 ; chaque instance personnalise `params.ini` (`titreSite`, `logoSite`, `urlSite`, `theme = canopee|top5`, `proxyAllowedOrigin = none|<url>`) et charge conditionnellement `src/public/css/theme-<theme>.css` + `<body class="theme-<theme>">`.
- **Pourquoi** : Chaque correctif ou évolution bénéficie automatiquement aux deux associations tout en préservant leurs identités visuelles propres.
- **Options écartées** : Fork Git dédié Top 5 — écarté pour éviter la divergence irréversible de maintenance.
- **Impact** : `configMysql.php`, `html.php`, `listeMedias.php`, `params.php`, `MediaService.php`, `chanson_meta.php`, `theme-top5.css`.

## ADR-10 — Favicon générée hors Git (`data/site/`) & Déploiement Blue/Green par sous-domaine
- **Date** : 2026-12-26
- **Statut** : ✅ Actif
- **Contexte** : Un `favicon.ico` versionné à la racine écrasait l'icône de Top 5 lors des déploiements ; installer une v2 dans un sous-dossier cassait `.htaccess` et les chemins `/php/...`.
- **Décision** : (1) Générer `data/site/favicon.png` (64×64) et `apple-touch-icon.png` (180×180) via GD depuis l'admin, stockés dans `data/site/` (exclu de Git et FTP). (2) Déployer la v2 sur un sous-domaine dédié (`v2.partoches.top5.re`) avant bascule finale avec conservation de la v1 en rollback.
- **Pourquoi** : Isolation totale des assets d'instance, zéro coupure en production, rollback en 30 secondes.
- **Options écartées** : Déploiement en sous-dossier `partoches.top5.re/v2/` — écarté car incompatible avec `PUBLIC_URL = ''` et les règles `.htaccess` racine.
- **Impact** : `AdminService.php`, `html.php`, `listeMedias.php`, `.gitignore`, `.github/workflows/ci-cd.yml`, `documentation/migration-top5-hostinger.md`.

## ADR-11 — Tags Relationnels, Palette Pastel CSS & Vue Playlist Virtuelle (`US-096`)
- **Date** : 2027-01-01
- **Statut** : ✅ Actif
- **Contexte** : Besoin de classer les chansons par styles, thématiques et sélections multi-tags avec édition en 2 clics, badges pastel écrits en noir, renommage admin et consultation au format playlist.
- **Décision** : (1) Modèle relationnel dédié `tag` + `lienchansontag` (FK `ON DELETE CASCADE` vers `tag`, sans FK vers `chanson` pour compatibilité avec les bases legacy Top 5 / Canopée ; nettoyage explicite dans `Chanson::delete()` et auto-bootstrap idempotent `TagRepository::ensureSchema()` pour déploiement FTP zéro coupure). (2) Palette de 10 teintes pastel déclarées en classes CSS `.tag-color-*` (texte `#1a1a1a`, contraste garanti sur thèmes Canopée et Top 5, zéro `style="..."` inline). (3) Vue playlist virtuelle `playlist_voir.php?tag=<slug>` partageant le template `playlist_voir_view.phtml`.
- **Options écartées** : Colonne texte CSV (comme `media.tags`) — difficile à renommer/indexer ; création automatique d'une ligne `playlist` en BDD par tag — polluerait `playlist_liste.php` et risquerait la désynchronisation ; `<input type="color">` avec `style="background-color:..."` — interdit par la règle zéro inline style et risqué pour la lisibilité du texte noir.
- **Impact** : `src/data/database/migrations/007_create_tags_tables.sql`, `src/public/php/tag/`, `src/public/js/chanson_tags.js`, `src/public/js/tag_admin.js`, `chanson_voir`, `playlist_voir`, `playlist_liste`, `chanson_liste`, `styles-communs.css`, `theme-top5.css`.

## ADR-12 — Clés API Préfixées SHA-256, Scopes Granulaires & API REST v1 Stateless OpenAPI 3.1 (`US-097`)
- **Date** : 2027-01-01
- **Statut** : ✅ Actif
- **Contexte** : Besoin de connecter les applications homelab (notamment `crd-to-pdf`), scripts d'automatisation et agents IA à Partoches avec révocation par application, permissions fines et contrat découvrable, tout en restant compatible hébergement mutualisé Hostinger (sans framework ni processus daemon).
- **Décision** : (1) Table dédiée `api_key` (migration `008`, sans FK vers `utilisateur` pour compatibilité legacy, avec auto-bootstrap idempotent `ApiKeyRepository::ensureSchema()`). (2) Clés préfixées `ptk_<8hex>_<48hex>` stockées sous forme `key_prefix` + `SHA-256(raw_key)`, vérifiées en temps constant (`hash_equals()`), affichées une seule fois à la création. (3) 8 scopes granulaires + 3 presets 1 clic administrables uniquement par super-admin (`privilege >= 3` ou `loginParam`) depuis le 8e onglet de `params.php`. (4) API REST v1 stateless (`PARTOCHES_API_STATELESS = true`, zéro `session_start()` ni cookie `PHPSESSID`) exposée via `src/public/api/v1/index.php` + `.htaccess`, avec schéma OpenAPI 3.1.0 public (`/api/v1/openapi.json`), rate limit glissant par clé (120 req/min) et journal d'audit NDJSON sans secret (`DATA_DIR/logs/api_audit.log`). (5) Transition douce sur `publish_song.php` et `add_youtube_link.php` (clés `ptk_*` en priorité sans fallback si invalide ; secrets en dur purgés).
- **Options écartées** : Tokens JWT — non révocables instantanément sans liste de révocation serveur ; secret statique partagé dans `params.ini` — impossible à auditer/révoquer par application ni à scoper ; framework PHP (Slim/Symfony) — interdit par `ADR-02` et inutile pour un routeur REST dédié.
- **Impact** : `src/data/database/migrations/008_create_api_keys_table.sql`, `src/public/api/v1/index.php`, `src/public/php/api/`, `src/public/.htaccess`, `src/public/php/lib/utilssi.php`, `src/public/api/publish_song.php`, `src/public/php/api/add_youtube_link.php`, `src/public/php/admin/params.php`, `params_view.phtml`, `src/public/js/params_api_keys.js`, `params.css`, `theme-top5.css`.
