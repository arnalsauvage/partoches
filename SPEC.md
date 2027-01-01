# 📜 Spécification Vivante — Partoches

> **Source de vérité déclarative du projet (Méthode Arnal v3.0 — Bootstrap Spec du 2026-12-26).**  
> Ce document décrit **l'état actuel complet** du système (pas son historique).  
> Règle d'or : *toute évolution modifie d'abord la spécification ; tout ce qui n'y figure plus doit être purgé du code.*

---

## 1. Objectif, Périmètre & Hors-Périmètre

### Objectif
- **But** : Offrir aux associations musicales (ukulélé, guitare, chant) un portail web léger pour cataloguer, consulter, écouter pédagogiquement, regrouper en playlists et exporter en songbooks PDF leurs partitions et médias.
- **Instances cibles (1 même code Git — `ADR-09`)** :
  - **Canopée Musique** : `https://partoches.canopee-musique.fr` (`theme = canopee`)
  - **Top 5 — Club Ukulélé** : `https://partoches.top5.re` (`theme = top5`, en production v2 depuis le 2026-12-28 ; `v2.partoches.top5.re` redirige en 301)

### Dans le périmètre
- Catalogue de chansons (métadonnées musicales, tonalité/équivalences, documents PDF/Word/ChordPro/MP3/images versionnés, brouillon/publié, duplication sélective).
- Songbooks (recueils ordonnés et génération PDF unifiée TCPDF + FPDI + Ghostscript).
- Playlists manuelles & dynamiques (autocomplétion, upload pochette, mosaïques NxN harmonisées en HSL).
- Médiathèque, lecteur audio pédagogique (`0.5x`–`1.25x`, boucle, ±5s), accès MP3 contrôlé & proxy partenaires.
- Rythmiques (strums + swing), liens externes (YouTube no-cookie) et atelier Diagrammes.
- Gestion des comptes (4 niveaux de privilèges), inscription autonome par email, connexion persistante 14j OWASP, notations.
- Administration 8 onglets (`params.ini`, migrations SQL, sauvegardes ZIP/SQL, favicon hors Git, audits de santé, clés API).
- API REST v1 stateless authentifiée par clés API préfixées SHA-256 (`ptk_*`) avec schéma OpenAPI 3.1 auto-servi (`/api/v1/openapi.json`) pour scripts homelab (`crd-to-pdf`) et IA agentique.

### Hors-périmètre explicite *(ce que Partoches NE fait PAS)*
- Pas d'édition temps réel collaborative de partitions (les `.crd` / `.docx` / `.pdf` sont créés hors ligne ou via l'outil compagnon).
- Pas de paiement, cotisation ou gestion d'adhésions associatives (géré ailleurs).
- Pas de framework PHP/JS ni d'ORM (`ADR-01` à `ADR-03`).
- Pas de stockage de médias lourds, dumps SQL ou `params.ini` dans le dépôt Git.

---

## 2. Modèle de Domaine (18 Tables MariaDB)

