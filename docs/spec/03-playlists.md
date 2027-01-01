# 📜 Spec Domaine 03 — Playlists & Mosaïques NxN

> Voir [`SPEC.md`](../../SPEC.md) et `ADR-08`.

## Règles Métier (`RG-14` → `RG-19`)

- **RG-14 — Consultation Publique & Édition Protégée** : Le lien *Playlists* dans `menu.php` ainsi que `playlist_liste.php` et `playlist_voir.php` sont accessibles à tous (y compris visiteurs non connectés). Les boutons *Nouvelle Playlist*, *Éditer* et *Modifier* ainsi que `playlist_form.php`, `playlist_get.php` et `playlist_mosaic_ajax.php` exigent `PRIVILEGE_EDITEUR` minimum.
- **RG-15 — Modes Manuel et Dynamique** : Une playlist est soit `manuelle` (liaisons ordonnées dans `lienchansonplaylist`), soit `dynamique` (critères stockés en JSON dans `playlist.criteres`).
- **RG-16 — Intégrité des Colonnes & Auto-Réparation** : Toutes les requêtes sur `lienchansonplaylist` utilisent la projection explicite `SELECT id, id_chanson, id_playlist, ordre`. `PlaylistFormService::prepareData()` répare automatiquement d'éventuels liens historiques inversés.
- **RG-17 — Recherche Autocomplétée Prédictive (`US-083`)** : L'ajout d'un morceau dans `playlist_form.php` s'effectue via `chanson_recherche_ajax.php` (déclenchement dès 4 caractères, debounce 250 ms, affichage `Titre - Interprète` + badge tonalité) en préservant l'onglet actif.
- **RG-18 — Upload d'Illustration Sécurisé (`US-083`)** : `PlaylistFormService::handleIllustrationUpload()` valide le MIME réel via `finfo` (JPG/PNG/WebP), limite la taille à 5 Mo, assainit le nom et stocke l'image dans `data/playlists/`.
- **RG-19 — Mosaïques Multi-formats NxN & Harmonisation Chromatique (`US-084`)** : `playlist_mosaic_ajax.php` (tamponné `ob_start()`/`ob_clean()`, JSON UTF-8) supporte les grilles `2×2` (400×400 px), `3×3`, `4×4`, `5×5` (600×600 px) et 3 tris HSL (*Arc-en-ciel* en serpentin 2D, *Luminosité*, *Chaud vers Froid*). Workflow découplé : `preview` (`preview_*.jpg`) → `apply` (persistance BDD + purge temporaires) ou `cancel`.
- **Vue Playlist Automatique par Tag (`US-096`)** : Voir [`08-tags.md`](./08-tags.md) (`RG-46`, `RG-47`) pour `playlist_voir.php?tag=<slug>`, la barre d'exploration sur `playlist_liste.php` et le critère `id_tag` des playlists dynamiques.

## Contrats Principaux
- Pages : `playlist_liste.php`, `playlist_voir.php?id={id}`, `playlist_form.php?id={id}`
- Endpoints : `playlist_get.php`, `playlist_mosaic_ajax.php` (`action: preview|apply|cancel`), `chanson_recherche_ajax.php`
- Tests : `tests/PlaylistTest.php`, `tests/PlaylistFormAjaxAndUploadTest.php`
