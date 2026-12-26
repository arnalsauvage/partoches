# 📜 Spec Domaine 06 — Utilisateurs, Authentification & Notes

> Voir [`SPEC.md`](../../SPEC.md) et `ADR-07`.

## Règles Métier (`RG-30` → `RG-35`)

- **RG-30 — Compte Invité Automatique** : Tout visiteur non connecté est initialisé sur le compte `invite` (`privilege = 0`). Si la table `utilisateur` est vide au boot, `configMysql.php` crée ce compte via requête préparée.
- **RG-31 — Sécurité de Session & Authentification** : Toute ouverture de session applique `if (session_status() === PHP_SESSION_NONE) session_start();` et `session_regenerate_id(true)` après login. Le chiffrement des mots de passe utilise `Chiffrement.php` (`Cryptor` OpenSSL + Base64), assurant la compatibilité native des comptes historiques Top 5 et Canopée.
- **RG-32 — Inscription Autonome & Activation Email (`US-000`)** : `UtilisateurInscriptionService` vérifie l'anti-bot, génère un `token_activation` (32 hex), crée le compte avec `est_actif = 0`, et envoie un lien d'activation vers `utilisateur_activation.php?token=...`. Un compte inactif ne peut pas se connecter.
- **RG-33 — Connexion Persistante 14 Jours (`US-082`, `ADR-07`)** : Lorsque l'utilisateur coche « Rester connecté (14 jours) », `AuthTokenService::creerToken()` génère un `selector` (32 hex) et un `validator` (64 hex), persiste `SHA-256(validator)` dans `auth_token`, et dépose le cookie `partoches_remember` (`HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS). À la déconnexion (`login.php?logoff=1`), le token est révoqué en BDD et le cookie supprimé.
- **RG-34 — Profils & Avatars** : Les avatars sont stockés dans `data/utilisateurs/` (avec reprise de `vignettes/` lors de la migration Top 5 v1 → v2) et servis avec vignettes WebP si disponibles.
- **RG-35 — Notations Utilisateurs** : Les membres connectés peuvent noter les morceaux (`noteUtilisateur`, table sensible à la casse `noteUtilisateur`) via `noteAjaxEnregistre.php` et `UtilisateurNote`.

## Contrats Principaux
- Pages : `login.php`, `utilisateur_inscription.php`, `utilisateur_activation.php`, `oubliMotDePasse.php`, `utilisateur_liste.php`, `utilisateur_form.php`
- Tests : `tests/UtilisateurTest.php`, `tests/UtilisateurInscriptionTest.php`, `tests/AuthTokenServiceTest.php`, `tests/ChiffrementTest.php`, `tests/UtilisateurNoteTest.php`, `cypress/e2e/01_auth.cy.js`, `cypress/e2e/02_inscription.cy.js`