| Table | Rôle | Colonnes clés & Invariants |
|---|---|---|
| `chanson` | Fiche morceau | `id`, `nom`, `interprete`, `annee`, `tempo`, `mesure`, `pulsation`, `datePub`, `idUser`, `hits`, `tonalite`, `cover`, `publication` (`1`=publié, `0`=brouillon), `tonalite_originale` |
| `tag` | Tags catégorisés | `id`, `nom`, `slug` (UNIQUE), `categorie` (`Style`/`Thème`/`Sélection`), `couleur` (clé palette pastel), `date_creation` |
| `lienchansontag` | Liaison chanson ↔ tag | `id`, `id_chanson`, `id_tag` (FK CASCADE `tag.id`), `date_ajout`, `UNIQUE (id_chanson, id_tag)` |
| `document` | Fichiers versionnés | `id`, `nom` (`varchar(255)`), `tailleKo`, `date`, `version` (`>=1`), `nomTable` (`chanson`/`songbook`), `idTable`, `idUser`, `hits` |
| `songbook` | Recueil PDF | `id`, `nom`, `description`, `date`, `image`, `hits`, `idUser`, `type` (`0`..`3`) |
| `liendocsongbook` | Ordre docs ↔ recueil | `id`, `idDocument`, `idSongbook`, `ordre` |
| `playlist` | Liste thématique | `id`, `nom`, `description`, `date_creation`, `id_utilisateur`, `type` (`manuelle`/`dynamique`), `criteres` (JSON), `image`, `hits` |
| `lienchansonplaylist` | Ordre morceaux ↔ playlist | `id`, `id_chanson`, `id_playlist`, `ordre` |
| `strum` | Bibliothèque rythmique | `id`, `unite` (`4`/`8`), `longueur`, `strum`, `nom`, `description`, `swing` |
| `lienstrumchanson` | Liaison rythmique ↔ chanson | `id`, `idChanson`, `idStrum`, `strum`, `ordre` |
| `lienurl` | Ressources web externes | `id`, `nomTable`, `idTable`, `url`, `type` (`Vidéo`, `Audio`, `Tuto`, `Article`, `Outil`), `description`, `date`, `idUser`, `hits` |
| `media` | Index rapide médiathèque | `id`, `type`, `titre`, `image`, `auteur`, `lien`, `description`, `tags`, `datePub`, `hits` |
| `utilisateur` | Comptes membres | `id`, `login` (UNIQUE), `mdp` (chiffré OpenSSL+Base64), `prenom`, `nom`, `image`, `site`, `email`, `signature`, `dateDernierLogin`, `nbreLogins`, `privilege` (`0`..`3`), `token_activation`, `est_actif` (`0`/`1`) |
| `auth_token` | Sessions persistantes 14j | `id`, `user_id` (FK CASCADE `utilisateur.id`), `selector` (UNIQUE, 32 hex), `token_hash` (SHA-256), `date_creation`, `date_expiration` |
| `noteUtilisateur` | Notes / étoiles | `id`, `idUtilisateur`, `nomObjet`, `idObjet`, `note` |
| `parametres` | Paramètres BDD | `nom` (PK, ex. `footerHtml`), `valeur` |
| `migrations` | Suivi migrations SQL | `id`, `version` (nom fichier `.sql`), `date_execution` |
| `api_key` | Clés API homelab / IA | `id`, `name`, `key_prefix` (UNIQUE), `key_hash` (UNIQUE, SHA-256), `scopes` (JSON), `user_id`, `is_active`, `expires_at`, `last_used_at`, `last_used_ip`, `usage_count`, `created_at` |

---

## 3. Matrice Globale des Privilèges (`RG-00`)

| Constante (`utilssi.php`) | Valeur | Rôle | Droits clés |
|---|---:|---|---|
| `PRIVILEGE_INVITE` | `0` | Visiteur non connecté | Consultation catalogue publié, PDF, songbooks portfolio, playlists (lecture), tags et vues playlist par tag, strums, liens, outils. **MP3 masqués/bloqués** (sauf proxy partenaire autorisé). |
| `PRIVILEGE_MEMBRE` | `1` | Adhérent connecté | + Écoute/téléchargement MP3, notation des morceaux, profil personnel. |
| `PRIVILEGE_EDITEUR` | `2` | Animateur / Éditeur | + Création/édition chansons, documents, songbooks, playlists (mosaïques, autocomplete), pose/retrait/création de tags, strums, liens, accès liste utilisateurs. |
| `PRIVILEGE_ADMIN` | `3` | Administrateur | + Duplication sélective chansons (`US-086`), renommage/édition/suppression de tags (`US-096`), paramétrage (`params.php`), console SQL, migrations, sauvegardes ZIP/SQL, audits, favicon, suppression comptes. |

---

## 4. Index des Spécifications Détaillées par Domaine

| Module | Document | Plage de règles |
|---|---|---|
| Catalogue & Chansons | [`docs/spec/01-catalogue-chansons.md`](./docs/spec/01-catalogue-chansons.md) | `RG-01` → `RG-08` |
| Songbooks & Export PDF | [`docs/spec/02-songbooks-pdf.md`](./docs/spec/02-songbooks-pdf.md) | `RG-09` → `RG-13` |
| Playlists & Mosaïques NxN | [`docs/spec/03-playlists.md`](./docs/spec/03-playlists.md) | `RG-14` → `RG-19` |
| Médias, Audio, Proxy & API | [`docs/spec/04-medias-audio-proxy.md`](./docs/spec/04-medias-audio-proxy.md) | `RG-20` → `RG-25` |
| Strums, Liens & Outils | [`docs/spec/05-strums-outils.md`](./docs/spec/05-strums-outils.md) | `RG-26` → `RG-29` |
| Utilisateurs, Auth & Notes | [`docs/spec/06-utilisateurs-auth.md`](./docs/spec/06-utilisateurs-auth.md) | `RG-30` → `RG-35` |
| Admin, Multi-Assos & Migrations | [`docs/spec/07-admin-multi-assos.md`](./docs/spec/07-admin-multi-assos.md) | `RG-36` → `RG-42` |
| Tags & Playlists Automatiques | [`docs/spec/08-tags.md`](./docs/spec/08-tags.md) | `RG-43` → `RG-48` |
| Clés API & API REST v1 | [`docs/spec/09-api-homelab.md`](./docs/spec/09-api-homelab.md) | `RG-49` → `RG-56` |

