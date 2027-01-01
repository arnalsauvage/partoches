# 📜 Spec Domaine 08 — Tags & Playlists Automatiques

> Voir [`SPEC.md`](../../SPEC.md) et `ADR-11`.

## Règles Métier (`RG-43` → `RG-48`)

- **RG-43 — Multi-tags normalisés (`US-096`)** : Une chanson peut porter `0..N` tags stockés dans `tag` et liés via `lienchansontag` (`UNIQUE (id_chanson, id_tag)`). L'unicité logique est garantie par `slug` UTF-8 normalisé (insensible à la casse, aux accents et aux ligatures : `Écolo` ≡ `ecolo`, `Cœurs brisés` ≡ `coeurs-brises`).
- **RG-44 — Catégories & Palette Pastel CSS** : Chaque tag appartient à l'une des 3 catégories (`Style`, `Thème`, `Sélection`) et porte une clé `couleur` parmi les 10 teintes pastel (`ciel`, `menthe`, `pistache`, `citron`, `sable`, `peche`, `corail`, `rose`, `lilas`, `lavande`). Le rendu utilise exclusivement des classes `.tag-color-<couleur>` (fond pastel, texte noir `#1a1a1a` garanti sur Canopée & Top 5, **zéro `style="..."` inline**).
- **RG-45 — Édition Rapide en 2 Clics sur la Fiche Chanson** : Sur `chanson_voir.php`, les tags s'affichent sous les badges techniques sous forme de liens cliquables vers `../playlist/playlist_voir.php?tag=<slug>`. Pour `PRIVILEGE_EDITEUR` (≥ 2) :
  - **Ajout (2 clics)** : clic sur **« + Ajouter un tag »** → panneau listant les tags non posés groupés par catégorie en boutons pastel → clic sur un tag → ajout AJAX immédiat.
  - **Création à la volée** : formulaire compact dans le même panneau (nom, catégorie, pastille pastel, création + attachement immédiat).
  - **Retrait** : croix `×` visible au survol (ou discrètement visible sur écrans tactiles `@media (hover: none)`) → confirmation → détachement AJAX immédiat.
- **RG-46 — Vue Playlist Automatique par Tag** : `playlist_voir.php?tag=<slug>` réutilise le template unifié `playlist_voir_view.phtml` (mini-mosaïque 2×2 des pochettes ou fallback pastel, compteur de morceaux, barre de tri Alpha / Date / Hits / Tonalité / Année / BPM, grille de cartes chansons). Respect strict de `RG-01` (`publication = 1` pour visiteurs/membres).
- **RG-47 — Playlists Dynamiques & Purge** : Le critère `id_tag` est sélectionnable dans les playlists dynamiques (`playlist.criteres`). La suppression d'une chanson (`Chanson::delete()`) purge ses liaisons dans `lienchansontag`.
- **RG-48 — Exploration & Administration des Tags** : `tag_liste.php` (accessible depuis `playlist_liste.php` et `chanson_liste.php`) présente tous les tags groupés par catégorie avec compteurs. Les éditeurs peuvent créer des tags. Le **renommage** (mise à jour du `slug` avec contrôle de collision), le changement de catégorie/couleur et la **suppression** exigent `PRIVILEGE_ADMIN` (≥ 3) **ou** le compte super-admin configuré (`loginParam` dans `params.ini`, aligné sur `menu.php:98`) ; un éditeur ordinaire reste refusé en HTTP 403.

## Tags Pré-installés (Migration `007`)
- `Style` : `bossa` (`menthe`), `rock` (`corail`), `slow` (`lavande`)
- `Thème` : `cœurs brisés` (`rose`), `queer` (`lilas`), `engagé` (`peche`), `écolo` (`pistache`), `chanson française` (`ciel`)
- `Sélection` : `bestof2026` (`citron`)

## Contrats Principaux
- Pages : `src/public/php/tag/tag_liste.php`, `src/public/php/playlist/playlist_voir.php?tag=<slug>`
- AJAX : `src/public/php/tag/tag_ajax.php` (`action: list|attach|detach|create|update|delete`)
- JS : `src/public/js/chanson_tags.js`, `src/public/js/tag_admin.js`
- Migration : `src/data/database/migrations/007_create_tags_tables.sql` (+ auto-bootstrap idempotent `TagRepository::ensureSchema()` pour déploiement FTP zéro coupure)
- Tests : `tests/TagServiceTest.php`, `tests/TagFunctionalTest.php`, `tests/smoke/SongbookSmokeTest.php`, `tests/smoke/HtmlLintTest.php`, `cypress/e2e/18_tags_workflow.cy.js`
