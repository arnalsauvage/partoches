# 📋 BACKLOG — Projet Partoches

> **Suivi des priorités produit & techniques (Méthode Arnal v3.0).**  
> Source de vérité fonctionnelle : [`SPEC.md`](./SPEC.md) | Décisions : [`DECISIONS.md`](./DECISIONS.md) | Historique livré : [`CHANGELOG.md`](./CHANGELOG.md)

---

## 📋 Backlog — À Faire

### 🔴 Priorité Haute
- [ ] **US-091 — Résolution des 6 alertes de sécurité Dependabot** : auditer et mettre à jour les dépendances vulnérables (`npm` / `composer`) signalées sur `master` (0 en prod, devDependencies).
- [ ] **US-092 — Golden Tests critiques (`tests/golden/`)** : verrouiller par jeux de référence figés la migration SQL `000`→`006` (schéma v1 → v2), le générateur de mosaïque NxN HSL et l'assemblage PDF songbook.

### 🟡 Priorité Normale
- [ ] **#08 — Finalisation du Design System (zéro `style="..."` résiduel)** : purger les derniers `style="..."` historiques dans les anciennes vues (`playlist.php`, `playlist_liste.php`, `playlist_voir.php`, `listeMedias.php`, `html.php`).
- [ ] **#09 — Refactorisation SOLID des pages Admin** : découper les outils d'audit et de diagnostic restants en Contrôleur / Service / Vue `.phtml`.
- [ ] **US-093 — Déploiement continu optionnel pour Top 5** : ajouter un workflow manuel (`workflow_dispatch`) dans GitHub Actions pour synchroniser le code applicatif vers `partoches.top5.re` en 1 clic sans toucher à `data/` ni `params.ini`.

### 🟢 Priorité Basse (Icebox)
- [ ] **US-094 — Audit & passage en requêtes préparées des requêtes historiques résiduelles** : finaliser le remplacement des `real_escape_string` hérités (`Utilisateur.php`, `Songbook.php`, `Chanson.php`, `UtilisateurNote.php`) par `prepare()` / `bind_param()`.
- [ ] **US-095 — Nettoyage des doublons `lienstrumchanson`** : ajouter un contrôle dans *Santé & Audits* pour détecter les strums attachés en double sur une même chanson (ex. repéré sur Top 5).

---

## ✅ Terminé (Jalons Récents)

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
