# 📜 Spec Domaine 04 — Médias, Lecteur Audio, Proxy & API

> Voir [`SPEC.md`](../../SPEC.md) et `ADR-09`.

## Règles Métier (`RG-20` → `RG-25`)

- **RG-20 — Médiathèque Indexée** : `listeMedias.php` (page d'accueil par défaut) affiche les dernières publications (`partoche`, `audio`, `vidéo`, etc.) issues de la table `media`, filtrables et paginées, avec chargement du thème actif (`theme-{$theme}.css`) et de la favicon hors Git (`getFaviconTagsHtml()`). La table `media` est reconstructible intégralement via `MediaService::resetMediaTable()`.
- **RG-21 — Restriction d'Accès aux Ressources Audio (MP3)** : Les extensions audio (`mp3`, `wav`, `ogg`, `m4a`, `flac`) sont réservées aux utilisateurs connectés (`privilege >= PRIVILEGE_MEMBRE`) ou aux requêtes autorisées par le proxy partenaire (`MediaService::estAudioAccessible()`). Pour un visiteur non autorisé : lecteur masqué (badge « Connexion requise ») et redirection de `getdoc.php` vers `login.php`.
- **RG-22 — Proxy Partenaire Paramétrable (`ADR-09`)** : `MediaService::estRequeteAteliersAutorisee()` autorise l'accès audio aux appels serveur signés (`X-Canopee-Token` / `X-Canopee-Proxy`) ou aux origines navigateur correspondant à `MediaService::getAllowedProxyOrigin()` (`proxyAllowedOrigin` dans `params.ini`, défaut `https://ateliers.canopee-musique.fr`, valeur `none` pour désactiver sur Top 5). `getdoc.php` applique CORS sur cette même origine.
- **RG-23 — Lecteur Audio Pédagogique** : Composant `.canopee-audio-player` avec amélioration progressive (`.cap-enhanced` via `initCanopeeAudioPlayers()` dans `utilsJquery.js`) : contrôle de vitesse (`0.5x`, `0.75x`, `0.9x`, `1.0x`, `1.15x`, `1.25x`) préservé entre play/pause, boucle (`loop`), sauts ±5 s, timeline interactive, pause mutuelle entre pistes.
- **RG-24 — API Métadonnées Chanson** : `src/public/php/api/chanson_meta.php?id={id}` renvoie en JSON UTF-8 les métadonnées musicales et `url_fiche` construit dynamiquement depuis `$_SESSION['urlSite']`.
- **RG-25 — API Compagnon (`publish_song.php` / `PublishSongService`)** : `src/public/api/publish_song.php` (`PARTOCHES_API_STATELESS = true`, zéro `session_start()`, authentification `Authorization: Bearer <token>` ou `X-API-Key`) délègue à `PublishSongService` :
  - **Transition douce (`US-097`, voir [`09-api-homelab.md`](./09-api-homelab.md))** : si la clé présentée commence par `ptk_`, elle est validée **exclusivement** contre la table `api_key` (`catalog:read` pour `GET`, `songs:write` + `documents:write` pour `POST`), sans aucun fallback legacy si invalide/révoquée/expirée, avec rate limiting et audit.
  - Sinon, fallback rétrocompatible : variable d'environnement `PUBLISH_API_TOKEN`, puis `params.ini` (`publishApiToken` dans `[api]` ou `[general]`). Comparaison temps constant via `hash_equals()`.
  - URL publique dynamique résolue depuis `params.ini` (`urlSite`), sans domaine `canopee` codé en dur.
  - Toutes les requêtes SQL (`chanson` et `document`) exécutées en **requêtes préparées** (`prepare()` / `bind_param()`).
  - `GET` (`action=get_cover&title=...`) renvoie les infos + `cover_url` dynamique ; `POST` crée/met à jour la fiche en mode brouillon par défaut (`publication = 0`, sauf `published=true|1`) et écrit le `.crd` versionné dans `data/chansons/{id}/`.

## Contrats Principaux
- Pages : `listeMedias.php`, `getdoc.php?doc={id}`
- API : `src/public/php/api/chanson_meta.php`, `src/public/api/publish_song.php`, `src/public/php/api/PublishSongService.php`, `songbpm_proxy.php`, `discogs_proxy.php`, `add_youtube_link.php`
- Tests : `tests/MediaTest.php`, `tests/MediaAudioAccessTest.php`, `tests/MultiInstanceThemeTest.php`, `tests/ApiEndpointsTest.php`, `cypress/e2e/03_medias.cy.js`
