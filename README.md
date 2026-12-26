# 🎸 Partoches — Gestion de Partitions, Playlists & Songbooks

Application web **multi-associations** dédiée à la gestion, l'écoute pédagogique et le partage de partitions (ukulélé, guitare, chant…), déployée pour **Canopée Musique** (`partoches.canopee-musique.fr`) et **Top 5 — Club Ukulélé** (`partoches.top5.re`).

---

## 🧭 Repères & Documentation (Méthode Arnal v3.0)

| Document | Rôle |
|---|---|
| [`AGENTS.md`](./AGENTS.md) | Carte d'embarquement IA (< 80 lignes) : architecture, commandes de check, invariants |
| [`SPEC.md`](./SPEC.md) + `docs/spec/` | **Spécification vivante** (source de vérité métier, règles `RG-xx`, contrats API/BDD) |
| [`DECISIONS.md`](./DECISIONS.md) | Journal des décisions d'architecture (Mini-ADR `ADR-01` → `ADR-10`) |
| [`BACKLOG.md`](./BACKLOG.md) | Priorités produit & techniques |
| [`CHANGELOG.md`](./CHANGELOG.md) | Historique chronologique des versions livrées |
| [`REPONSES-GEMINI.md`](./REPONSES-GEMINI.md) | Journal de bord humain des sessions & CR de Démo |

---

## 🏗️ Stack Technique

- **Backend** : PHP 8.2 vanilla (architecture SOLID Contrôleur / Service / Vue `.phtml`, sans framework)
- **Base de données** : MariaDB 11.7 / 12 (`mysqli` / PDO natif, migrations SQL numérotées `000` → `006`)
- **Frontend** : HTML5, CSS3 (Design System Canopée + surcharge multi-thèmes `theme-top5.css`), JS vanilla + jQuery / Bootstrap 3
- **PDF & Médias** : TCPDF + FPDI + Ghostscript, extension GD (vignettes WebP, mosaïques NxN HSL, favicon dynamique hors Git)
- **Environnement & Qualité** : Docker (`site-partoches`, `my-mariadb`), PHPUnit, Smoke Tests + HTML Lint, Cypress E2E, CI/CD GitHub Actions

---

## 🚀 Démarrage Rapide (Local Docker)

### Prérequis
- Docker & Docker Compose (WSL2 sur Windows ou Docker natif Linux/macOS)
- Node.js (uniquement pour la vérification syntaxique JS et Cypress)

### Lancement
```bash
# Construire et démarrer la stack locale (web :8080, MariaDB, phpMyAdmin :8081)
docker compose up -d --build
```

Accès locaux :
- Application : `http://localhost:8080/`
- Administration : `http://localhost:8080/php/admin/params.php`
- phpMyAdmin : `http://localhost:8081/`

---

## ✅ Boucle de Vérification Déterministe

```bash
# Lance toute la chaîne : lint PHP + lint JS + tests unitaires PHPUnit + Smoke Tests / HTML Lint
docker exec site-partoches composer check
```

---

## 🌍 Multi-Associations & Déploiement

Un seul dépôt Git alimente toutes les instances. Chaque association isole sa configuration dans `data/conf/params.ini` (`titreSite`, `urlSite`, `logoSite`, `theme = canopee|top5`, `proxyAllowedOrigin`) et ses médias/favicons dans `data/` (exclu de Git et des déploiements FTP).

- Déploiement Canopée : automatique sur push `master` via [`.github/workflows/ci-cd.yml`](./.github/workflows/ci-cd.yml) (voir [`documentation/politique-de-deploiement.md`](./documentation/politique-de-deploiement.md)).
- Montée de version Top 5 : voir [`documentation/migration-top5-hostinger.md`](./documentation/migration-top5-hostinger.md).
- Ressources lourdes & sauvegardes externes : `\\nassauvage\home\Projects\partoches\`.
