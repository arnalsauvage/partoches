# 📜 Spec Domaine 09 — Clés API Homelab & API REST v1 (OpenAPI 3.1)

> Voir [`SPEC.md`](../../SPEC.md), `ADR-07`, `ADR-08`, `ADR-09`, `ADR-11` et `ADR-12`.

## Règles Métier (`RG-49` → `RG-56`)

- **RG-49 — Clés API Préfixées & Hashées (`US-097`)** : Les clés API sont stockées dans la table `api_key` (migration `008_create_api_keys_table.sql`, sans FK vers `utilisateur` pour compatibilité bases legacy Top 5 / Canopée). Format : `ptk_<8hex>_<48hex>`. Seuls `key_prefix` (`ptk_<8hex>`) et `key_hash = SHA-256(raw_key)` sont conservés en base. Validation en temps constant via `hash_equals()`. **La clé complète n'est affichée qu'une seule fois à la création.**
- **RG-50 — Scopes Granulaires & Presets 1 Clic** : Chaque clé porte un ensemble explicite de scopes JSON :
  - `catalog:read` : lecture catalogue, fiches chansons, documents non-audio, tags, playlists, liens, songbooks.
  - `audio:read` : téléchargement des fichiers audio (`.mp3`, `.wav`, `.ogg`, `.m4a`, `.flac`) via l'API.
  - `songs:write` : création et mise à jour de chansons (`POST /songs`, `PATCH /songs/{id}`, `/songs/publish`).
  - `documents:write` : dépôt versionné de documents (`.crd`, `.pdf`, pochettes, bureautique, `.mscz`, audio).
  - `tags:write` : création, attachement et détachement de tags sur les chansons.
  - `playlists:write` : création de playlists et gestion de leur contenu.
  - `links:write` : création, mise à jour et suppression de liens externes.
  - `songs:delete` : suppression définitive d'une chanson et de ses données associées (jamais incluse dans *Script / Éditeur*).
  - **3 presets 1 clic** : *Lecture seule* (`catalog:read`), *Script / Éditeur* (tous sauf `songs:delete`), *Admin complet* (les 8 scopes).
- **RG-51 — Administration Réservée Super-Admin** : L'onglet *Clés API* dans `params.php` et ses actions AJAX (`api_key_list`, `api_key_create`, `api_key_toggle`, `api_key_delete`) exigent `ApiKeyService::canManageApiKeys()` (`privilege >= 3` ou compte `loginParam`, aligné sur `menu.php:98` et `TagService::canAdminTags()`). Un éditeur ordinaire (`privilege == 2` avec autre login) reçoit HTTP `403`. Zéro `<form>` imbriqué, zéro `style="..."` inline.
- **RG-52 — API REST v1 Stateless & En-têtes Compatible Hostinger** : Point d'entrée unique `src/public/api/v1/index.php` avec `PARTOCHES_API_STATELESS = true` (**zéro `session_start()`, zéro cookie `PHPSESSID`**). Routage `.htaccess` vers `/api/v1/index.php` (fallback `?route=...`) et transmission explicite `HTTP_AUTHORIZATION` pour CGI/FastCGI/LiteSpeed. En-têtes acceptés : `Authorization: Bearer <clé>` ou `X-API-Key: <clé>`.
- **RG-53 — Découverte IA Agentique (OpenAPI 3.1 & Ping)** :
  - `GET /api/v1/openapi.json` : public (`200`, aucun secret exposé), sert le schéma **OpenAPI 3.1.0** complet décrivant routes, paramètres, schémas et scopes.
  - `GET /api/v1/ping` : authentifié, renvoie l'instance (`titreSite`, `theme`, `urlSite`), le nom/préfixe de la clé et ses scopes actifs.
