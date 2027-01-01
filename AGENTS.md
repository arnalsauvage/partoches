# 🤖 AGENTS.md — Partoches

> **Carte d'embarquement IA (< 80 lignes).** Lire ce fichier EN PREMIER avant d'explorer `src/`.  
> Source de vérité métier : [`SPEC.md`](./SPEC.md) (`docs/spec/`) | Décisions : [`DECISIONS.md`](./DECISIONS.md) | Backlog : [`BACKLOG.md`](./BACKLOG.md)

---

## 1. Identité & Stack
- **Projet** : `partoches` — Gestion web multi-associations de partitions, playlists, songbooks PDF et médias (Canopée Musique & Top 5 Club Ukulélé).
- **Stack** : PHP 8.2 vanilla (sans framework, mysqli/PDO natif), MariaDB 11.7/12, JS vanilla + jQuery/Bootstrap 3, TCPDF + FPDI + Ghostscript, Docker.
- **Machines & Remote** : `monmac` (Windows bureau), `silencio-ii` (Windows secondaire) | GitHub (`arnalsauvage/partoches`, branche `master`, CI/CD FTP vers Canopée).
- **Ressources lourdes NAS** : `\\nassauvage\home\Projects\partoches\` (dumps SQL, backups ZIP, sources graphiques).

---

## 2. Carte du Code (où est quoi)
- `src/public/autoload.php` : constantes absolues (`PUBLIC_DIR`, `DATA_DIR`, `CONF_DIR`, `PHP_DIR`) & autoloader.
- `src/public/php/chanson/` : catalogue, recherche, fiches (`chanson_voir`), duplication sélective (`US-086`), playlists liées (`US-087`).
- `src/public/php/songbook/` : portfolios, tri drag&drop, génération PDF (`SongbookPdf`).
- `src/public/php/playlist/` : playlists manuelles & dynamiques, vue tag (`US-096`), autocomplete (`US-083`), mosaïques NxN HSL (`US-084`).
- `src/public/php/tag/` : tags catégorisés pastel (`TagRepository`, `TagService`, `tag_ajax.php`, `tag_liste.php`, `US-096`).
- `src/public/php/media/` : médiathèque (`listeMedias.php`), accès audio & proxy partenaires (`MediaService`).
- `src/public/php/document/` : upload/download sécurisé (`getdoc.php`, `Document`).
- `src/public/php/strum/` & `src/public/php/liens/` : rythmiques (strums/swing) et liens externes (YouTube no-cookie).
- `src/public/php/utilisateur/` : comptes, activation email, Remember Me OWASP (`AuthTokenService`), notations (`note/`).
- `src/public/php/admin/` : paramétrage (`params.php`), migrations SQL, sauvegardes ZIP/SQL, favicon hors Git, audits (`audit/`).
- `src/public/php/lib/` : socle (`configMysql.php`, `FichierIni.php`, `html.php`, `Image.php`, `Chiffrement.php`, `utilssi.php`).
- `src/public/api/` & `src/public/php/api/` : API REST v1 stateless OpenAPI 3.1 (`v1/index.php`, clés `ptk_*`) & endpoints compagnon (`publish_song.php`, `chanson_meta.php`).
- `src/public/css/` : Design System Canopée (`styles-communs.css`, `composants-canopee.css`, `params.css`) + thèmes (`theme-top5.css`).
- `src/data/database/migrations/` : migrations SQL numérotées idempotentes (`000` → `008`).
- `scripts/` : outils CLI (`check.php`, `migrate_top5_v1_to_v2.php`).
- `tests/` & `tests/smoke/` : suite PHPUnit (202 tests) et Smoke Tests + HTML Lint (56 tests).

---

## 3. Commandes Déterministes Exactes
```powershell
# ✅ Boucle de validation complète (DOIT être 100 % verte avant tout CR de Démo)
docker exec site-partoches composer check

# Rapport de couverture de lignes réel (PCOV)
docker exec site-partoches composer coverage

# Détail des checks unitaires si besoin
docker exec site-partoches vendor/bin/phpunit tests/
docker exec site-partoches vendor/bin/phpunit tests/smoke/

# Migration idempotente d'une base v1 (Top 5) vers v2
php scripts/migrate_top5_v1_to_v2.php --ini=/chemin/vers/data/conf/params.ini
```

---

## 4. Invariants & Interdits Absolus
- **Spec-First** : toute évolution métier met d'abord à jour `SPEC.md` / `docs/spec/` (et `DECISIONS.md` si structurant), puis purge le code mort.
- **Zero Fake Output** : exécuter réellement `composer check` ; si un outil échoue, rapporter l'erreur brute sans extrapoler.
- **SOLID & Séparation** : Contrôleur (`.php`) / Service (`.php`) / Vue (`.phtml`) ; Heredoc + `echo` final unique ; pas de God Objects.
- **Design System** : **ZÉRO attribut `style="..."` inline** dans tout nouveau code PHP/PHTML ; tout passe par `src/public/css/`.
- **BDD & Sécurité** : requêtes préparées obligatoires, **zéro `fetch_row()`** (`fetch_assoc()` + projections nommées), migration SQL numérotée obligatoire pour tout DDL, `session_regenerate_id(true)` au login, `__DIR__` pour les includes, **zéro secret ni PII** dans Git ou les logs.
- **Multi-Instances** : 1 seul code Git pour Canopée et Top 5 ; toute donnée d'instance vit dans `params.ini`, `data/` et `data/site/` (hors Git).
- **Commits** : convention obligatoire `<type>: <description courte> [<machine>]` (`monmac` ou `silencio-ii`).
