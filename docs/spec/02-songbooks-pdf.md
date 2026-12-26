# 📜 Spec Domaine 02 — Songbooks & Export PDF

> Voir [`SPEC.md`](../../SPEC.md) et `ADR-06`.

## Règles Métier (`RG-09` → `RG-13`)

- **RG-09 — Accès Différencié** : Les visiteurs et membres accèdent au portfolio visuel (`songbook-portfolio.php`) et à la consultation (`songbook_voir.php`). Les éditeurs et admins accèdent à la vue de gestion (`songbook_liste.php`, `songbook_form.php`, `songbook_corbeille.php`).
- **RG-10 — Ordre des Partitions** : Les documents d'un songbook sont liés via `liendocsongbook(idDocument, idSongbook, ordre)` et réordonnables par drag&drop (`traiteOrdre.php`).
- **RG-11 — Génération PDF Unifiée (`ADR-06`)** : `Songbook::CreeSongBookPdf()` (via `pdf.php` / TCPDF + FPDI) génère un recueil complet (couverture, sommaire numéroté, partitions ordonnées) sans ligne d'en-tête TCPDF parasite. Les PDF sources incompatibles (v1.5+ compressés) sont normalisés via Ghostscript dans `PUBLIC_DATA_DIR/temp/`.
- **RG-12 — Purge des Fichiers Temporaires** : Les PDF temporaires Ghostscript de plus de 24 h dans `data/temp/` sont nettoyés automatiquement.
- **RG-13 — Assainissement des Uploads Songbook** : `songbook_upload.php` utilise `simplifieNomFichier()` et `PUBLIC_DATA_DIR . '/songbooks/'` (zéro chemin relatif `../../`).

## Contrats Principaux
- Pages : `songbook-portfolio.php`, `songbook_liste.php`, `songbook_voir.php?id={id}`, `songbook_form.php?id={id}`, `songbook_corbeille.php`
- Contrôleurs : `songbook_get.php`, `songbook_upload.php`, `traiteOrdre.php`
- Tests : `tests/SongbookTest.php`, `tests/SongbookPdfTest.php`, `tests/LienDocSongbookTest.php`, `cypress/e2e/04_songbook.cy.js`
