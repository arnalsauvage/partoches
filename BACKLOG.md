# 📋 BACKLOG — Projet Partoches

> **Suivi des priorités produit & techniques (Méthode Arnal v3.0).**  
> Source de vérité fonctionnelle : [`SPEC.md`](./SPEC.md) | Décisions : [`DECISIONS.md`](./DECISIONS.md) | Historique livré : [`CHANGELOG.md`](./CHANGELOG.md)

---

## 📋 Backlog — À Faire

### 🔴 Priorité Haute
- *(Aucune US critique ouverte — `US-091` et `US-092` livrées le 2027-01-01.)*

### 🟡 Priorité Normale
- [ ] **#08 — Finalisation du Design System (zéro `style="..."` résiduel)** : purger les derniers `style="..."` historiques dans les anciennes vues (`playlist.php`, `playlist_liste.php`, `playlist_voir.php`, `listeMedias.php`, `html.php`).
- [ ] **#09 — Refactorisation SOLID des pages Admin** : découper les outils d'audit et de diagnostic restants en Contrôleur / Service / Vue `.phtml`.
- [ ] **US-093 — Déploiement continu optionnel pour Top 5** : ajouter un workflow manuel (`workflow_dispatch`) dans GitHub Actions pour synchroniser le code applicatif vers `partoches.top5.re` en 1 clic sans toucher à `data/` ni `params.ini`.
- [ ] **US-098 — Fin de transition `PublishSongService.php:59` & veille TCPDF 7 / FPDI** : purger le fallback historique `'canopee_secret_2026'` dès bascule de `crd-to-pdf` sur une clé `ptk_*`, et réévaluer TCPDF 7 lorsque `setasign/fpdi` publiera une version stable compatible (advisory `GHSA-w76r-cf73-c2vx`, non exploitable actuellement).

### 🟢 Priorité Basse (Icebox)
- [ ] **US-094 — Audit & passage en requêtes préparées des requêtes historiques résiduelles** : finaliser le remplacement des `real_escape_string` hérités (`Utilisateur.php`, `Songbook.php`, `Chanson.php`, `UtilisateurNote.php`) par `prepare()` / `bind_param()`.
- [ ] **US-095 — Nettoyage des doublons `lienstrumchanson`** : ajouter un contrôle dans *Santé & Audits* pour détecter les strums attachés en double sur une même chanson (ex. repéré sur Top 5).

---

## ✅ Terminé (Jalons Récents)

- [x] **US-091 & US-092 + Hotfix Cache-Control API + Outillage post-rétro** *(2027-01-01)* :
  - **Hotfix live prod Canopée** : `Cache-Control: no-store, no-cache, must-revalidate, private` + `Pragma: no-cache` sur les réponses JSON/fichiers API (`ApiV1Controller`, `api/v1/index.php`, `publish_song.php`, `add_youtube_link.php`) contre `ExpiresDefault` du `.htaccess`, exception `public, max-age=300` préservée pour `/openapi.json`, vérifié en `ApiV1Test` & `ApiV1HttpTest`.
  - **`US-091` (Sécurité dépendances)** : `cypress` monté en `16.7.0` + `npm audit fix` (**`npm audit` → `0 vulnerabilities`** contre 7 dont 1 critique) ; `setasign/fpdi` monté `2.6.7` → `2.6.12` (2 alertes FPDI résolues ; reste 1 alerte moyenne `tecnickcom/tcpdf < 7.0.0` `GHSA-w76r-cf73-c2vx` documentée non exploitable et incompatible avec FPDI 2.6.x stable).
  - **`US-092` (Golden Tests)** : `tests/golden/SchemaCompatibilityGoldenTest.php` (18 tables canoniques, interdiction `fetch_row()` et `strum.nom`, migrations `000`→`008` idempotentes), `tests/golden/MosaicHslGoldenTest.php` (tris `rainbow`/`brightness`/`warm_cold`, dimensions JPEG 400×400 & 600×600) et `tests/golden/SongbookPdfGoldenTest.php` (couverture + sommaire UTF-8 accentué + import FPDI 2.6.12).
  - **Outillage** : `scripts/db_status.php` (`composer check:db`) et ajout de `nodejs` dans `Dockerfile` (hors Git). Validé par `composer check` (205 PHP/PHTML, 235 tests PHPUnit / 1 684 assertions, 60/60 Smoke & HTML Lint / 703 assertions) et Cypress `16.7.0` (`18_tags_workflow.cy.js` + `19_api_keys_admin.cy.js` : **5/5 PASS en 13 s**).