- **RG-54 — Surface REST v1 Complète** :
  - **Chansons** : `GET /songs` (filtres `q`, `artist`, `key`, `tag`, `published`, tri whitelisté, pagination `limit`/`offset`), `GET /songs/{id}` (détail avec `documents`, `tags`, `links`, `strums`, `playlists`), `POST /songs`, `PATCH /songs/{id}`, `DELETE /songs/{id}`, `POST /songs/publish` (upsert atomique chanson + `.crd` + `.pdf` + pochette + `tags` + `links`).
  - **Documents** : `GET /songs/{id}/documents`, `POST /songs/{id}/documents` (`multipart/form-data` ou JSON texte/`content_base64`, versionnement `-v{N}`, validation extension + MIME `finfo`, màj pochette + vignettes WebP + index `media`), `GET /documents/{docId}/download` (audio bloqué en `403` sans `audio:read`).
  - **Tags** : `GET /tags`, `POST /tags`, `POST /songs/{id}/tags`, `DELETE /songs/{id}/tags/{tagId}`.
  - **Playlists** : `GET /playlists`, `GET /playlists/{id}`, `POST /playlists`, `POST /playlists/{id}/songs`, `DELETE /playlists/{id}/songs/{songId}`.
  - **Liens externes** : `GET /songs/{id}/links`, `POST /songs/{id}/links`, `DELETE /songs/{id}/links/{linkId}`.
  - **Songbooks (lecture)** : `GET /songbooks`, `GET /songbooks/{id}`.
- **RG-55 — Transition Douce Endpoints Legacy (`publish_song.php`, `add_youtube_link.php`)** : Les clés `ptk_*` sont validées **exclusivement** contre la BDD `api_key` (jamais de fallback legacy si une clé `ptk_*` est invalide, désactivée ou expirée). En l'absence de préfixe `ptk_*`, les tokens ENV / `params.ini` existants restent acceptés en transition (`PUBLISH_API_TOKEN` / `publishApiToken` pour `publish_song.php` ; `YOUTUBE_API_TOKEN` / `[api] secret_token` / `[api] publishApiToken` pour `add_youtube_link.php`). Le secret en dur dans `add_youtube_link.php` est purgé.
- **RG-56 — Garde-Fous IA Agentique, Audit & Auto-Bootstrap** :
  - Toute chanson créée via API est **brouillon par défaut (`publication = 0`)** sauf `published = true | 1` explicite.
  - Suppression chanson verrouillée derrière le scope dédié `songs:delete`.
  - **Rate limit glissant** par clé (`ApiRateLimiter`, 120 req/min par défaut, en-têtes `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset`, HTTP `429` + `Retry-After`).
  - **Journal d'audit NDJSON** (`DATA_DIR/logs/api_audit.log` via `ApiAuditLogger`) sans jamais journaliser de clé brute, token ni header `Authorization`.
  - Auto-bootstrap idempotent `ApiKeyRepository::ensureSchema()` pour déploiement FTP zéro coupure.

## Contrats Principaux
- Migration : `src/data/database/migrations/008_create_api_keys_table.sql`
- Entrée HTTP : `src/public/api/v1/index.php` (routé via `src/public/.htaccess`)
- Services : `src/public/php/api/` (`ApiKeyRepository`, `ApiKeyService`, `ApiAuthService`, `ApiAuditLogger`, `ApiRateLimiter`, `ApiDocumentService`, `ApiSongService`, `ApiCatalogService`, `ApiOpenApiGenerator`, `ApiV1Controller`)
- UI Admin : `src/public/php/admin/params.php`, `params_view.phtml`, `src/public/js/params_api_keys.js`, `src/public/css/params.css`, `src/public/css/theme-top5.css`
- Legacy adaptés : `src/public/api/publish_song.php`, `src/public/php/api/add_youtube_link.php`
- Tests : `tests/ApiKeyServiceTest.php`, `tests/ApiV1Test.php`, `tests/ApiV1HttpTest.php`, `tests/ApiEndpointsTest.php`, `cypress/e2e/19_api_keys_admin.cy.js`