---

## 5. ⚠️ Dettes & Zones Floues Repérées au Bootstrap Spec (À arbitrer / résorber)

1. ~~**Sécurité `src/public/api/publish_song.php`**~~ *(✅ Résorbée le 2026-12-27 : `PublishSongService`, token `params.ini`/ENV + `hash_equals`, URL dynamique `urlSite`, requêtes préparées, couvert par `tests/ApiEndpointsTest.php`.)*
2. **Styles inline résiduels** : présents dans 41 vues historiques (`audit_orphelins_view.phtml`, `ChansonFormRenderer.php`, `songbook_liste.php`, etc.) → suivi dans `BACKLOG.md` (`#08`).
3. **Requêtes `real_escape_string` historiques** : subsistent dans certains wrappers anciens (`Utilisateur.php`, `MediaRepository.php`, `LienUrl.php`, `Chanson.php`, `playlist.php`) → suivi dans `BACKLOG.md` (`US-094`).
4. **Chiffrement réversible `Chiffrement.php`** : conservé pour rétrocompatibilité des comptes existants Top 5 & Canopée (clé statique) ; toute évolution vers `password_hash()` nécessitera une migration transparente à la connexion.
5. **Vulnérabilités Dependabot (`US-091`)** : **`npm audit` = `0` vulnérabilité** (Cypress `16.7.0` + `npm audit fix`). Côté Composer, `setasign/fpdi` est monté en `v2.6.12` (2 alertes FPDI résolues). Il subsiste **1 alerte moyenne `tecnickcom/tcpdf < 7.0.0`** (`GHSA-w76r-cf73-c2vx` / `PKSA-2q83-1815-s24b`, SSRF via redirections HTTP sur ressources distantes), **non exploitable** ici car `SongbookPdf` ne charge que des fichiers locaux sous `data/` et incompatible avec `setasign/fpdi` `2.6.x` stable (branche `dev-tcpdf-7` uniquement). À réévaluer à la sortie de FPDI compatible TCPDF 7.
6. **Fallback historique `PublishSongService.php:59`** : conservé pour transition douce tant que `crd-to-pdf` n'a pas basculé sur une clé API `ptk_*` ; à purger après migration.

---

## 6. Stratégie Globale de Vérification (`composer check`)

| Niveau | Outil / Emplacement | Couverture |
|---|---|---|
| Syntaxe PHP | `php -l` sur `src/`, `scripts/`, `tests/` | `205` fichiers PHP/PHTML, zéro erreur |
| Syntaxe JS | `node -c` sur `src/public/js/*.js` | Zéro `SyntaxError` client (`nodejs` ajouté au `Dockerfile`) |
| Diagnostic BDD | `composer check:db` (`scripts/db_status.php`) | 18 tables canoniques, migrations `000`→`008`, colonnes critiques, compteur `api_key` |
| Unitaires, Intégration & Golden | `vendor/bin/phpunit tests/` (`235` tests, dont `tests/golden/`) | Modèles, Services, Auth OWASP, Tags, API v1/OpenAPI, Golden Tests (schéma/anti-`strum.nom`/anti-`fetch_row`, mosaïques HSL, PDF Songbook) |
| Smoke Tests & HTML Lint | `vendor/bin/phpunit tests/smoke/` (`60` tests) | Pages critiques HTTP 200 sans erreur PHP ni balise HTML cassée |
| E2E (optionnel) | Cypress `16.7.0` (`cypress/e2e/01..19`) | Auth, inscription, médias, songbooks, tags (`18`), clés API (`19`) |

---

*Dernière synchronisation avec le code : 2027-01-01*
