# 🎸 GEMINI.MD — Pont de Gouvernance Projet Partoches

> **Version 3.0 | Mise à jour : 2026-12-26 (`[MODIF-CONSTITUTION]` validée par le PO)**  
> Ce projet applique désormais la **Méthode Arnal v3.0 (*Spec-Driven & Agent-Ready*)** (`S:\Projects\00-methode-projets\`).

---

## 🚀 Protocole de Démarrage (Obligatoire)

À chaque début de session :
1. **Lire [`AGENTS.md`](./AGENTS.md)** en premier (carte du code, commandes de vérification, invariants absolus).
2. **Consulter [`SPEC.md`](./SPEC.md)** (et le fichier `docs/spec/` du domaine concerné) + **[`DECISIONS.md`](./DECISIONS.md)** avant toute modification.
3. **Consulter [`BACKLOG.md`](./BACKLOG.md)** pour les priorités produit et techniques.
4. **Cadrage & Reformulation** : reformuler la demande, proposer les options pertinentes, valider le diff de spec (Mode A si structurant) ou dérouler en Fast-Track (Mode B si ciblé).

---

## 🛡️ Règles Non Négociables (Rappel Synthétique)

- **Spec-First** : mettre à jour `SPEC.md` / `docs/spec/` avant le code ; purger tout code mort qui n'est plus dans la spec.
- **SOLID** : séparation Contrôleur (`.php`) / Service (`.php`) / Vue (`.phtml`), Heredoc + `echo` final unique.
- **Design System** : **aucun attribut `style="..."` inline** dans tout nouveau code PHP/PHTML.
- **Sécurité & BDD** : requêtes préparées obligatoires, zéro `fetch_row()`, migrations SQL numérotées dans `src/data/database/migrations/`, `session_regenerate_id(true)` au login, `__DIR__` pour les includes, **zéro secret ni PII** dans Git ou les logs.
- **Zero Fake Output** : exécuter réellement `docker exec site-partoches composer check` et rapporter les résultats bruts.
- **Commits & Traçabilité** : convention `<type>: <description courte> [<machine>]` (`monmac` ou `silencio-ii`) ; journal de bord humain dans [`REPONSES-GEMINI.md`](./REPONSES-GEMINI.md), historique livré dans [`CHANGELOG.md`](./CHANGELOG.md).
