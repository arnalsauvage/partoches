# 📜 Spec Domaine 05 — Strums, Liens Externes & Outils

> Voir [`SPEC.md`](../../SPEC.md).

## Règles Métier (`RG-26` → `RG-29`)

- **RG-26 — Bibliothèque de Rythmiques (Strums)** : Chaque strum (`strum`) définit `unite` (4 noire / 8 croche), `longueur`, le motif `strum` (ex. `B BH HBH`), un `nom`, une `description` et un indicateur `swing`. La liaison aux chansons (`lienstrumchanson`) référence `idStrum` (résolu depuis `strum` via migration `002`) et un `ordre` (migration `004`).
- **RG-27 — Intégration Vidéo YouTube Respectueuse de la Vie Privée** : `LienUrl::prepareYoutubeEmbedUrl()` extrait l'ID vidéo 11 caractères (`watch?v=`, `youtu.be/`, `shorts/`, `embed/`) et génère systématiquement une iframe `https://www.youtube-nocookie.com/embed/{id}` avec `loading="lazy"` et `referrerpolicy="strict-origin-when-cross-origin"`.
- **RG-28 — Normalisation des Types de Liens (`lienurl`)** : Colonnes strictement nommées `nomTable` et `idTable` (`ADR-08`), types normalisés (`Vidéo`, `Audio`, `Tuto`, `Article`, `Outil`).
- **RG-29 — Atelier Diagrammes (`html/diagrammes/`)** : Accessible à tous via le menu *Outils* (`../../html/diagrammes/`). Inclut l'atelier diagrammes ukulélé/baryton/mandoline (`index.html`), le générateur de grilles (`grille.html`) et la bibliothèque d'accords (`accords.html`). Sur l'instance Top 5, des redirections 301 redirigent les anciennes URLs v1 (`pageDiagrammes.htm`, `pageAccords.htm`) vers la nouvelle interface avec le bandeau partenariat Canopée → Top 5.

## Contrats Principaux
- Pages : `strum_liste.php`, `strum_form.php`, `lienurl_liste.php`, `lienurl_voir.php`, `/html/diagrammes/`
- AJAX : `chansons_par_strum_ajax.php`
- Tests : `tests/StrumTest.php`, `tests/LienUrlTest.php`