- [x] **US-097 — Clés API Homelab & API REST v1 OpenAPI 3.1** *(2027-01-01)* : migration idempotente `008_create_api_keys_table.sql` (table `api_key` sans FK vers `utilisateur`, auto-bootstrap `ApiKeyRepository::ensureSchema()`), clés préfixées `ptk_<8hex>_<48hex>` stockées en `SHA-256` + `hash_equals()` (affichage unique à la création), 8 scopes granulaires + 3 presets 1 clic (*Lecture seule*, *Script / Éditeur*, *Admin complet*), 8e onglet *Clés API* dans `params.php` réservé au super-admin (`privilege >= 3` ou `loginParam`, zéro `<form>` imbriqué, zéro `style="..."` inline, thèmes Canopée & Top 5), API REST v1 stateless (`src/public/api/v1/index.php`, `PARTOCHES_API_STATELESS = true`, zéro `session_start()` ni `PHPSESSID`, routage `.htaccess` + `HTTP_AUTHORIZATION`), schéma OpenAPI 3.1.0 public (`/api/v1/openapi.json`), surface complète (Ping, Chansons CRUD/filtres/`/songs/publish` composite, Documents versionnés `-v{N}` multipart/JSON + téléchargement protégé audio, Tags, Playlists, Liens, Songbooks lecture), transition douce sur `publish_song.php` et `add_youtube_link.php` (purge du secret en dur), garde-fous IA (brouillon par défaut, `songs:delete` dédié, rate limit 120 req/min, audit NDJSON `api_audit.log` sans clé brute). Fix `strum.nom` → `strum.description` + `swing` string dans `ApiCatalogService` pour compatibilité prod Canopée. Validé par `node -c`, `composer check` (201 PHP/PHTML, 229 tests PHPUnit / 1 464 assertions, 60/60 Smoke & HTML Lint / 703 assertions) et Cypress `19_api_keys_admin.cy.js` (1/1 PASS, 3 s).
- [x] **US-096 — Tags catégorisés pastel sur les chansons & Vue Playlist Automatique** *(2027-01-01)* : migration idempotente `007_create_tags_tables.sql` (tables `tag` + `lienchansontag`, 9 tags pré-installés en `Style`/`Thème`/`Sélection`), module SOLID `src/public/php/tag/` (`TagRepository`, `TagService`, `tag_ajax.php`, `tag_liste.php`, `TagListeRenderer`), 10 classes pastel CSS texte noir `#1a1a1a` (zéro `style="..."` inline, thèmes Canopée & Top 5), UX 2 clics + création à la volée + retrait au survol (et tactile) sur `chanson_voir`, vue playlist virtuelle `playlist_voir.php?tag=<slug>` (mini-mosaïque 2×2, tris, respect `RG-01`), critère `id_tag` dans les playlists dynamiques, exploration sur `playlist_liste.php` & `chanson_liste.php`, renommage/édition/suppression réservés `PRIVILEGE_ADMIN` (`>= 3`), purge dans `Chanson::delete()`. Validé par `composer check` (217 tests PHPUnit, 60 Smoke Tests & HTML Lint).
- [x] **US-090 — Bascule finale `https://partoches.top5.re/` (Go-Live v2)** *(2026-12-28)* : bascule atomique SSH de `v2` vers `public_html`, archivage hors-web de la v1 dans `backup_v1_20261227` (BDD v1 `u715493341_dbPartoches` conservée intacte), `urlSite` mis à jour, redirection 301 `v2.partoches.top5.re` ➔ `partoches.top5.re`, 11/11 contrôles HTTPS/sécurité validés en direct.
- [x] **US-089 — Adoption Méthode Arnal v3.0 (Bootstrap Spec & Boucle Déterministe)** *(2026-12-26)* : `AGENTS.md` (57 lignes), `SPEC.md` + `docs/spec/01..07` (43 règles `RG-00`→`RG-42`), `DECISIONS.md` (`ADR-01`→`ADR-10`), `BACKLOG.md`, `CHANGELOG.md`, `REPONSES-GEMINI.md` unifié, `GEMINI.MD` pont (`[MODIF-CONSTITUTION]`), `composer check` 100 % PASS (WebP Docker réparé), racine & `.gitignore` assainis, NAS `S:\Projects\partoches` structuré.
- [x] **US-088 — Socle Multi-Associations & Pré-prod `v2.partoches.top5.re`** *(2026-12-26)* : migration idempotente `000`→`006` + CLI `migrate_top5_v1_to_v2.php`, dé-hardcodage Canopée, thème `theme-top5.css` + `logo-top5.png`, favicon dynamique hors Git (`data/site/`), atelier Diagrammes Canopée→Top 5, fix téléchargement `.docx`, visibilité publique du menu *Playlists*.
- [x] **US-087 — Affichage des playlists associées sur la fiche chanson (`chanson_voir`)** *(2026-11-13)*.
- [x] **US-086 — Duplication sélective d'une chanson via modale Admin** *(2026-11-13)*.
- [x] **US-085 — Sprint Technique « Clean Assoc BDD »** *(2026-11-11)* : 0 `fetch_row()` dans `src/public/php/`, projections SQL explicites.
- [x] **US-084 — Mosaïques Multi-formats NxN & Harmonisation Chromatique HSL pour Playlists** *(2026-11-11)*.
- [x] **US-083 — Recherche autocomplétée prédictive de morceaux pour playlist & upload d'illustration** *(2026-11-11)*.
- [x] **US-082 — Connexion Persistante Sécurisée (« Se souvenir de moi » — 14 jours, OWASP)** *(2026-11-09)*.
- [x] **US-003 — Module de Sauvegarde Globale ZIP & Export SQL** *(2026-09)*.
- [x] **US-002 — Audit et Détection des Fichiers Orphelins & Doublons dans `/data`** *(2026-09)*.
- [x] **#10 — Restriction d'accès aux ressources audio (MP3) + Intégration Proxy partenaires** *(2026-09/10)*.
- [x] **US-001 — Suite de tests E2E Cypress** *(2026-09)*.
- [x] **US-000 — Inscription Utilisateur et Validation Email** *(2026-09)*.
- [x] **#01 à #07 — Migration PDF TCPDF+FPDI+Ghostscript, sécurisation dossiers, purge `/data/temp/`, audit liens** *(2026-04)*.

---

## 🚫 Abandonné

- ~~Déploiement Top 5 v2 dans un sous-dossier `partoches.top5.re/v2/`~~ — **Abandonné** (`ADR-10`) : incompatible avec `PUBLIC_URL = ''` et `.htaccess` racine ; remplacé par un sous-domaine dédié `v2.partoches.top5.re`.
- ~~Outil `audit_fichiers.php` (Django audit pré-Git)~~ — **Abandonné** (Nov. 2026) : rendu obsolète par Git et les tests automatisés.
