# 📜 Spec Domaine 01 — Catalogue & Chansons

> Voir [`SPEC.md`](../../SPEC.md) pour le modèle de domaine et la matrice de privilèges.

## Règles Métier (`RG-01` → `RG-08`)

- **RG-01 — Visibilité Publication / Brouillon** : Une chanson possède `publication = 1` (publiée, visible par tous) ou `publication = 0` (brouillon, visible uniquement des éditeurs/admins avec badge `.badge-brouillon`). Bascule asynchrone via `chanson_publication_ajax.php`.
- **RG-02 — Recherche & Filtrage Multi-critères** : `chanson_liste.php` filtre par texte libre (titre/interprète), année, tonalité (avec équivalences enharmoniques via `TonaliteEquivalence`), strum, contributeur, présence de média, et supporte la vue liste ou cartes + journalisation dans `DATA_DIR/logs/logRecherche.txt`.
- **RG-03 — Gestion Versionnée des Documents** : Tout fichier attaché à une chanson est stocké dans `src/public/data/chansons/{id}/` avec nom assaini (sans apostrophes ni caractères spéciaux pour compatibilité WAF ModSecurity Hostinger) et suffixe de version (`nom-v{version}.ext`).
- **RG-04 — Vignettes WebP à la Volée** : `Image::getThumbnailUrl()` génère automatiquement les miniatures `-mini.webp` (≤ 100 px) et `-sd.webp` lors du premier besoin si GD supporte WebP, avec repli gracieux sur l'image originale ou `vinyle.png`.
- **RG-05 — Téléchargement Bureautique Propre** : `.htaccess` déclare les types MIME explicites pour `.doc`, `.docx`, `.odt`, `.rtf`, `.ppt`, `.pptx`, `.xls`, `.xlsx` avec `Content-Disposition: attachment` afin d'empêcher LiteSpeed de les servir en `text/plain` avec `nosniff`.
- **RG-06 — Duplication Sélective Admin (`US-086`)** : Réservée à `estAdmin()`. Via la modale `chanson_dupliquer_modal_ajax.php` + `chanson_dupliquer.js` → `chanson_post.php?mode=DUP`, l'admin peut éditer le titre et choisir individuellement (décochés par défaut) les documents (copiés en BDD + disque), strums et liens URL à dupliquer. La copie est publiée (`publication = 1`, `hits = 0`, `datePub = aujourd'hui`).
- **RG-07 — Playlists Associées sur la Fiche (`US-087`)** : `chanson_voir.php` affiche en grille responsive toutes les playlists contenant la chanson (`ChansonRepository::getPlaylists()`), avec vignette cliquable vers `playlist_voir.php?id={id}`. La section est masquée si la chanson n'appartient à aucune playlist.
- **RG-08 — Projections SQL Nommées** : `Chanson`, `ChansonRepository` et `ChansonService` utilisent exclusivement des projections de colonnes explicites et `fetch_assoc()` (`ADR-08`).
- **Tags (`US-096`)** : Voir [`08-tags.md`](./08-tags.md) (`RG-43` → `RG-45`, `RG-47`) pour l'affichage des tags cliquables, l'édition rapide en 2 clics sur `chanson_voir.php` et la purge dans `Chanson::delete()`.

## Contrats Principaux
- Pages : `chanson_liste.php`, `chanson_voir.php?id={id}`, `chanson_form.php?id={id}`
- AJAX : `chanson_recherche_ajax.php` (dès 4 caractères, `PRIVILEGE_EDITEUR`), `chanson_publication_ajax.php`, `chanson_dupliquer_modal_ajax.php` (`estAdmin()`)
- Tests : `tests/ChansonTest.php`, `tests/ChansonFiltreTest.php`, `tests/ChansonListeTest.php`, `tests/TonaliteEquivalenceTest.php`, `tests/DocumentTest.php`
