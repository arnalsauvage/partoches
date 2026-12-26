# 📝 Journal de Bord Gemini (Projet Partoches)

### 📖 Résumé de la session (26 Décembre 2026 - Matin)
- **🚀 Mise en Ligne Recette `https://v2.partoches.top5.re`, Favicon Dynamique Hors Git & Outil Diagrammes Canopée→Top 5** :
    - **Déploiement & Migration Live sur Hostinger (`v2.partoches.top5.re`, dossier `/public_html/v2`, BDD `u715493341_partoches_v2`)** :
        - Déploiement complet du socle v2 (884 fichiers, `theme-top5.css`, `logo-top5.png`, migrations `000`→`006`), sécurisation `.htaccess` (`Require all denied` sur `data/conf`, `data/logs`, `data/backups`, `data/database` — HTTP 403 vérifié).
        - Synchronisation `rsync` serveur-à-serveur des médias v1 → v2 (1,6 Go `chansons`, 677 Mo `songbooks`, 596 Ko avatars).
        - Exécution de `migrate_top5_v1_to_v2.php --ini=...` (enrichi pour lire `params.ini` via `FichierIni` sans exposer de mot de passe) : 6/6 migrations OK, 15/15 tables, 724 chansons, 2 785 documents, 86 songbooks, 372/372 strums résolus, 41 utilisateurs actifs, 187 `Vidéo` normalisés.
        - Configuration DNS Cloudflare (`A v2.partoches -> 89.117.169.88`, DNS uniquement) + SSL Let's Encrypt Hostinger actif (`https://v2.partoches.top5.re/` HTTP 200).
    - **Favicon Dynamique Hors Git (`AdminService::generateFaviconFromLogo`, `params.php`, `params_view.phtml`, `params.js`, `params.css`, `html.php`, `listeMedias.php`)** :
        - Génération GD avec transparence de `data/site/favicon.png` (64×64) et `data/site/apple-touch-icon.png` (180×180) à partir du logo configuré (`logoSite`).
        - Stockage dans `data/site/` (exclu de `.gitignore` et de `.github/workflows/ci-cd.yml`) pour qu'aucun déploiement Git/FTP n'écrase la favicon d'une association.
        - Bouton **« Régénérer depuis le logo »** + aperçu live dans l'onglet Général de `params.php` (zéro style inline), servi en priorité via `getFaviconTagsHtml()`.
        - Générée immédiatement sur `v2.partoches.top5.re` depuis `logo-top5.png` (HTTP 200 `image/png`).
    - **Outil Diagrammes Moderne (`v2/html/diagrammes/`)** :
        - Copie de la version moderne Canopée (`index.html`, `grille.html`, `accords.html`, `api/`, `assets/`, `Accords/`) en conservant le logo Canopée + ajout du bandeau de valorisation CSS **« Un outil proposé par Canopée Musique pour Top 5 — Club Ukulélé »** avec bouton de retour vers Partoches Top 5.
    - **Fix Visibilité du Menu « Playlists » pour tous (`src/public/php/navigation/menu.php`)** :
        - Le lien `Playlists` était imbriqué dans `if ($privilege > $GLOBALS["PRIVILEGE_MEMBRE"])` avec `Utilisateurs`, le rendant invisible aux visiteurs non connectés et aux membres simples alors que `playlist_liste.php` et `playlist_voir.php` sont déjà ouverts en lecture seule (boutons de création/édition protégés).
        - Sortie de `$lienPlaylists` pour tous dans la barre de navigation (juste après `Songbooks`), déployé sur `v2.partoches.top5.re` et vérifié en navigation anonyme.
    - **Fix Téléchargement Documents Office (`.docx`, `.doc`, `.odt`, `.pptx`, `.xlsx`, `.rtf`) dans `src/public/.htaccess`** :
        - Cause racine : LiteSpeed sur Hostinger servait les `.docx` en `Content-Type: text/plain` + `X-Content-Type-Options: nosniff`, affichant le binaire `PK...` dans le navigateur au lieu de télécharger le fichier.
        - Correctif déployé en local et sur `v2.partoches.top5.re` : ajout des `AddType` explicites (`mod_mime`) + `Header set Content-Disposition "attachment"` (`mod_headers`) vérifié en direct (`Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document`, `Content-Disposition: attachment`).
    - **Validation & Non-Régression** :
        - Ajout de `testGenerateFaviconFromTop5LogoAndServeOutsideGit()` dans `tests/MultiInstanceThemeTest.php` (**6/6 tests OK**, 21 assertions).
        - **56 / 56 Smoke Tests & HTML Lint validés** (622 assertions). *(Note locale : 199/200 sur PHPUnit suite à la recréation du conteneur local depuis l'image `partoches-web` sans couche `libwebp` — à reconstruire si besoin via `docker build`, sans impact prod Hostinger.)*

### 📖 Résumé de la session (26 Décembre 2026 - Nuit)
- **🎸 Montée de Version Top 5 (`partoche.top5.re`) — Socle Multi-Associations, Migration v1 → v2 & Identité Visuelle Top 5** :
    - **Audit & Analyse Comparative (Dump Top 5 PHP 7.2 / MariaDB 12.3 vs Canopée v2)** :
        - Volumétrie analysée sans aucune exposition de PII : 724 chansons, 2 785 documents, 86 songbooks, 155 strums, 372 liens strum (100 % résolubles), 196 liens URL, 1 985 notes, 41 utilisateurs (mots de passe nativement compatibles via `Chiffrement.php`).
        - Écarts critiques identifiés : 4 tables manquantes (`playlist`, `lienchansonplaylist`, `auth_token`, `migrations`), colonnes manquantes sur `chanson` (`cover`, `publication`, `tonalite_originale`) et `strum` (`nom`, `swing`), casse minuscule `lienurl.nomtable`/`idtable` à aligner sur `nomTable`/`idTable`, et colonnes `char(64)`/`char(128)`/`tinytext` à élargir.
    - **Lot 1 — Migration SQL Idempotente & Script CLI (`000_align_legacy_schema.sql`, `scripts/migrate_top5_v1_to_v2.php`)** :
        - Création de `src/data/database/migrations/000_align_legacy_schema.sql` (100 % idempotent sur v1 comme v2) : ajout des colonnes manquantes, élargissement des types, renommage conditionnel `nomtable` → `nomTable` / `idtable` → `idTable`, et normalisation des types `lienurl` (`vidéo`/`Video`/URL égarée → `Vidéo`).
        - Création du script CLI répétable `scripts/migrate_top5_v1_to_v2.php` appliquant `000` → `006`, enregistrant les versions dans `migrations`, et vérifiant l'intégrité post-migration sans PII.
        - Répétition à blanc validée sur une base isolée Docker (`dbPartoches_top5_test`, supprimée après test) : 1er passage OK (6 migrations, 15/15 tables, 372/372 strums, 187 `Vidéo`), 2e passage 100 % idempotent, hydratation des modèles PHP v2 validée.
    - **Lot 2 — Dé-hardcodage Multi-Associations (`configMysql.php`, `html.php`, `chanson_meta.php`, `MediaService.php`, `getdoc.php`)** :
        - Chargement dynamique de `theme` (`$_SESSION['themeSite']`, défaut `canopee`) et `proxyAllowedOrigin` (`$_SESSION['proxyAllowedOrigin']`) depuis `params.ini`, avec protection défensive `chanson.cover` avant `publication` et email invité paramétrable via requête préparée.
        - `chanson_meta.php` utilise désormais `$_SESSION['urlSite']` pour `url_fiche`.
        - `MediaService::getAllowedProxyOrigin()` centralise l'origine proxy autorisée (avec valeur `none` pour la désactiver sur Top 5), utilisée aussi par `getdoc.php`.
        - `envoieFooter()` utilise `$_SESSION['titreSite']` pour le copyright dynamique.
    - **Lot 3 — Identité Visuelle Top 5 & Sélecteur de Thème (`theme-top5.css`, `logo-top5.png`, `params.php`, `listeMedias.php`)** :
        - Intégration du logo dans `src/public/images/navigation/logo-top5.png`.
        - Création de `src/public/css/theme-top5.css` basé sur la palette exacte du logo (Noir `#040101`/`#141212`, Jaune Or `#EEB91B`, Rouge `#EA1A22`, Blanc chaud `#FEF8F8`), chargé dynamiquement uniquement quand `theme = top5` (zéro impact sur Canopée, zéro `style="..."` inline).
        - Ajout du sélecteur `Thème visuel` et du champ `Origine Proxy autorisée` dans l'onglet Général de `params.php`.
    - **Lot 4 — Documentation Déploiement Hostinger** :
        - Rédaction du guide clé en main `documentation/migration-top5-hostinger.md` (stratégie Blue/Green `v2.partoche.top5.re` en PHP 8.2, commandes SSH `rsync` + `mysqldump` + migration, recette et bascule avec rollback en 30 secondes).
    - **Validation & Non-Régression** :
        - Ajout de `tests/MultiInstanceThemeTest.php` (5 tests unitaires : thème par défaut Canopée, chargement Top 5, assainissement anti-traversal, copyright dynamique, origine proxy).
        - **199 / 199 tests PHPUnit validés** (1 033 assertions, 2 skipped existants).
        - **56 / 56 Smoke Tests & HTML Lint validés** (619 assertions, 100 % succès).

### 📖 Résumé de la session (13 Novembre 2026 - Soirée)
- **⚡ US-087 — Affichage des playlists associées sur la page chanson (`chanson_voir`)** :
    - **Contexte & Objectif** :
        - Permettre aux visiteurs consultant une chanson (`chanson_voir.php`) de voir toutes les playlists dans lesquelles cette chanson est citée (`lienchansonplaylist`).
        - Affichage clair de la vignette de la playlist (mosaïque, téléversement ou fallback visuel Canopée), du titre, avec lien direct au clic sur la vignette vers `playlist_voir.php?id={id}`.
    - **Modifications Apportées** :
        - **`ChansonRepository.php`** : Ajout de la méthode `getPlaylists(int $idChanson): ?mysqli_result` effectuant la jointure préparée `playlist` <-> `lienchansonplaylist`.
        - **`ChansonService.php`** : Intégration des `$playlists` dans le jeu de données `$viewData` et ajout du helper `getPlaylistThumbnailUrl(array $pl): string` avec support des chemins relatifs web, mosaïques et fallbacks.
        - **`chanson_voir_view.phtml`** : Ajout de la section « Playlists associées » sous forme de grille responsive de vignettes avec titre tronqué et lien vers `playlist_voir.php`.
        - **`styles-communs.css`** : Classes Design System `.playlist-thumb`, `.playlist-img-voir`, `.playlist-thumb-placeholder`, `.playlist-caption-title` (0 style inline).
        - **`tests/ChansonTest.php`** : Test unitaire `testChansonPlaylists()` validant la récupération des playlists d'une chanson, la résolution des URLs d'images et le nettoyage BDD.
    - **Conformité & Standards** :
        - Zéro attribut `style="..."` introduit (conformité Constitution).
        - Requêtes préparées PDO / MySQLi.

### 📖 Résumé de la session (13 Novembre 2026 - Fin d'après-midi)
- **⚡ US-086 — Formulaire modal de duplication sélective d'une chanson (Réservé Admin)** :
    - **Contexte & Objectif** :
        - Évolution de l'US-086 : remplacer la duplication automatique par un formulaire modal interactif permettant à l'administrateur de personnaliser le titre et de cocher sélectivement les fichiers, les rythmiques et les liens à dupliquer (décochés par défaut).
    - **Modifications Apportées** :
        - **`chanson_dupliquer_modal_ajax.php`** : Contrôleur AJAX générant le formulaire de duplication dans une modale Bootstrap 3 avec champ titre, récapitulatif des attributs et 3 panneaux à cocher avec boutons « Tout cocher / Tout décocher ».
        - **`src/public/js/chanson_dupliquer.js`** : Script client gérant l'ouverture dynamique via `ouvrirModalDupliquer(id)` et la sélection groupée via `cocherTous(classe, etat)`.
        - **`Chanson.php`** : `Chanson::dupliqueChanson(int $idChanson, array $selectedDocIds = [], array $selectedStrumIds = [], array $selectedLienIds = [], ?string $nouveauNom = null): int` gérant la duplication sélective des fichiers (BDD + fichiers physiques sous `data/chansons/{newId}/`), strums et liens.
        - **`chanson_post.php`** : Récupération des tableaux `doc_ids`, `strum_ids`, `lien_ids` et du titre personnalisé.
        - **`chanson_liste.php`** : Appel de la modale au clic sur le bouton d'action et inclusion du markup modal + JS pour les admins.
        - **`styles-communs.css`** : Classes CSS dédiées (`.dupliquer-btn-group-toggle`, `.dupliquer-item-label`, `.modal-duplication-loading`) garantissant zéro style inline.
        - **`tests/ChansonTest.php`** : Test unitaire complet vérifiant les cas par défaut (zéro élément copié) et sélectif (éléments choisis copiés avec succès).
    - **Conformité & Standards** :
        - Zéro attribut `style="..."` introduit (conformité Constitution).
        - Protection d'accès stricte `estAdmin()`.

### 📖 Résumé de la session (13 Novembre 2026 - Après-midi)
- **⚡ US-086 — Duplication d'une chanson en vue liste (Réservé Admin)** :
    - **Contexte & Objectif** :
        - Permettre à l'administrateur de dupliquer directement une chanson depuis la page de liste (`chanson_liste.php?vue=liste`).
        - Publication immédiate de la copie avec l'ensemble de ses attributs musicaux (`nom`, `interprete`, `annee`, `tempo`, `mesure`, `pulsation`, `tonalite`, `tonaliteOriginale`, `cover`, `idUser`, `publication = 1`, `datePub` à aujourd'hui, `hits = 0`).
        - Duplication automatique de tous les liens associés : URLs externes (`LienUrl`) et rythmiques (`LienStrumChanson`).
        - Exclusion stricte de tous les documents attachés (aucune copie en BDD ni dans `data/chansons/`).
    - **Modifications Apportées** :
        - **`Chanson.php`** : Ajout de la méthode statique métier `Chanson::dupliqueChanson(int $idChanson): int`.
        - **`chanson_post.php`** : Prise en charge du mode `mode=DUP` sécurisé par `estAdmin()`, avec redirection vers `chanson_form.php?id=$newId&msg=OK_DUP`.
        - **`chanson_liste.php`** : Bouton d'action Dupliquer (`glyphicon-duplicate`) pour les administrateurs avec confirmation JS et groupement Bootstrap propre.
        - **`ChansonFormNewRenderer.php` & `chanson_form_classic.php`** : Affichage du toast Toastr de confirmation `msg=OK_DUP`.
        - **`tests/ChansonTest.php`** : Test unitaire `testDupliqueChanson()` vérifiant la copie des attributs, liens, strums et l'absence totale de documents attachés.
    - **Conformité & Standards** :
        - 0 style inline introduit (classes Bootstrap `btn-group btn-group-xs`).
        - Protection d'accès stricte `estAdmin()`.

### 📖 Résumé de la session (11 Novembre 2026 - Soirée)
- **⚡ US-085 — Sprint Technique « Clean Assoc BDD » — Lot 4 : Utilisateurs, Administration & Socle Technique (`Utilisateur`, `AdminService`, `BackupService`, `DataAuditService`, `Footer`, `compteur`, `configMysql`, `html`, `mysql`, `utilisateurBand_form`)** :
    - **Contexte & Objectif** :
        - Éradication définitive des derniers `fetch_row()`, `$row[0]`, `$row[1]` et requêtes `SELECT *` sur l'ensemble de l'infrastructure, l'administration, l'authentification et les helpers partagés.
        - **Bilan US-085** : ZERO `fetch_row()` restant dans l'intégralité du code source applicatif PHP de Partoches (`src/public/php/`).
    - **Modifications Apportées** :
        - **`Utilisateur.php`** :
            - `chercheUtilisateurParEmail()`, `chercheUtilisateurs()`, `chercheUtilisateur()`, `chercheUtilisateurParLeLogin()` : projection SQL explicite des 14 colonnes de la table `utilisateur`.
            - `chercheUtilisateur()` & `chercheUtilisateurParLeLogin()` : retour hybride associatif + indexé (`array_merge(array_values($ligne), $ligne)`) pour compatibilité ascendante totale.
            - `activeCompteParToken()` : mise à jour et retour propre en tableau associatif.
            - `portraitDesUtilisateurs()` : hydratation double associative et indexée `$tableau[$uId]['login']` et `[0]`.
            - `selectUtilisateur()` : passage à `fetch_assoc()` et exploitation des clés nommées (`login`, `prenom`, `nom`).
            - `getNombreChansons()` : calcul avec `SELECT COUNT(*) AS total` et `fetch_assoc()`.
        - **`AdminService.php`** :
            - `getMigrationsStatus()` : lecture de version avec `$row['version'] ?? $row[0]`.
            - `checkOrphanDirectories()` : récupération des IDs de chansons existantes via `fetch_assoc()`.
        - **`BackupService.php` & `DataAuditService.php`** :
            - Remplacement de tous les `fetch_row()` par `fetch_assoc()` (`SHOW TABLES`, `SHOW CREATE TABLE`, comptages, vérification des dossiers orphelins).
        - **Socle & Utilitaires (`Footer.php`, `compteur.php`, `configMysql.php`, `html.php`, `mysql.php`, `utilisateurBand_form.php`)** :
            - `Footer.php` : lecture et vérification d'existence en `fetch_assoc()`.
            - `compteur.php` : incrémentation de hits avec `$row['hits']`.
            - `mysql.php` : `chargeLibelles()` et `augmenteHits()` 100% associatifs.
            - `html.php` : `champSelect()` migré sur `fetch_assoc()`.
            - `utilisateurBand_form.php` : calculs de scores de groupe et sélection de membres en `fetch_assoc()`.
    - **Validation & Non-Régression** :
        - 194 / 194 tests PHPUnit validés (100% Succès, 1020 assertions).
        - 28 / 28 Smoke tests & HTML lint validés (100% Succès, 168 assertions).

- **⚡ US-085 — Sprint Technique « Clean Assoc BDD » — Lot 3 : Catalogue & Chansons (`Chanson`, `ChansonRepository`, `ChansonService`, `ChansonFormRenderer`, `chanson_post`, `chanson_voir_view`, `Strum`, `UtilisateurNote`)** :
    - **Contexte & Objectif** :
        - Éradication intégrale des index numériques (`fetch_row()`, `$row[0]`, `$row[1]`) et normalisation des requêtes `SELECT` sur le coeur de métier du catalogue des chansons, rythmiques et notations.
    - **Modifications Apportées** :
        - **`ChansonRepository.php`** :
            - `search()` : passage à `fetch_assoc()` et `$row['id']`.
            - `count()` : requête explicite `SELECT COUNT(chanson.id) AS total`, exploitation de `$row['total']`.
            - `getLinks()` : projection explicite des 9 colonnes de `lienurl` (`id, nomTable, idTable, url, type, description, date, idUser, hits`).
        - **`ChansonService.php`** :
            - Extraction de l'utilisateur avec repli associatif robuste `$userRow['pseudo'] ?? $userRow['nom']`.
            - Parcours des documents et rythmiques strums via `fetch_assoc()`, extraction du pattern rythmique nommé `$l['strum']`.
        - **`Chanson.php`** :
            - `loadInstance()` et `chercheChansonParLeNom()` : projection explicite des 14 colonnes de la table `chanson`.
            - `delete()` : suppression des documents associés via `fetch_assoc()` et `$row['id']`.
        - **`ChansonFormRenderer.php` & `chanson_post.php`** :
            - `renderFiles()`, `renderTrash()`, `renderLinks()` : éradication de `fetch_row()`, manipulation propre des clés associatives (`id`, `url`, `type`, `description`, `date`, `idUser`, `hits`).
            - `REGEN_THUMBS` : parcours `fetch_assoc()` des documents.
        - **Vue Fiche Chanson (`chanson_voir_view.phtml`)** :
            - Remplacement des boucles de liens et songbooks par `fetch_assoc()`, exploitation de `$l['id']`, `$sb['id']` et `$sb['nom']`.
        - **Strums & Notes (`Strum.php`, `UtilisateurNote.php`)** :
            - `Strum.php` : comptage d'usage via `SELECT COUNT(*) AS total`, parcours des chansons associées en `fetch_assoc()` et `$ligne['idChanson']`.
            - `UtilisateurNote.php` : projection explicite `SELECT id, idUtilisateur, nomObjet, idObjet, note`, hydratation `mysqlRowVersObjet` 100% associative.
    - **Validation & Non-Régression** :
        - 194 / 194 tests PHPUnit validés (100% Succès, 1020 assertions).
        - 28 / 28 Smoke tests & HTML lint validés (100% Succès, 168 assertions).

- **⚡ US-085 — Sprint Technique « Clean Assoc BDD » — Lot 2 : Songbooks & Médias (`Songbook`, `MediaRepository`, `MediaService`, `songbook_form`, `songbook_voir`, `songbook-portfolio`, `songbook_corbeille`)** :
    - **Contexte & Objectif** :
        - Poursuite de l'éradication des index numériques (`fetch_row()`, `$row[0]..$row[9]`) et requêtes `SELECT *` sur le domaine des Songbooks et de la médiathèque.
    - **Modifications Apportées** :
        - **`MediaRepository.php`** :
            - `chercheMedia()` : projection explicite `SELECT id, type, titre, image, auteur, lien, description, tags, datePub, hits FROM media`.
            - `mysqlRowVersObjet()` : hydratation 100% associative `$ligne['id']`, `$ligne['titre']`, etc. avec repli défensif indexé.
            - `chercheMediasParType()`, `chercheTousLesMedias()`, `getIdChansonAssocie()` : utilisation de `fetch_assoc()`, `SELECT COUNT(*) AS total`.
        - **`MediaService.php`** :
            - Migration intégrale des méthodes de batch (`chercheNdernieresPartoches`, `chercheNderniersAudios`, `chercheNdernieresVideos`, `chercheAutresDocuments`) sur `fetch_assoc()` et clés nommées (`id`, `nom`).
        - **`Songbook.php`** :
            - `chercheSongbooks()`, `chercheSongbook()`, `imageSongbook()` : projections SQL explicites de colonnes nommées, élimination de `fetch_row()` et `mysqli_fetch_row()`.
            - `chercheSongbook()` : retour au format hybride associatif + indexé `array_merge(array_values($data), $data)`.
            - `CreeSongBookPdf()` : requête nommée explicite avec alias déterministes (`doc_nom`, `chanson_nom`, `chanson_id`, `doc_version`) et parcours `fetch_assoc()`.
        - **Vues & Formulaires Songbook (`songbook_form.php`, `songbook_voir.php`, `songbook-portfolio.php`, `songbook_corbeille.php`)** :
            - Remplacement de tous les appels `fetch_row()` par `fetch_assoc()`.
    - **Validation & Non-Régression** :
        - 194 / 194 tests PHPUnit validés (100% Succès, 1020 assertions).
        - 28 / 28 Smoke tests & HTML lint validés (100% Succès, 168 assertions).

- **⚡ US-085 — Sprint Technique « Clean Assoc BDD » — Lot 1 : Liens & Playlists (`LienDocSongbook`, `LienStrumChanson`, `LienUrl`, `playlist`)** :
    - **Contexte & Objectif** :
        - Éradication de la dette technique liée aux accès SQL par index numériques (`fetch_row()`, `$row[0]`, `$row[1]`) et requêtes non déterministes `SELECT *` sur les tables de liaisons et de playlists.
        - Remplacement systématique par `fetch_assoc()`, projection SQL explicite de colonnes nommées, et accès par clés associatives (`$row['id']`, `$row['nom']`).
        - Rétrocompatibilité garantie sur les wrappers et fonctions historiques grâce au format hybride `array_merge(array_values($ligne), $ligne)`.
    - **Modifications Apportées** :
        - **`LienDocSongbook.php`** : Projection explicite `SELECT id, idDocument, idSongbook, ordre`, `fetch_assoc()`, typage entier strict, calcul de comptage `SELECT COUNT(*) AS total`.
        - **`LienStrumChanson.php`** : Projection explicite `SELECT id, idChanson, idStrum, strum, ordre`, élimination de `fetch_row()`, `MAX(ordre) AS max_ordre`.
        - **`LienUrl.php` & `lienurl_voir.php` & `lienurl_liste.php`** : Projections explicites des 9 colonnes nommées, `fetch_assoc()`, éradication des index numériques `$lienurl[0..5]` et `$resultat[8]`.
        - **`lienChansonPlaylist.php`** : Remplacement des derniers reliquats `fetch_row()` par `fetch_assoc()` et `COUNT(*) AS total`.
        - **`playlist.php` & `playlist_liste.php`** : Projection explicite `SELECT id, nom, description, date_creation, id_utilisateur, type, criteres, image, hits FROM playlist`, parcours des cartes en `fetch_assoc()`, sécurisation de `infosPlaylist()`.
        - **Tests unitaires (`tests/LienDocSongbookTest.php`)** : Adaptation du mock mysqli pour valider la requête nommée et les clés associatives.
    - **Validation & Non-Régression** :
        - 194 / 194 tests PHPUnit validés (100% Succès, 1020 assertions).
        - 28 / 28 Smoke tests & HTML lint validés (100% Succès, 168 assertions).

- **🩹 Fix Régression : Ajout et Affichage des Morceaux en Playlist (`lienChansonPlaylist.php`, `playlist_form_view.phtml`)** :
    - **Contexte & Symptôme PO** :
        - Lors de l'ajout d'un morceau dans une playlist, le toast « Morceau ajouté avec succès ! » s'affichait bien, mais le morceau n'apparaissait ni dans l'onglet « Morceaux » du formulaire, ni dans `playlist_voir.php`.
    - **Causes Racines Identifiées** :
        - Dépendance fragile aux index numériques (`fetch_row()`) lors de `SELECT * FROM lienchansonplaylist` : selon que la table a été créée historiquement ou via la migration `001_playlists_and_dynamic_mode.sql` (Hostinger Prod), l'ordre physique des colonnes `id_chanson` et `id_playlist` différait, provoquant une inversion de colonnes lors de la réorganisation par `ordonneLiensPlaylist()`.
        - Les morceaux ajoutés se retrouvaient enregistrés avec `id_chanson = playlist_id` et `id_playlist = chanson_id`, devenant invisibles pour les requêtes de consultation de la playlist.
    - **Correctifs Apportés (SOLID & Canopée)** :
        - **Module Liens (`lienChansonPlaylist.php`)** :
            - Normalisation stricte de toutes les requêtes de sélection avec colonnes explicites (`SELECT id, id_chanson, id_playlist, ordre`), garantissant un mapping déterministe quel que soit le moteur MariaDB.
            - Bascule intégrale de `ordonneLiensPlaylist()`, `remonteTitrePlaylist()`, `descendTitrePlaylist()` sur un accès associatif nommé (`$ligne['id_chanson']`, `$ligne['id_playlist']`, `$ligne['ordre']`, `$ligne['id']`).
        - **Vue Formulaire (`playlist_form_view.phtml`)** :
            - Remplacement de l'accès numérique `$ligne[1]`, `$ligne[3]` par `fetch_assoc()` (`$ligne['id_chanson']`, `$ligne['ordre']`, `$ligne['id']`).
            - Ajout d'une vérification de robustesse `if (!$ch) continue;`.
        - **Auto-Réparation Opportuniste (`PlaylistFormService.php`)** :
            - Injection dans `prepareData()` d'une requête de réparation automatique et idempotente qui détecte et rétablit instantanément les liens inversés existants en BDD dès l'ouverture de la playlist.
    - **Tests & Validation** :
        - Ajout de `testAddSongAndCheckOrderAndDisplay()` et `testAutoRepairInvertedLinks()` dans `tests/PlaylistFormAjaxAndUploadTest.php`.
        - **194 / 194 tests PHPUnit validés (100% Succès, 1015 assertions)**.
        - **28 / 28 Smoke Tests & HTML Lint validés (100% Succès, 168 assertions)**.

- **🛠️ Fix Communication Serveur AJAX & Robustesse Mosaïque Playlist (`playlist_form.php`)** :
    - **Contexte & Symptôme PO** :
        - Lors du clic sur « Prévisualiser la mosaïque », un toast d'erreur apparaissait : « Erreur technique lors de la communication serveur. ».
    - **Causes Racines Identifiées** :
        - Pollution du flux JSON en cas de warnings/notices PHP ou dépréciations float-to-int dans `imagecopyresampled` (PHP 8.2), provoquant un `parsererror` côté jQuery `$.ajax`.
        - Absence de tampon de sortie nettoyé (`ob_start()` / `ob_clean()`) dans le point de terminaison `playlist_mosaic_ajax.php`.
        - Résolution de chemins locaux d'images perturbée par d'éventuels paramètres d'URL (`?v=...`) ou variations entre l'arborescence Docker locale et celle de Hostinger Prod.
        - Gestion d'erreur opaque côté frontend (`playlistform.js`), masquant le code HTTP et le message retourné par le serveur.
    - **Correctifs Apportés (SOLID & Canopée)** :
        - **Endpoint AJAX (`playlist_mosaic_ajax.php`)** :
            - Introduction de la fonction `sendMosaicJsonResponse()` avec tamponnage de sortie propre (`ob_start()`, `ob_clean()`), en-tête `charset=utf-8` et compatibilité native avec PHPUnit.
        - **Service Métier (`PlaylistFormService.php`)** :
            - Création du résolveur robuste `resolveLocalFilePath(string $url): string` qui assainit l'URL (`parse_url`), élimine les query strings de cache-busting et teste les chemins racines multi-environnements.
            - Sécurisation des dimensions GD dans `imagecopyresampled()` avec casting strict en `(int)` pour éliminer toute notice de perte de précision en PHP 8.2+.
            - Sécurisation de `imagejpeg` avec vérification de persistance physique et levée d'une `RuntimeException` explicite en cas de restriction de droits d'écriture sur le répertoire `data/playlists`.
            - Remplacement de l'appel direct `iconv` par un appel sécurisé avec vérification de retour dans `slugify()`.
        - **Frontend JS (`playlistform.js`)** :
            - Amélioration des callbacks `error:` pour `preview` et `apply` : journalisation `console.error` détaillée et extraction du message d'erreur contextualisé (`xhr.responseJSON?.error`, statuts 403, 404 ou texte serveur).
    - **Tests & Validation** :
        - Ajout du test unitaire `testPlaylistMosaicAjaxEndpointPreviewSuccess()` dans `tests/PlaylistFormAjaxAndUploadTest.php`.
        - Validation de syntaxe JS sans erreur (`node -c src/public/js/playlistform.js`).
        - **192 / 192 tests PHPUnit validés (100% Succès, 1004 assertions)**.
        - **28 / 28 Smoke Tests & HTML Lint validés (100% Succès, 168 assertions)**.

### 📖 Résumé de la session (11 Novembre 2026 - Fin de Journée)
- **🎨 US-084 — Mosaïques Multi-formats NxN & Harmonisation Chromatique pour Playlists (`playlist_form.php`)** :
    - **Demande PO & Spécification Agile** :
        - Permettre de composer des mosaïques carrées de n'importe quelle taille : $2 \times 2$ (4), $3 \times 3$ (9), $4 \times 4$ (16), $5 \times 5$ (25 pochettes).
        - Proposer un agencement automatique des pochettes selon leurs couleurs (Arc-en-ciel, Luminosité, Chaud-Froid Canopée).
        - Fournir un bouton de remplissage automatique rapide pour composer une mosaïque complète en 1 clic.
    - **Architecture & Implémentation (SOLID & Canopée)** :
        - **Algorithme d'Harmonisation Chromatique (`PlaylistFormService.php`)** :
            - Extraction de la couleur dominante moyenne RGB par échantillonnage GD ultra-rapide ($1 \times 1$ pixel, $< 2\text{ ms}$).
            - Conversion mathématique pure RGB $\to$ HSL (Teinte $0^\circ \to 360^\circ$, Saturation, Luminosité).
            - Mode **🌈 Arc-en-ciel** : tri par Teinte avec agencement en serpentin (zigzag 2D) garantissant une continuité fluide entre lignes adjacentes.
            - Mode **☀️ Luminosité** : tri par clarté ascendante ($L$).
            - Mode **🍂 Chaud vers Froid** : tri par distance thermique par rapport aux tons chauds/bois Canopée (orange $30^\circ$).
        - **Générateur Universel de Mosaïques $N \times N$** :
            - Calcul dynamique de la grille, découpage en tuiles carrées, redimensionnement et recadrage centré (crop) via GD.
            - Canevas haute définition : $400 \times 400\text{ px}$ pour $2 \times 2$, et $600 \times 600\text{ px}$ pour $3 \times 3$, $4 \times 4$ et $5 \times 5$.
            - Nommage horodaté unique (`slug_idPlaylist_timestamp.jpg`) évitant tout effet de cache HTTP.
        - **Hotfix JS (`playlistform.js`)** :
            - Échappement des apostrophes dans les chaînes de caractères (lignes 160 et 273 : `Génération de l\'aperçu...`, `L\'illustration...`), résolvant le `SyntaxError: missing ) after argument list`.
            - Validation syntaxique Node.js validée sur l'ensemble des fichiers JS de `public/js/`.
        - **Workflow Prévisualisation & Validation Découplée (`PlaylistFormService.php`, `playlist_mosaic_ajax.php`)** :
            - `action: preview` : génère un fichier temporaire préfixé (`preview_slug_id_time.jpg`) sans écraser la BDD ni la pochette en ligne.
            - `action: apply` : convertit et officialise l'aperçu (`applyMosaicPreview`), met à jour la colonne `playlist.image` en BDD et purge les fichiers temporaires.
            - `action: cancel` : supprime l'aperçu temporaire et rétablit l'état antérieur.
            - Enregistrement formulaire principal : prise en charge automatique si l'utilisateur valide le formulaire complet avec un aperçu ouvert.
        - **Contrôleur AJAX (`playlist_mosaic_ajax.php`)** :
            - Prise en charge des paramètres `grid_size` (4, 9, 16, 25) et `color_order`.
            - Sécurisation `PRIVILEGE_EDITEUR` et mise à jour immédiate en BDD.
        - **Interface Utilisateur & Expérience (`playlist_form_view.phtml`, `playlistform.js`, `playlistform.css`)** :
            - Sélecteur de grille par boutons pills segmentés ($2 \times 2$, $3 \times 3$, $4 \times 4$, $5 \times 5$).
            - Bouton `[ ⚡ Remplir auto ]` qui sélectionne instantanément les $N^2$ premières pochettes disponibles.
            - Sélecteur déroulant de tri de couleur (`mosaic-color-order`).
            - Bouton d'action dynamique indiquant la taille choisie et le nombre de pochettes sélectionnées.
            - Respect strict de la Règle 4 (aucun `style="..."` inline, déport 100% CSS).
    - **Tests & Non-Régression** :
        - Ajout de `testGenerateMosaicGridNxNAndColorHarmony()` dans `tests/PlaylistFormAjaxAndUploadTest.php` validant l'extraction HSL, les tris chromatiques et la génération $3 \times 3$ à $600 \times 600\text{ px}$.
        - **190 / 190 tests PHPUnit validés (100% Succès, 985 assertions)**.
        - **28 / 28 Smoke Tests & HTML Lint validés (100% Succès, 441 assertions)**.
- **🎨 Bouton de Génération Immédiate de Mosaïque de Playlist avec Aperçu Visuel Réactif (`playlist_form.php`)** :
    - **Demande PO & Spécification Agile** :
        - Lors de la sélection des 4 pochettes pour la mosaïque, absence de bouton d'action explicite : l'utilisateur cherchait où cliquer pour valider son choix, cliquait sur "Enregistrer", mais le rafraîchissement ne montrait aucun changement à cause du cache navigateur sur le nom statique `.jpg`.
        - Ajout d'un bouton d'action dédié : « Générer la pochette de playlist avec ces images ».
    - **Architecture & Implémentation (SOLID & OWASP)** :
        - **Endpoint AJAX dédié (`playlist_mosaic_ajax.php`)** :
            - Protégé par `PRIVILEGE_EDITEUR`, validation stricte des paramètres (1 à 4 pochettes).
            - Appelle `PlaylistFormService::generateMosaic($covers, $playlistNom, $idPlaylist)`.
            - Met à jour immédiatement la colonne `playlist.image` via requête préparée SQL si `$idPlaylist > 0`.
            - Renvoie JSON avec horodatage de cache-busting (`?v=timestamp`).
        - **Service Métier (`PlaylistFormService.php`)** :
            - Nommage dynamique unique avec horodatage (`slug_idPlaylist_timestamp.jpg`), empêchant tout problème de cache navigateur HTTP 304.
            - Purge opportuniste des anciennes mosaïques de la même playlist pour préserver le disque.
        - **Vue & Script Dédié (`playlist_form_view.phtml` & `playlistform.js`)** :
            - Bouton `.btn-generate-mosaic` stylisé Canopée (désactivé si 0 pochette, activé de 1 à 4).
            - Au clic, spinner animé (`.spin`), appel AJAX, mise à jour instantanée du composant "Illustration actuelle" sous les yeux de l'utilisateur, toastr de succès et assignation de `#fimage`.
            - Correction des ID HTML dupliqués (`id="playlist_id"`, `id="form_ajout_chanson_playlist_id"`, `id="form_import_songbook_playlist_id"`).
    - **Tests & Non-Régression** :
        - Ajout de 2 tests dans `tests/PlaylistFormAjaxAndUploadTest.php` : `testGenerateMosaicWithCovers()` et `testPlaylistMosaicAjaxEndpointRejectsNonEditor()`.
        - **189 / 189 tests PHPUnit validés (100% Succès)**.
        - **28 / 28 Smoke Tests & HTML Lint validés (100% Succès)**.

### 📖 Résumé de la session (11 Novembre 2026 - Fin d'Après-midi)
- **🖼️ Génération Automatique des Vignettes WebP à la Volée pour les Mosaïques de Playlist (`playlist_form.php`)** :
    - **Demande PO & Contexte** :
        - Dans le formulaire de playlist (`playlist_form.php`), lorsqu'une couverture n'avait pas encore de miniature WebP (`-mini.webp`), la page servait l'image originale en haute définition (lourde) ou échouait si un chemin obsolète était utilisé.
        - Le PO a demandé que le site génère automatiquement la vignette WebP dès qu'il en a besoin et qu'elle manque, sans forcer un passage par un batch manuel dans les outils d'administration.
    - **Architecture & Implémentation** :
        - **`PlaylistFormService::getThumbnailUrlForCover(string $coverUrl): string`** :
            - Détecte l'URL de couverture, extrait le sous-dossier (`chansons`, `songbooks`, `playlists`), vérifie la présence de la miniature `-mini.webp`.
            - S'appuie sur `Image::getThumbnailUrl()` qui utilise l'extension GD pour redimensionner (100x100 max) et encoder en WebP à la volée.
            - Renvoie immédiatement le chemin racine normalisé `/data/.../-mini.webp` pour l'attribut `src` du navigateur.
        - **`src/public/php/lib/Image.php`** :
            - Correction d'un bug de recalcul : lors de la recherche d'une image alternative dans le dossier de la chanson, `$pathInfo`, `$thumbPath` et `$thumbUrl` sont désormais réactualisés avec le fichier réel trouvé, garantissant que l'extension et le chemin générés soient conformes.
        - **`Dockerfile` & Environnement Docker local** :
            - Ajout de `libwebp-dev` et de `--with-webp` dans la configuration GD pour supporter la génération native de WebP localement et en CI.
        - **Tests & Non-Régression** :
            - Ajout du test unitaire `testThumbnailGenerationOnTheFly()` dans `tests/PlaylistFormAjaxAndUploadTest.php` (7 tests, 20 assertions, 100% succès).
            - **187 / 187 tests PHPUnit validés (100% Succès)**.
            - **28 / 28 Smoke Tests & HTML Lint validés (100% Succès)**.

### 📖 Résumé de la session (11 Novembre 2026 - Après-midi)
- **🎵 US-083 — Recherche Autocomplétée Prédictive de Chansons & Téléversement d'Illustration pour Playlist** :
    - **Demande PO & Spécification Agile** :
        - Remplacer le `<select>` statique de 1000+ morceaux qui contraignait l'administrateur à ajouter par défaut le premier titre alphabétique (« (assis sur un banc du) Vieux Port »).
        - Fournir un champ de recherche dynamique avec autocomplétion dès le 4ᵉ caractère affichant `Titre - Interprète` et la `Tonalité` pour distinguer les versions d'une même partition.
        - Permettre le téléversement direct d'une illustration personnalisée (JPG, PNG, WebP) pour la playlist, en alternative à la mosaïque automatique.
    - **Architecture & Sécurité (SOLID & Canopée)** :
        - **Endpoint API Sécurisé (`chanson_recherche_ajax.php`)** : passage en requêtes préparées PDO/MySQLi avec bind parameters (`WHERE nom LIKE ? OR interprete LIKE ?`), contrôle strict des droits (`PRIVILEGE_EDITEUR`), renvoi de `id`, `nom`, `interprete`, `tonalite`.
        - **Service Métier (`PlaylistFormService.php`)** :
            - Ajout de `handleIllustrationUpload(array $file, int $playlistId, string $playlistNom): ?string` avec validation stricte du type MIME réel (`finfo`), limitation à 5 Mo, renommage assaini et sécurisé.
        - **Contrôleur (`playlist_get.php`)** : prise en charge de `$_FILES['fimage_file']` pour persister l'illustration personnalisée en création comme en mise à jour.
        - **Correctif Historique BDD (`lienChansonPlaylist.php`)** : correction de l'inversion critique des index `id_chanson` (1) et `id_playlist` (2) dans `ordonneLiensPlaylist()`, `remonteTitrePlaylist()` et `descendTitrePlaylist()`.
        - **Vue & Script Dédié (`playlist_form_view.phtml` & `playlistform.js`)** :
            - Intégration du composant de recherche autocomplétée avec debounce 250ms, badge visuel de tonalité, bouton de réinitialisation, fermeture au clic extérieur et Échap.
            - Préservation de l'onglet actif (`sessionStorage`) lors de l'ajout d'un morceau pour éviter le saut vers l'onglet 1.
            - Affichage de l'interprète et du badge de tonalité dans le tableau des morceaux de la playlist.
            - Éradication totale des attributs `style="..."` (Règle 4 — 100% conforme Design System).
    - **Tests & Qualité** :
        - Suite de tests unitaires dédiée `tests/PlaylistFormAjaxAndUploadTest.php` (6 tests, 17 assertions) validant la recherche SQL préparée, les contrôles de sécurité à l'upload d'image et la détection des doublons.
        - **186 / 186 tests PHPUnit validés (100% Succès)**.
        - **28 / 28 Smoke Tests validés (100% Succès)**.

### 📖 Résumé de la session (09 Novembre 2026 - Après-midi)
- **🔐 US-082 — Connexion Persistante Sécurisée ("Se souvenir de moi" - 14 jours)** :
    - **Demande PO & Spécification Agile** :
        - Permettre aux utilisateurs d'être automatiquement reconnus et connectés pendant 14 jours s'ils ont coché "Rester connecté (14 jours)" lors de leur authentification.
    - **Architecture & Sécurité (Standard OWASP Selector / Validator)** :
        - Évitement strict du stockage direct du mot de passe ou d'un cookie prédictible / rejouable.
        - **Migration BDD (`006_create_auth_token_table.sql`)** : création de la table `auth_token` (`id`, `user_id`, `selector` VARCHAR(32) UNIQUE, `hashed_validator` CHAR(64), `expires_at` DATETIME, `created_at` TIMESTAMP) avec clé étrangère CASCADE vers `utilisateur(id)` et index BDD sur `selector` et `expires_at`.
        - **Service Métier Dédié (`AuthTokenService.php`)** :
            - `creerToken(int $userId)` : génère un `selector` aléatoire (16 octets / 32 hex) et un `validator` (32 octets / 64 hex), stocke `hash('sha256', $validator)` en base, dépose un cookie HTTP `partoches_remember` d'une durée de 14 jours (flags `HttpOnly`, `SameSite=Lax`, `Secure` si HTTPS).
            - `verifierEtConnecter()` : vérifie le cookie à chaque requête (dans `utilssi.php`), retrouve la ligne par `selector`, vérifie l'expiration, compare `hash_equals($token['hashed_validator'], hash('sha256', $validator))`, vérifie l'activation du compte (`actif == 1`), régénère la session (`session_regenerate_id(true)`) et hydrate `$_SESSION` (`id`, `user`, `email`, `image`, `privilege`, `login`).
            - `revoquerToken(?string $selector)` & `supprimerCookie()` : révocation instantanée en base et suppression du cookie lors d'une déconnexion explicite (`login.php?logoff=1`).
            - `nettoyerTokensExpires()` : purge opportuniste des tokens périmés.
    - **Intégration Vue & Design System Canopée** :
        - Modification de la popup de connexion (`menuLogin.html`) : ajout de la case à cocher cochée par défaut "Rester connecté (14 jours)".
        - Styles CSS déclarés dans `styles-communs.css` (`.form-group-remember`, `.checkbox-remember-label`, `.checkbox-remember-input`), respect strict de la Règle 4 (aucun `style="..."` inline).
    - **Tests & Qualité** :
        - Création de la suite unitaire `tests/AuthTokenServiceTest.php` (6 tests, 17 assertions) couvrant création, validation, rejet si validateur altéré, rejet si expiré, révocation à la déconnexion, rejet compte inactif.
        - **180 / 180 tests PHPUnit validés (100% Succès)**.
        - **56 / 56 Smoke Tests validés (100% Succès)**.


### 📖 Résumé de la session (09 Novembre 2026 - Midi)
- **⚙️ Rétro Agile & Refonte Complète de la Page Administration (`params.php` & `params_view.phtml`)** :
    - **Contexte & Analyse du Fouillis Initial** :
        - La page de paramétrage comportait une barre de 9 boutons en vrac au-dessus des onglets, générant de la "dashboard fatigue", de l'anxiété sur les temps d'exécution (vignettes, médias, ZIP) et intégrant des outils obsolètes (comme `Django audit` créé pour l'ère pré-Git).
        - De plus, le paramètre `display_errors` était impossible à configurer depuis l'interface graphique malgré sa présence dans `params.ini`.
    - **Refonte Ergonomique & Architecture des 7 Onglets Canopée** :
        1. **Suppression de la barre de boutons anarchique** : L'en-tête est désormais sobre et épuré.
        2. **Général (`dj-gen`)** : Intégration d'un véritable Toggle Switch iOS/Canopée pour `display_errors` (Mode Debug) avec avertissement sur les risques en production et sauvegarde robuste du booléen dans `params.ini`.
        3. **Base & SQL (`dj-sql-db`)** : Regroupement des identifiants MariaDB et de la console SQL interactive dans un même onglet pour éviter la dispersion.
        4. **Sauvegardes (`dj-backups`)** : Création de deux fiches d'action explicites (Sauvegarde Complète ZIP avec Disaster Recovery vs Export SQL seul `.sql.gz`) avec description claire et confirmation préalable.
        5. **Santé & Audits (`dj-audits`)** : Grille de 5 cartes thématiques ergonomiques regroupant les outils du catalogue (Orphelins & Doublons, Audit des Liens, Inspection Photothèque, Régénération Vignettes WebP, Régénération Catalogue Médias) avec confirmations et retours visuels (spinners).
        6. **Diagnostic (`dj-diag`)** & **Logs (`dj-logs`)** : Préservés et intégrés proprement.
        7. **Footer & Roadbook (`dj-foot`)** : Regroupement de l'accès au Roadbook produit et de l'éditeur HTML du footer.
    - **Conformité & Qualité** :
        - Règle 4 (Design System) : **Zéro attribut `style="..."`** dans `params_view.phtml` (déport intégral dans `params.css`).
        - Retrait du bouton obsolète `audit_fichiers.php`.
        - **174 / 174 tests PHPUnit validés (100% Succès)**.
        - **56 / 56 Smoke Tests validés (100% Succès)**.

### 📖 Résumé de la session (09 Novembre 2026 - Fin de Matinée)
- **🎵 Résolution du Bug du Lecteur Audio Pédagogique Canopée (Boutons Inopérants & Double Lecteur)** :
    - **Identification Root Cause** :
        - Dans `src/public/php/lib/html.php`, les feuilles CSS disposaient d'un paramètre de cache-busting automatique (`?v=$v`), mais le chargement de `utilsJquery.js` ne possédait aucun paramètre de version (`<script src="{$publicUrl}/js/utilsJquery.js"></script>`).
        - Le navigateur client servait une version mise en cache (`HTTP 200 0ms / Disk Cache`) datant d'avant l'implémentation de `initCanopeeAudioPlayers()`.
        - En conséquence, la classe `.cap-enhanced` n'était jamais ajoutée au composant `.canopee-audio-player` : les nouveaux boutons restaient inertes sans écouteurs d'événements, tandis que le lecteur natif `<audio controls class="cap-native-audio">` restait affiché et actif (avec son play, volume et curseur de progression natifs).
    - **Actions & Améliorations Appliquées** :
        1. **Cache Busting Universel (`src/public/php/lib/html.php`)** :
            - Ajout systématique de `?v=$v` sur `utilsJquery.js` et `precise-star-rating.js`, forçant le rafraîchissement immédiat des scripts sans dépendre du cache local du client.
        2. **Progressive Enhancement CSS (`src/public/css/composants-canopee.css`)** :
            - Ajout des règles de repli gracieux : si JS n'a pas encore initialisé le lecteur (`:not(.cap-enhanced)`), les boutons personnalisés (`.cap-timeline-row`, `.cap-controls-row`, `.cap-speed-row`) sont masqués, laissant uniquement le lecteur natif visible. Dès que `initCanopeeAudioPlayers()` s'exécute, `.cap-enhanced` prend le relais en masquant le lecteur natif et en révélant l'interface riche.
        3. **Durcissement & Fiabilisation du Lecteur (`src/public/js/utilsJquery.js`)** :
            - Ajout de `e.preventDefault()` sur tous les contrôles pour prévenir tout effet de bord.
            - Mémorisation et préservation du tempo pédagogique (`currentPlaybackRate`) pour éviter que le navigateur ne réinitialise la vitesse à 1.0x lors d'un play/pause.
            - Écoute conjointe de `loadedmetadata` et `durationchange`, avec sécurisation `isFinite(audio.duration)` contre les valeurs `NaN` ou `Infinity`.
            - Rafraîchissement synchrone immédiat du curseur et du temps lors des clics sur la timeline et les boutons ±5s.
            - Exposition de `window.initCanopeeAudioPlayers` pour invocation manuelle si besoin.
        4. **Compatibilité Cross-Browser du Flux Audio (`chanson_voir_view.phtml`)** :
            - Ajout de l'attribut `src="<?= $url ?>"` directement sur la balise `<audio>` en plus de `<source>`, assurant un chargement immédiat sur Safari iOS et anciens moteurs.
    - **Tests & Validation Qualité** :
        - **174 / 174 tests PHPUnit validés (100% Succès)**.
        - **56 / 56 Smoke Tests validés (100% Succès)**.
        - Zéro style inline introduit (Règle 4).

### 📖 Résumé de la session (09 Novembre 2026 - Matin)
- **🧹 Éradication Globale des Chemins Relatifs Défaillants (`../../../`) & Fix Warning `logRecherche.txt`** :
    - **Identification Root Cause Warning `fopen`** :
        - Dans `src/public/php/chanson/chanson_liste.php`, la fonction `logueRecherche()` tentait d'ouvrir `fopen("../../../data/logs/logRecherche.txt", "a")`.
        - Sur l'hébergement de production Hostinger (LiteSpeed), le chemin relatif à 3 niveaux remontait hors de `public_html/` dans `/home/u715493341/`, où le sous-dossier `data/logs/` n'existe pas, provoquant `Warning: fopen(../../../data/logs/logRecherche.txt): Failed to open stream: No such file or directory`.
    - **Chasse Globale aux Chemins Relatifs & Solutions Appliquées** :
        1. **Centralisation dans `FichierIni.php`** :
            - Ajout de la méthode statique universelle `FichierIni::getParamsIniPath(): string` résolvant automatiquement et en sécurité le chemin de `params.ini` (Dev local sous Docker et Prod Hostinger via `CONF_DIR` ou détection multi-chemins défensive).
            - Ajout de `FichierIni::getLogsDir(): string` garantissant la résolution du dossier de logs avec auto-création du répertoire (`mkdir 0775`) s'il n'existe pas encore.
        2. **Remplacement des Chemins Hardcodés `../../../` et `../../`** :
            - `chanson_liste.php` : Utilisation de `FichierIni::getLogsDir() . '/logRecherche.txt'`.
            - `chanson_chercher.php`, `params.php`, `gemini_api.php`, `mammouth_api.php`, `songbpm_proxy.php`, `pdf.php` (ligne 377) : Migration vers `FichierIni::getParamsIniPath()`.
            - `pdf.php` (lignes 171-172) : Utilisation des constantes de chemins absolus `DATA_DIR` / `PUBLIC_DATA_DIR` pour `$this->logFile` (`songbook_gen.log`) et `$this->tempDir`.
            - `songbook_get.php` & `songbook_upload.php` : Éradication des chemins relatifs `../../data/songbooks/` au profit de `PUBLIC_DATA_DIR . '/songbooks/'` pour les uploads et suppressions physiques.
            - `todo_admin.php` & `audit_fichiers.php` : Remplacement des `dirname(__DIR__, 3)` erronés par les constantes `DATA_DIR` / `ROOT_DIR`.
    - **Tests & Validation Qualité** :
        - `tests/FichierIniTest.php` complété avec `testGetParamsIniPathEtLogsDir()` (5/5 tests OK).
        - **174 / 174 tests PHPUnit validés (100% Succès)**.
        - **56 / 56 Smoke Tests validés (100% Succès)**.
        - Validation directe en environnement web local d'un appel `POST` avec critère de recherche sur `chanson_liste.php` : écriture réussie dans `data/logs/logRecherche.txt` avec code HTTP 200 et zéro avertissement.

- **🎥 Optimisation Embed Vidéo YouTube No-Cookie & Eradication des Styles Inline (`lienurl_voir.php`)** :
    - **Contexte & Analyse Root Cause des Erreurs Console** :
        - Sur la fiche chanson #763 (`chanson_voir.php?id=763`), un déluge d'erreurs JS inondait la console client Firefox (`[YOUTUBEJS][Parser]: Error: Type mismatch, got MenuCustomIconItem expected MenuNavigationItem`).
        - L'analyse a démontré que Partoches fonctionnait parfaitement (HTTP 200 OK), mais qu'une extension navigateur Firefox tierce (basée sur `YouTube.js`) plantait sur les menus internes de YouTube au chargement de l'iframe embed standard `youtube.com/embed/`. De plus, Firefox bloquait et partitionnait les cookies tiers publicitaires de Google.
    - **Optimisations & Durcissement Appliqués** :
        1. **Domaine YouTube No-Cookie (`prepareYoutubeEmbedUrl`)** :
            - Extraction regex robuste de l'ID vidéo (11 caractères) supportant les formats `watch?v=`, `youtu.be/`, `shorts/`, `embed/`, avec ou sans paramètres d'URL.
            - Redirection systématique vers `https://www.youtube-nocookie.com/embed/{id}` pour éliminer les cookies tiers publicitaires et respecter la vie privée.
        2. **Sécurisation & Lazy Loading de l'Iframe (`lienurl_voir.php`)** :
            - Ajout de `loading="lazy"` pour différer le chargement des scripts lourds de YouTube au défilement.
            - Ajout de `referrerpolicy="strict-origin-when-cross-origin"`.
            - Définition des permissions standards `allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"`.
        3. **Conformité Constitution Design System (Règle 4 — Zéro Style Inline)** :
            - Éradication de tous les attributs `style="..."` dans `lienurl_voir.php`.
            - Déport des règles visuelles dans `composants-canopee.css` (`.lien-associe-carte`, `.lien-associe-well`, `.lien-associe-titre`, `.lien-associe-desc`).
    - **Tests & Validation Qualité** :
        - `tests/LienUrlTest.php` complété avec 2 nouveaux tests unitaires (`testPrepareYoutubeEmbedUrlFormatsDivers` et `testAfficheLienVideoConformiteHtmlEtCss`) : 5/5 tests OK (22 assertions).
        - **173 / 173 tests PHPUnit validés (100% Succès)**.
        - **56 / 56 Smoke Tests validés (100% Succès)**.

### 📖 Résumé de la session (07 Novembre 2026 - Midi)
- **🛡️ Résolution de l'Erreur 403 Forbidden sur l'Upload de Fichiers (Bouclier WAF / ModSecurity & Assainissement des Noms)** :
    - **Problématique & Analyse Root Cause** :
        - Lors de l'envoi d'un fichier audio (MP3 de ~6 Mo) sur la fiche d'une chanson contenant une apostrophe (ex: #783 - *Ain't Got No, I Got Life*), le serveur renvoyait brutalement `403 Forbidden - Access to this resource on the server is denied!`.
        - Le test cURL comparatif a prouvé que la taille du fichier n'était pas en cause, mais que le WAF ModSecurity de LiteSpeed (Hostinger) intercepte et bloque les requêtes multipart contenant des apostrophes (`'`) ou des guillemets dans l'attribut `filename` de `Content-Disposition`, les assimilant à de l'injection SQL avant même d'atteindre PHP.
    - **Solutions Déployées (Bouclier Frontend & Durcissement Backend)** :
        1. **Frontend (`src/public/js/utilsJquery.js`)** :
            - Ajout de la fonction `assainitNomFichierUpload()` et `securiseInputFile()`.
            - Écouteurs globaux sur les événements `change` et `submit` des `<input type="file">`.
            - Décomposition NFD pour éliminer les accents, conversion de `#` en `diese`, remplacement de tous les caractères non alphanumériques (`[^a-zA-Z0-9]+`) par un tiret `-`, réduction des tirets multiples en un seul `-`, et trimming des tirets aux extrémités.
            - Utilisation de l'API moderne `DataTransfer` pour remplacer le nom de fichier dans `input.files` de manière transparente avant la transmission HTTP (avec notification Toastr).
        2. **Backend (`src/public/php/lib/html.php` & `src/public/php/songbook/songbook_upload.php`)** :
            - Refactorisation de `simplifieNomFichier()` dans `html.php` selon la même règle stricte (sans apostrophe, sans caractères spéciaux, tirets uniques consolidés).
            - Utilisation unifiée de `simplifieNomFichier()` dans `songbook_upload.php` en remplacement de l'ancien `renommeFichierChanson()`.
    - **Tests & Validation Qualité** :
        - `tests/HtmlTest.php` mis à jour et enrichi avec des assertions sur les apostrophes (`L'opportuniste` -> `L-opportuniste`), dièses (`Morceau #` -> `Morceau-diese`), accents et tirets multiples (`4/4 tests OK, 9 assertions`).
        - **171 / 171 tests PHPUnit validés (100% Succès)**.
        - **28 / 28 Smoke Tests validés (100% Succès)**.
        - Zéro style inline introduit.
- **🎵 Lecteur Audio Pédagogique Canopée & Contrôle de Vitesse (`playbackRate`)** :
    - **Besoin PO & Pédagogie** : Remplacement de l'ancien lecteur `<audio controls>` brut par un lecteur interactif moderne Canopée avec contrôle de vitesse de lecture (`0.5x`, `0.75x`, `0.9x`, `1.0x`, `1.15x`, `1.25x`), répétition en boucle (`loop 🔁`), boutons de saut rapide (±5s) et timeline interactive pour la pratique instrumentale.
    - **Design System Canopée (`composants-canopee.css`)** :
        - Composant `.canopee-audio-player` avec palette de couleurs chaleureuses (dégradé boisé, bordure marron clair, accent doré/terroir).
        - Boutons de lecture circulaires et pastilles de vitesse (`.cap-speed-pills`, `.cap-speed-btn.active`).
        - Timeline cliquable (`.cap-progress-container`, `.cap-progress-bar`) avec affichage du temps formaté (`0:00 / 3:45`).
        - Zéro attribut `style="..."` introduit (100% conforme Constitution).
    - **Contrôleur JavaScript (`utilsJquery.js`)** :
        - Fonction `initCanopeeAudioPlayers()` initialisée automatiquement au chargement du DOM.
        - Gestion synchronisée : la mise en lecture d'une piste met automatiquement en pause les autres lecteurs de la page.
        - Saut ±5s via `audio.currentTime`, bascule mode boucle via `audio.loop`.
        - Changement instantané du tempo via `audio.playbackRate` sans altération de tonalité.
    - **Validation Qualité** :
        - **171 / 171 tests PHPUnit validés (100% Succès)**.
        - **28 / 28 Smoke Tests validés (100% Succès)**.

### 📖 Résumé de la session (02 Octobre 2026 - Soir)
- **🎸 Autorisation Spéciale et Intégration Proxy pour `ateliers.canopee-musique.fr`** :
    - **Problématique & Besoin PO** : Suite à la restriction des ressources audio aux utilisateurs connectés (Ticket #10), l'application externe d'ateliers (`https://ateliers.canopee-musique.fr`) interrogeant Partoches via son proxy serveur voyait ses élèves bloqués (alerte "Connexion requise", balises `<audio>` absentes du HTML, redirection de `getdoc.php` vers `login.php`).
    - **Identification & Analyse** :
        - Inspection de la classe appelante [`PartochesProxy.php`](file:///F:/Arnaud/projets-dev/ateliers-canopee/classes/PartochesProxy.php) dans le dépôt `ateliers-canopee`.
        - Les requêtes cURL serveur s'effectuaient sans cookie de session, identifiées comme de simples visiteurs anonymes (`privilege == 0`).
        - La réécriture des liens dans `PartochesProxy.php` concaténait `$baseUrl . $src`, générant des chemins tronqués non résolus avec `../../`.
    - **Solutions Appliquées & Architecture SOLID** :
        1. **`MediaService.php` (`estAudioAccessible`)** :
            - Ajout de la méthode `estRequeteAteliersAutorisee()`.
            - Reconnaissance multi-canaux sécurisée :
                - En-tête HTTP `X-Canopee-Token` ou `X-Canopee-Proxy: ateliers`.
                - Paramètre URL `?proxy_token=...`.
                - En-tête `Referer` ou `Origin` pointant vers `https://ateliers.canopee-musique.fr`.
            - Mémorisation transparente de l'accès audio dans la session (`$_SESSION['acces_audio_ateliers'] = true`).
            - Configuration du secret via `params.ini` (`ateliersProxySecret`) et variable d'environnement avec fallback sécurisé.
        2. **`getdoc.php` (CORS & Streaming)** :
            - Autorisation transparente des audios pour les requêtes autorisées.
            - Injection automatique des en-têtes CORS `Access-Control-Allow-Origin: https://ateliers.canopee-musique.fr` et `Access-Control-Allow-Credentials: true`.
        3. **Mise à niveau de `PartochesProxy.php` (`ateliers-canopee`)** :
            - Définition de `PROXY_TOKEN` et injection systématique des en-têtes `X-Canopee-Proxy: ateliers` et `X-Canopee-Token: ...` dans les requêtes de `getContent()` et `getPochetteUrl()`.
            - Résolution propre des chemins relatifs d'images, liens et audios via `self::absUrl($url, $src)` (éradication des `../../` dans les URL absolues générées).
    - **Tests & Validation Qualité** :
        - Enrichissement de `tests/MediaAudioAccessTest.php` avec 4 nouveaux tests unitaires (proxy header, token header, referer ateliers, GET token).
        - **8 / 8 tests validés (100% Succès)** sur `MediaAudioAccessTest`.
        - **171 / 171 tests PHPUnit validés (100% Succès)**.
        - **28 / 28 Smoke Tests validés (100% Succès)**.
        - Zéro `style="..."` introduit, code 100% SOLID.

### 📖 Résumé de la session (26 Septembre 2026 - Après-midi)
- **🧪 Réalisation des Suites de Tests Automatisés (US Kanban PO)** :
    - **Suite 1 : Tests autos de base fonctionnels (PHPUnit — `tests/BaseFunctionalTest.php`)** :
        - 8 tests exhaustifs validés à 100% via client cURL avec persistance de cookies de session :
            1. Affichage de la page d'accueil (HTTP 200).
            2. Présence du bouton entrer (`a.boutonEntree` / `#bouton_entree`).
            3. Présence de médias récents (classe `.col-md-2`, cartes `.card`, `.pochette-container`).
            4. Connexion au site (`POST /php/navigation/login.php` avec `admin`).
            5. Déconnexion du site (`GET /php/navigation/login.php?deconnexion=1`).
            6. Page liste chansons : affichage du catalogue et filtres.
            7. Page songbook : affichage des recueils et vignettes.
            8. Page strums : affichage du tableau des rythmiques et motifs.
        - Résultat : **8 / 8 tests OK (19 assertions)**.
    - **Suite 2 : Tests E2E Rôle Éditeur (Cypress — `cypress/e2e/17_workflow_editeur.cy.js`)** :
        - 10 scénarios complets de bout en bout testant l'intégralité du cycle de vie éditeur :
            1. Connexion et création d'une nouvelle chanson.
            2. Modification des informations de la chanson (artiste, tempo, tonalité).
            3. Upload d'un fichier joint à la chanson (PDF généré à la volée).
            4. Suppression logique du document de la chanson (déplacement vers la corbeille).
            5. Suppression définitive du fichier physique depuis la corbeille.
            6. Création d'un nouveau songbook (vérification de redirection).
            7. Modification des métadonnées du songbook.
            8. Upload d'un fichier propre au songbook.
            9. Ajout d'une partition du catalogue au sommaire du songbook.
            10. Nettoyage automatique : suppression de la chanson et du songbook de test.
        - Résultat : **10 / 10 tests passing (43s)**.
- **🐛 Corrections & Durcissement Détectés lors des Tests** :
    - **Création de Songbook (`songbook_get.php`)** : Affectation `$id = creeSongbook(...)` qui manquait, provoquant des redirections erronées vers `songbook_form.php?id=0`.
    - **Contexte Formulaire Chanson (`chanson_form.php`)** : Déclaration explicite des variables globales `$_DOSSIER_CHANSONS`, `$iconePoubelle`, `$cheminImages` dans le contrôleur pour alimenter le contexte du renderer.
    - **Résolution des Chemins Disque (`ChansonRepository::getPhysicalFiles`)** : Vérification préalable si `$baseDir` est déjà un chemin absolu valide pour éviter les chemins dupliqués `/var/www/html/src/public/data/var/www/html/...`.
    - **Gestion de la Corbeille (`ChansonFormRenderer::renderTrash`)** : Prise en charge de la structure associative `['name' => ...]` retournée par `fichiersChanson` au lieu de l'ancien tableau plat à pas de 3.
    - **Résilience Perte de Connexion BDD (`MediaRepository::checkDbConnection`)** : Détection de socket déconnecté via `ping()` et reconnexion automatique transparente en cas de redémarrage serveur MariaDB (*"MySQL server has gone away"*).

### 📖 Résumé de la session (26 Septembre 2026 - Matin)
- **🐛 Résolution du Bug de Nommage des Fichiers Uploadés (`-v.ext` au lieu de `-v1.ext`)** :
    - **Demande PO & Directive d'Excellence** : Rejet catégorique des indices numériques (`$doc[4]`, `$doc[1]`) et de toute solution de compromis "double compatibilité". Passage intégral à une version propre, lisible et maintenable utilisant les noms explicites d'attributs (`$doc['nom']`, `$doc['version']`, `$doc['id']`, `$doc['nomTable']`, `$doc['idTable']`).
    - **Identification Root Cause** : Suite au passage récent de `Document::chercheDocument()` et `chercheDocumentNomTableId()` en `fetch_assoc()` pour sécuriser l'ordre des colonnes BDD, les scripts appelants (`chanson_upload.php`, `songbook_upload.php`, `Document.php`, `getdoc.php`) continuaient de lire l'indice numérique `$doc[4]`. Celui-ci valait `null`, provoquant la génération de noms de fichiers physiques tronqués sans numéro de version (`-v.mp3`, `-v.pdf`).
    - **Refactorisation & Éradication des Indices Numériques** :
        - `Document.php` : Utilisation stricte de `fetch_assoc()`, renommage et incrémentation de version basés sur `$resultat['version']`, `$resultat['nom']`, etc.
        - `Document::composeNomVersion($nom, $version = 1)` : Ajout d'un garde-fou strict avec repli par défaut sur `1` si `$version` est vide ou null (impossible désormais de produire `-v.ext`).
        - `chanson_upload.php` & `songbook_upload.php` : Migration vers `$doc['nom']` et `Document::composeNomVersion($name_file, $doc['version'])`.
        - `getdoc.php` : Migration vers `$doc['nom']`, `$doc['version']`, `$doc['nomTable']`, `$doc['idTable']`.
        - `ChansonFormRenderer.php`, `ChansonService.php`, `views/chanson_voir_view.phtml`, `documentChercheAjax.php`, `Songbook.php`, `playlist.php` : Remplacement complet des lectures par indices (`$f[1]`, `$f[4]`) par les noms d'attributs explicites.
    - **Nettoyage & Refus de Code Verrue** :
        - Le PO ayant corrigé les deux noms de fichiers directement en FTP sur Hostinger, tout code d'auto-guérison ponctuel a été immédiatement retiré de `Document.php` et `getdoc.php` pour préserver un code source 100% pur, sans béquille ni dette technique.
    - **Modernisation de la Popin de Connexion (`menuLogin.html` & `styles-communs.css`)** :
        - **Mise en page des liens** : Séparation propre de *"Créer un compte gratuitement"* et *"oubli de mot de passe"* sur deux lignes distinctes (flexbox en colonne avec espacement équilibré), éliminant tout retour à la ligne accidentel.
        - **Design Canopée & Esthétique** :
            - Carte moderne avec bandeau supérieur d'accent boisé (`border-top: 4px solid var(--c-accent)`), ombre portée douce et coins arrondis (10px).
            - Ajout d'un en-tête sobre avec icône cadenas et croix de fermeture `&times;` (en plus du lien de fermeture inférieur).
            - Nettoyage des vieux champs de saisie (éradication des ombres roses/grises `box-shadow inset` et de la bordure rose héritée d'`index.css`) au profit d'inputs sobres et lumineux avec focus ring doré/marron.
            - Remplacement du bouton bleu brut *"Ok"* par un bouton chaleureux Canopée en dégradé de marron chaud avec le libellé explicite **"Se connecter"**.
            - Mise en valeur du lien *"Créer un compte gratuitement"* sous forme de pastille interactive discrète.
        - **Nettoyage architectural** :
            - Centralisation complète de `.contenu_popup` dans `styles-communs.css` (chargé sur 100% des pages du site).
            - Suppression des règles redondantes et obsolètes de `index.css`.
            - Zero style inline (`style="..."`).
    - **Notifications Flash de Connexion/Déconnexion en Toasts Éphémères (`menu.php`)** :
        - Éradication de l'ancien conteneur de message statique `<p class='ok'>Vous vous êtes bien connecté.e</p>` qui restait bloqué en haut de page.
        - Utilisation du composant standard du projet **`toastr`** :
            - Connexion : `toastr.success('Vous êtes bien connecté.e !');`
            - Déconnexion : `toastr.info('Vous êtes bien déconnecté.e.');`
            - Échec : `toastr.error('Erreur de login ou mot de passe !');`
        - Injection automatique dans le DOM et auto-fermeture après quelques secondes.
    - **Validation & Couverture de Tests** :
        - `DocumentTest.php` : Migration des mocks vers `fetch_assoc`, tests validant le fallback `composeNomVersion(..., null)` (4/4 tests OK, 9 assertions).
        - Smoke Tests : **28 / 28 pages vérifiées avec succès (100%)**.

### 📖 Résumé de la session (26 Septembre 2026 - Nuit)
- **🔥 Résolution de l'incident critique de production & alignement architectural** :
    - **Identification Root Cause du 404 généralisé** : Une règle de réécriture Apache (`RewriteCond %{REQUEST_URI} !^/public/` / `RewriteRule ^(.*)$ public/$1`) avait été injectée dans `src/public/.htaccess`. Sur Hostinger (LiteSpeed) comme sous Docker local, le DocumentRoot sert déjà directement le contenu de `public/` (ou `public_html/`). La réécriture forçait donc la recherche d'un sous-dossier inexistant `/public/public/...`, provoquant un 404 sur l'intégralité du site.
    - **Suppression du bloc de redirection fantôme** : Éradication de la règle dans `src/public/.htaccess` et désactivation de `Options +FollowSymlinks` (incompatible LiteSpeed / mutualisé Hostinger).
    - **Sécurisation absolue de `FichierIni.php`** : Ajout du guard `if (class_exists('FichierIni', false)) return;` à la racine de la classe. Aucune double inclusion ne peut plus provoquer d'erreur fatale PHP.
    - **Normalisation de l'Autoloader** : Chargement automatique dès la première ligne de `utilssi.php` et `configMysql.php`. Rétablissement des inclusions propres des bibliothèques (`__DIR__ . '/FichierIni.php'`).
    - **Optimisation de `BackupServiceTest`** : Isolation d'un dossier temporaire léger pour les tests unitaires au lieu de compresser en direct les 500 Mo de partitions réelles (temps d'exécution ramené de 30s à 0,25s).
    - **Alignement parfait Prod vs Local** : Déplacement propre des fichiers de `public_html/public/` vers `public_html/` sur Hostinger. Les environnements local et prod sont désormais de parfaits jumeaux sans divergence de chemin.
    - **Validation & Smoke Tests** : **28 / 28 pages HTTP (100% Succès)** sans aucune erreur, validation des URL réécrites propres (`/chanson/{id}`).

### 📖 Résumé de la session (25 Septembre 2026)
- **Réalisation de la US-002 — Audit Fichiers Orphelins & Suite d'Intégrité Globale** :
    - **Architecture & API AJAX** : Transformation de `audit_orphelins.php` en contrôleur mixte HTML / API JSON (`?action=scan_orphans`, `?action=scan_duplicates`, `?action=scan_integrity`, etc.).
    - **UX Asynchrone & Lazy Loading** : Chargement instantané de la vue Canopée `views/audit_orphelins_view.phtml` et scans à la demande par onglet.
    - **Tri Multi-Colonnes Interactif** : En-têtes de colonnes triables au clic (Nom, Chemin, Taille, Date) avec flèches d'orientation (Croissant ▲ / Décroissant ▼).
    - **Dossiers Orphelins sur Disque** : Implémentation de `findOrphanDirectories()` et `deleteOrphanDirectory()` pour repérer et supprimer les dossiers `data/chansons/{id}/`, `data/songbooks/{id}/`, etc. dont l'entité SQL a été supprimée.
    - **Fichiers Manquants & Relations Caduques** : Détection des références SQL brisées 404 (`findMissingFilesFromDb()`) et nettoyage automatisé des tables de liaison orphelines (`cleanOrphanDbRelations()`).
    - **Extension de l'Intégrité Relationnelle SQL Inter-Tables** : Enrichissement de `findOrphanDbRelations()` et `cleanOrphanDbRelations()` dans `DataAuditService.php` pour détecter et réparer les liaisons caduques des tables `document` (documents rattachés à des chansons/songbooks supprimés), `lienurl` (liens web orphelins), `noteUtilisateur` et des tables de liaison (`liendocsongbook`, `lienstrumchanson`, `lienchansonplaylist`).
    - **Boutons de Référence & Cache MD5** : Boutons d'accès rapide `"Voir Chanson #X"` et mise en cache persistant JSON dans `data/temp/md5_cache.json` pour des scans quasi-instantanés.
- **Réalisation de la US-003 — Module de Sauvegarde Globale & Extension ZipArchive** :
    - **Extension PHP `zip`** : Compilation et activation de `libzip-dev` et `ZipArchive` dans le conteneur `site-partoches` et mise à jour permanente dans `Dockerfile`.
    - **Exportation autonome** : Génération d'une archive ZIP contenant le dump SQL complet de la base MariaDB (`db_dump.sql`), le dossier `data/` complet, la configuration `conf/params.ini` et `manifest.json`.
- **Qualité, Tests & Couverture Automatisée** :
    - **Tests Unitaires PHPUnit** : 100% des tests validés (`DataAuditServiceTest` 6/6 OK).
    - **Smoke Tests HTTP** : **28 / 29 tests validés**.

### 📖 Résumé de la session (24 Septembre 2026)
- **🛑 GEL DES DEPLOIEMENTS & RESTAURATION PROD (Directive PO)** :
    - Arrêt total de tout commit / push Git et déploiement FTP.
    - Le PO effectue la restauration de la production via les sauvegardes d'origine.
    - Reprise des livraisons planifiée pour ce week-end.
- **Clarification PO & Isolation Stricte du dossier `/data/` par Environnement** :
    - **Directive PO** : Le dossier `data/` est strictement propre à chaque environnement (Prod vs Dev). Les fichiers et médias de prod (partitions, pochettes uploadées par les éditeurs) vivent sur le serveur de prod et ne doivent JAMAIS être écrasés ni synchronisés par Git / FTP CI-CD.
    - **Restauration CI/CD** : Ré-établissement immédiat de `data/**` dans la liste `exclude` de [.github/workflows/ci-cd.yml](file:///f:/Arnaud/projets-dev/partoches/.github/workflows/ci-cd.yml) pour garantir qu'aucun déploiement FTP ne touche, modifie ou supprime l'arborescence `/public_html/data/` sur Hostinger.
    - **Recherche résiliente des pochettes** : Conservation de l'amélioration dans [src/public/php/lib/Image.php](file:///f:/Arnaud/projets-dev/partoches/src/public/php/lib/Image.php) qui effectue une recherche intelligente `glob()` dans `data/chansons/$id/` sur prod sans toucher au système de fichiers.
- **Restauration des Assets Visuels en Prod (`src/public/images/`) & Fin des 404** :
    - **Identification Root Cause** : L'inspection directe des URL d'images en prod (`/images/icones/vinyle.png`, `/images/navigation/logo_site.png`, `/images/icones/icone_musique.png`) renvoyait un code HTTP **404 Not Found**. La règle globale `images/` dans `.gitignore` ignorait l'arborescence `src/public/images/`, l'empêchant d'être versionnée sur GitHub et transférée par FTP vers Hostinger.
    - **Solution Structurelle** : Ajustement dans `.gitignore` avec la bascule vers `/images/` (racine) et l'inclusion explicite `!src/public/images/`. Ajout et publication de l'intégralité du dossier `src/public/images/` dans le dépôt Git.
    - **Validation** : Rétablissement de l'affichage de l'image vinyle de fallback et des icônes sur le serveur de prod.
- **Hotfix Production : Eradication de l'Erreur 500 `Class "setasign\Fpdi\TcpdfFpdi" not found`** :
    - **Identification Root Cause** : L'analyse des logs d'exécution sur le serveur de prod a révélé que la classe `setasign\Fpdi\TcpdfFpdi` provoquait une `Fatal Error` lors du chargement de `pdf.php` et `Songbook.php`. Deux causes conjointes :
        1. `.gitignore` contenait la règle globale `vendor/`, empêchant Git d'inclure le sous-dossier `src/public/vendor/` et donc d'expédier TCPDF et FPDI vers Hostinger via le déploiement FTP.
        2. `src/public/vendor/php/fpdi/autoload.php` avait un chemin codé en dur `/var/www/html/vendor/autoload.php` inexistant en prod.
    - **Solution Structurelle & Correctifs** :
        1. **`.gitignore`** : Ajustement de `vendor/` en `/vendor/` (racine) avec inclusion explicite `!src/public/vendor/`.
        2. **Intégration Vendor** : Copie et versionnage des paquets TCPDF / FPDI / Composer dans `src/public/vendor/`.
        3. **Portabilité Autoload** : Modification de `src/public/vendor/php/fpdi/autoload.php` et `src/public/php/lib/pdf.php` avec des détections dynamiques multi-chemins et vérification `if (!class_exists('setasign\Fpdi\TcpdfFpdi'))`.
    - **Validation** : 150 / 150 tests PHPUnit (100% Succès), déploiement FTP automatisé.
- **Résolution Défensive de l'Affichage des Pochettes (Fallback & Multi-sources)** :
    - **Identification Root Cause** : `ChansonRenderer::renderCard()` et `chanson_voir_view.phtml` s'appuyaient uniquement sur `Document::imageTableId()`. Lorsque les images n'étaient pas répertoriées dans la table `document` (mais stockées dans la colonne `chanson.cover` ou présentes physiquement dans `data/chansons/`), le système retombait immédiatement sur la vignette vinyle par défaut (`vinyle.png`).
    - **Solutions Appliquées** :
        1. **`Document::imageTableId()`** : Migration de `fetch_row()` vers `fetch_assoc()` avec extraction sécurisée par noms de colonnes (`nom`, `version`).
        2. **`affichePochette()`** : Prise en charge universelle des URL HTTP/HTTPS externes (Discogs, images en ligne), fallback automatique vers `$chanson->getCover()` si `Document::imageTableId()` renvoie vide, et vérification physique de l'image source sur disque avant affichage du vinyle par défaut.
        3. **Renderers UI** : Alignement de `ChansonRenderer.php` et `chanson_voir_view.phtml` sur ce pipeline d'images résilient.
    - **Validation** : 150 / 150 tests PHPUnit (100% Succès).
- **Audit Comparatif Prod vs Local & Éradication des Décalages de Colonnes BDD (`fetch_assoc`)** :
    - **Audit & Nettoyage du Dossier Fantôme Hostinger** :
        1. Analyse du CSV d'audit prod (`audit-partoches-2026-09-24(1).csv`).
        2. Suppression du sous-dossier fantôme `/public_html/public/` sur Hostinger, ramenant le nombre de fichiers de prod de 477 à 274 (assainissement à 83% d'identité exacte).
    - **Résolution du Bug de Décalage des Colonnes SQL (Pochettes & Tonalité originale)** :
        1. **Root Cause** : `Chanson::loadInstance()`, `Songbook::chercheSongbook()`, `Document::chercheDocument()` et `documents_voir.php` lisaient les lignes MySQL avec `fetch_row()` (indices numériques `$row[11]`, `$row[12]`). Comme l'ordre des colonnes MariaDB différait entre Dev et Prod, `tonalite_originale` recevait l'URL de l'image et `cover` recevait `NULL`.
        2. **Correctif Défensif** : Bascule vers `fetch_assoc()` et l'extraction par noms de colonnes (`$row['cover']`, `$row['tonalite_originale']`, `$row['nom']`, etc.) dans `Chanson.php`, `Songbook.php`, `Document.php`, `MediaService.php`, `documents_voir.php`.
        3. **Enrichissement UX** : Intégration du badge `Orig. <Tonalité>` sur les cartes de chansons dans `ChansonRenderer.php`.
        4. **Migration SQL 005** : Création du script [src/public/data/database/migrations/005_delete_test_chansons_above_764.sql](file:///f:/Arnaud/projets-dev/partoches/src/public/data/database/migrations/005_delete_test_chansons_above_764.sql) pour nettoyer les entrées de test.
    - **Validation** : 150 / 150 tests PHPUnit (100% Succès), 27/28 Smoke Tests HTTP validés.
- **Résolution du crash Production sur `chanson_form.php` (Fatal error `pdf.php` Line 8)** :
    - **Identification Root Cause** : Dans `src/public/php/lib/pdf.php`, l'instruction `require_once __DIR__ . '/../../../autoload.php'` remontait 3 niveaux au-dessus du dossier `public_html/` d'Hostinger, pointant vers un fichier inexistant en prod.
    - **Solution** : Remplacement par l'analyse multi-chemins dynamique `file_exists(dirname(__DIR__, 3) . '/autoload.php') ? ... : ...`. Idem dans `chanson_form_classic.php`.
- **Stabilisation complète de l'environnement Docker Desktop (Windows / WSL2)** :
    - **Optimisation WSL2** : Création du fichier `C:\Users\medin\.wslconfig` (RAM fixée à 4 Go, swap à 2 Go) empêchant la saturation mémoire du sous-système Windows (`vmmem`).
    - **Nettoyage Compose** : Suppression des `stop_signal: SIGTERM` et `tty: true` réagissant mal aux signaux Windows CLI, suppression du montage erroné de `xdebug.ini` et création du réseau bridge `partoches-net`.
- **Correction d'affichage des pochettes & Spécification Cypress E2E (Spec 14)** :
    - **Affichage des images de pochettes** : Mise à jour de `fallbackPochette()` dans `src/public/php/lib/html.php` garantissant qu'une balise `<img src=".../vinyle.png">` valide est toujours retournée pour les chansons sans pochette spécifique.
    - **Nouvelle Spécification Cypress E2E** : Création de [cypress/e2e/14_affichage_images_et_formulaire_chanson.cy.js](file:///f:/Arnaud/projets-dev/partoches/cypress/e2e/14_affichage_images_et_formulaire_chanson.cy.js) (Test 1 : images médias visiteur, Test 2 : pochettes chansons visiteur, Test 3 : formulaire chanson complet admin).
- **Réalisation du Ticket #10 — Restriction d'accès aux ressources audio (MP3) pour les utilisateurs non connectés** :
    - **Sécurisation & UX** :
        1. **`getdoc.php`** : Interception de tous les accès directs aux fichiers audio (mp3, m4a, aac, ogg, wav) pour les utilisateurs non connectés (`!MediaService::estAudioAccessible()`), avec redirection HTTP 302 automatique vers `login.php`.
        2. **`lienurl_liste.php`** : Détection des liens audio et affichage du badge `(🔒 Connexion requise)` avec redirection vers la page de connexion pour les invités.
        3. **`MediaRenderer.php` & `listeMedias.php`** : Affichage des cartes avec badge `(🔒 Connexion requise)` et extension du filtre `buildWhereClause()` dans `MediaRepository.php` pour inclure tous les formats audio (`mp3`, `m4a`, `aac`, `ogg`, `wav`).
    - **Tests & Automatisation** :
        - Création de la spécification Cypress E2E [cypress/e2e/13_restriction_audio_mp3.cy.js](file:///f:/Arnaud/projets-dev/partoches/cypress/e2e/13_restriction_audio_mp3.cy.js).
        - Enrichissement de `tests/MediaTest.php` (`testEstExtensionAudio`, `testEstAudioAccessible`, `testRendererRestrictedAudio`).
        - **150 / 150 tests PHPUnit validés (100% Succès)**.
        - **25 / 25 Smoke Tests HTTP validés avec assertions audio (100% Succès)**.
- **Résolution de l'erreur 500 / Fatal Error en Production (`Cannot redeclare convertitDateJJMMAAAAversMySql`)** :
    - **Identification de la Root Cause** : Sur Hostinger, un ancien sous-dossier abandonné `public_html/public/` existait sur le serveur web. Dans `src/public/autoload.php`, le test `is_dir(ROOT_DIR . '/public')` s'évaluait à `true` en prod et forçait `PUBLIC_DIR` à pointer vers l'ancien dossier `public_html/public/php/lib` au lieu de `public_html/php/lib`. `require_once` chargeait donc deux versions distinctes de `configMysql.php`, redéfinissant la fonction `convertitDateJJMMAAAAversMySql()`.
    - **Solution Technique** :
        1. **Attribution stricte dans [src/public/autoload.php](file:///f:/Arnaud/projets-dev/partoches/src/public/autoload.php)** : `PUBLIC_DIR` est désormais obligatoirement fixé à `__DIR__`, empêchant tout basculement vers un sous-dossier fantôme en production.
        2. **Protection défensive dans [src/public/php/lib/configMysql.php](file:///f:/Arnaud/projets-dev/partoches/src/public/php/lib/configMysql.php)** : Encadrement des fonctions d'aide avec `if (!function_exists('...'))`.
        3. Nettoyage des `use` redondants dans `chanson_form.php` supprimant les warnings PHP 8.2 en espace de nom global.
    - **Validation & Poussée** :
        - 141/141 tests PHPUnit validés (100% Succès).
- **Résolution de l'erreur HTTP 403 & Couverture E2E des 8 Pages Principales du Menu** :
    - **Identification Root Cause HTTP 403 (`/html/diagrammes/`)** : Le sous-dossier `src/public/html/diagrammes/` ne contenait pas de fichier d'index (`index.html` ou `index.php`), provoquant une interdiction d'affichage de répertoire Apache (Error 403 Forbidden).
    - **Correctif** : Création de [src/public/html/diagrammes/index.html](file:///f:/Arnaud/projets-dev/partoches/src/public/html/diagrammes/index.html) qui redirige proprement vers `pageDiagrammes.htm`.
    - **Nouvelle Spécification Cypress E2E** : Création du fichier [cypress/e2e/05_menu_navigation.cy.js](file:///f:/Arnaud/projets-dev/partoches/cypress/e2e/05_menu_navigation.cy.js) testant spécifiquement les 8 pages du menu général (Médias, Chansons, Strums, Songbooks, Liens, Outils, Playlists, Utilisateurs).
    - **Résultats** : 
        - **Smoke Tests HTTP** : **22 / 22 pages valides (100% Succès)**.
        - **Tests E2E Cypress (05_menu_navigation)** : **8 / 8 pages validées (100% Succès)**.
        - **Tests unitaires PHPUnit** : **141 / 141 validés (100% Succès)**.
        - Poussé sur `master` (`737c39d`).

### 📖 Résumé de la session (23 Septembre 2026)
- **Fixation de la Stabilité Réseau Windows/Docker & Validation Automatisée (Smoke Tests)** :
    - **Bind Réseau 127.0.0.1** : Modification de `docker-compose.yml` avec l'adressage explicite `127.0.0.1:8080:80`, `127.0.0.1:3307:3306` et `127.0.0.1:8081:80` pour garantir la joignabilité instantanée depuis les navigateurs Windows sans conflit de boucle locale IPv6.
    - **Automatisation des Tests HTTP (21/21 Vert)** : Exécution autonome d'une suite complète d'intégration HTTP validant le statut **200 OK** sur les 21 pages critiques du site.
    - **Succès Suite Unitaire PHPUnit** : 141 tests sur 141 validés avec succès dans le conteneur `site-partoches` (0 échec, 0 erreur). Poussé sur `master` (`d4f90fa`).
    - **Identification de la Root Cause** : L'erreur exacte transmise par le serveur Hostinger indiquait `Warning: require_once(.../autoload.php): Failed to open stream: No such file or directory`. L'ancienne instruction `dirname(__DIR__, 3) . '/autoload.php'` remontait hors du dossier web `public_html/` de production où `autoload.php` n'existait pas.
    - **Solution Technique** :
        1. Création de [src/public/autoload.php](file:///f:/Arnaud/projets-dev/partoches/src/public/autoload.php) inclus dans le périmètre de transfert FTP.
        2. Détection dynamique multi-chemins du fichier `autoload.php` et `params.ini` sur l'ensemble des 36 contrôleurs et classes PHP.
    - **Validation & Poussée** : Modifications poussées sur `master` (`d052e5a`). Le déploiement FTP s'exécute et résout l'erreur 500 en prod.
    - **Analyse Root Cause** : L'action de déploiement FTP (`FTP Deploy Action`) ne transférait que le dossier `src/public/`. Les scripts SQL de migration situés dans `src/data/database/migrations/` étaient hors périmètre, empêchant la création de la colonne `ordre` dans la base MariaDB/MySQL Hostinger de production.
    - **Solution Structurelle** : Migration des scripts `.sql` dans `src/public/data/database/migrations/` (désormais transférés automatiquement par FTP) et mise à jour de `AdminService.php` (`getMigrationDir()`).
    - **Procédure d'Activation en Prod** : 1) Exécuter les 2 requêtes `ALTER TABLE` dans phpMyAdmin Hostinger, OU 2) Aller sur `http://site-prod/php/admin/params.php` (Paramétrage > Diagnostic) et cliquer sur "Appliquer les migrations en attente".
    - Réinitialisation et création du compte administrateur local via [scripts/create_admin_user.php](file:///f:/Arnaud/projets-dev/partoches/scripts/create_admin_user.php).
    - Identifiants de connexion actifs en local : Login `admin`, Mot de passe `kazoo` (Privilège `2-Admin`, statut `est_actif=1`).
- **Restauration du Catalogue Local de Chansons & Documents** :
    - Import du dump de chansons dans le conteneur MariaDB (397 chansons restaurées).
    - Resynchronisation des 258 fichiers PDF avec la table `document` via `scripts/repopulate_documents.php`.
    - La page `http://localhost:8080/php/chanson/chanson_liste.php` affiche à nouveau l'intégralité du catalogue. 100% des tests PHPUnit au vert (141 OK).
    - **Identification** : Suite à la réinitialisation de la base locale MariaDB avec le fichier de test minimal `dbPartoches.sql`, seule 1 chanson s'affichait dans la liste.
    - **Restauration Données** : Import du dump de chansons dans le conteneur MariaDB (397 chansons restaurées).
    - **Synchronisation Documents PDF** : Création du script `scripts/repopulate_documents.php` ayant analysé l'arborescence `src/public/data/chansons/` et réinscrit les 258 fichiers PDF associés dans la table `document`.
    - **Vérification** : La page `http://localhost:8080/php/chanson/chanson_liste.php` affiche à nouveau l'intégralité du catalogue (349+ chansons filtrables). 100% des tests PHPUnit au vert (141 OK).
    - **Identification Root Cause** : La table `lienstrumchanson` dans `dbPartoches.sql` ne possédait pas la colonne `ordre`, ce qui faisait chuter la méthode `LienStrumChanson::chercheLiensStrumChanson()` avec `Unknown column 'ordre' in 'ORDER BY'`, provoquant un crash Fatal Error HTTP 500 sur plusieurs pages majeures (dont `chanson_voir.php`, `chanson_form.php`).
    - **Fix & Migrations** : Ajout de la colonne `ordre` dans `dbPartoches.sql` et création du script de migration `src/data/database/migrations/004_add_ordre_to_lienstrumchanson.sql`.
    - **Conformité HTML & Linter** : Échappement des esperluettes `&` -> `&amp;` dans `chanson_form_view.phtml` et `ChansonFormRenderer.php`.
    - **Validation suite complète** : Succès total des 141 tests PHPUnit (141 tests OK, 0 échec, 0 erreur).
    - Éradication définitive de l'erreur `Unrecognized named-value: 'secrets'`. En GitHub Actions, le contexte `secrets` ne peut être lu directement dans aucune clause `if:`. Mise en place d'une étape intermédiaire `Check FTP Secret Configuration` (`id: check_ftp`) qui inspecte la présence de la variable en bash et définit un output `$GITHUB_OUTPUT` (`has_ftp=true/false`). La step de déploiement utilise désormais `if: steps.check_ftp.outputs.has_ftp == 'true'`, syntaxe 100% conforme et reconnue par le parseur GitHub Actions.
    - Ajout de `continue-on-error: true` sur le déploiement FTP.
    - Activation de la directive `workflow_dispatch` dans `.github/workflows/ci-cd.yml` permettant de relancer manuellement les workflows depuis l'interface GitHub sans nouveau commit.
- **Validation de Compte par Email (Anti-Bot / Activation)** :
    - **Modèle & BD** : Ajout des méthodes `creeUtilisateurEnAttente` et `activeCompteParToken` dans `Utilisateur.php`. Blocage des connexions `login_utilisateur` tant que `est_actif === 0`.
    - **Service & Email** : `UtilisateurInscriptionService` génère un jeton d'activation aléatoire sécurisé (32 hex), enregistre l'utilisateur inactif (`privilege=0`, `est_actif=0`), expédie l'email d'activation et consigne l'URL d'activation dans les logs PHP pour le dev local.
    - **Contrôleur d'Activation** : Création de `utilisateur_activation.php` traitant les liens de confirmation (`?token=...`), basculant le statut en membre actif (`privilege=1`, `est_actif=1`) et connectant automatiquement l'utilisateur.
    - **Vue & UX** : Mise à jour de `utilisateur_inscription_view.phtml` pour afficher une confirmation claire invitant à consulter sa boîte mail.
- **Validation & Mise à jour de la documentation Média** :
    - Vérification et mise à jour de [feature-medias.md](file:///f:/Arnaud/projets-dev/partoches/documentation/feature-medias.md) pour inclure l'ensemble des 5 composants SOLID (intégration de `MediaRepository.php`).
- **Mise en place du système de Backlog & User Stories** :
    - Création de l'arborescence `documentation/backlog/` (`0-en_ecriture`, `1-ready`, `2-en_cours`, `3-livrees_et_testees`).
    - Rédaction du protocole [documentation/backlog/README.md](file:///f:/Arnaud/projets-dev/partoches/documentation/backlog/README.md) détaillant le cycle de vie des US, la Definition of Ready (DoR), la Definition of Done (DoD) et la matrice de revue des 6 rôles (PO, SM, PM, Tech Lead, QA, Dev).
    - Rédaction de la première User Story exemple : [US-001_Mise_en_place_tests_E2E_Cypress.md](file:///f:/Arnaud/projets-dev/partoches/documentation/backlog/1-ready/US-001_Mise_en_place_tests_E2E_Cypress.md).
    - Enrichissement de [US-000_Inscription_Utilisateur_et_Validation_Email.md](file:///f:/Arnaud/projets-dev/partoches/documentation/backlog/3-livrees_et_testees/US-000_Inscription_Utilisateur_et_Validation_Email.md) avec la justification de protection juridique (droit d'auteur, contrefaçon et blocage d'aspiration automatisée).
- `[MODIF-CONSTITUTION]` **Ajout du Protocole d'Interaction Agent IA (Section 0.1)** :
    - Mise à jour de [GEMINI.MD](file:///f:/Arnaud/projets-dev/partoches/GEMINI.md) en version **2.1**.
    - Obligation pour l'agent IA à chaque prompt de : 1) Reformuler la demande, 2) Émettre des suggestions pertinentes, 3) Présenter le plan d'action avant d'exécuter, afin de garantir un retour rapide et d'économiser les tokens sur les demandes non cadrées.
- **Réalisation de la US-001 (Tests E2E Cypress)** :
    - Déplacement de la US de `1-ready` vers `2-en_cours` puis archivage dans `3-livrees_et_testees`.
    - Création des fichiers de configuration `package.json` et `cypress.config.js` (`baseUrl: http://localhost:8080`).
    - Création des 4 spécifications Cypress (`01_auth.cy.js`, `02_inscription.cy.js`, `03_medias.cy.js`, `04_songbook.cy.js`) et des commandes d'authentification personnalisées `cy.login()`.
    - Clarification de la politique de tests dans [politique-des-tests.md](file:///f:/Arnaud/projets-dev/partoches/documentation/politique-des-tests.md) : PHPUnit/Smoke tests exécutés **dans le conteneur Docker** et Cypress E2E exécuté **depuis l'hôte Windows** vers `http://localhost:8080`.
- **Rédaction de la Politique de Déploiement FTP** :
    - Rédaction du guide [politique-de-deploiement.md](file:///f:/Arnaud/projets-dev/partoches/documentation/politique-de-deploiement.md) définissant les règles d'inclusion/exclusion pour le transfert FTP vers la production Hostinger et le suivi des migrations SQL post-déploiement.
- **Hotfix Production & Synchronisation FTP** :
    - Résolution du crash `Fatal Error` sur `listeMedias.php` ([MediaRenderer.php](file:///f:/Arnaud/projets-dev/partoches/src/public/php/media/MediaRenderer.php)) via la mise en conformité de la méthode statique `Chanson::load()`.
    - Idempotence de la migration SQL `003_add_activation_token_to_utilisateur.sql` via `IF NOT EXISTS`.
    - Analyse automatique et validation par le script d'audit comparatif `scripts/run_audit_compare.php`.
- **Mise en place de la CI/CD GitHub Actions** :
    - Création du workflow [.github/workflows/ci-cd.yml](file:///f:/Arnaud/projets-dev/partoches/.github/workflows/ci-cd.yml) avec 2 jobs (`lint-and-test` et `deploy`).
    - Exécution automatisée des linter PHP et tests PHPUnit avec un service MariaDB 10.11 dans GitHub Actions.
    - Intégration du déploiement FTP automatique vers Hostinger via `SamKirkland/FTP-Deploy-Action@v4.3.5` avec règles d'exclusion.

---
### 📖 Résumé de la session (22 Septembre 2026)
- **Évolution Création de Compte Utilisateur (Inscription)** :
    - **Architecture SOLID** : Création du contrôleur `utilisateur_inscription.php`, du service `UtilisateurInscriptionService.php` et de la vue Canopée `views/utilisateur_inscription_view.phtml`.
    - **Formulaire d'Inscription** : Mise en place des 10 champs configurés (Login, Mot de passe, Confirmation, Prénom, Nom, Photo/Avatar optionnel, Site Web optionnel, Email, Signature/Devise optionnel, Privilèges fixes à 1-Membre).
    - **Sécurité & Connexion** : Chiffrement du mot de passe, vérification d'unicité du login, validation de la confirmation du mot de passe et auto-login immédiat à la création du compte.
    - **Intégration Modale** : Ajout du lien d'inscription `"Créer un compte (S'inscrire)"` dans la fenêtre de login (`menuLogin.html`).
    - **Tests & Robustesse** : Auto-création de la table `utilisateur` en BDD si absente et validation par suite PHPUnit `tests/UtilisateurInscriptionTest.php` (4/4 tests OK, 13 assertions).

---
### 📖 Résumé de la session (17 Juin 2026 (Matin))
- **Correction et Amélioration de l'Audit des Images** :
    - Fix des chemins relatifs dans `imagesCheck.php` via l'utilisation de `$_DOSSIER_CHANSONS`.
    - Ajout d'une fonctionnalité de génération de miniatures en masse via `AdminService::batchRegenerateThumbnails()`.
    - Exposition de cette fonction dans `params.php` (Administration) et `imagesCheck.php` (Audit).
- **Nettoyage du Filesystem** :
    - Suppression massive de 184 dossiers orphelins dans `src/public/data/chansons/` (IDs fournis par l'utilisateur).
- **Standards & Robustesse** :
    - Intégration de la logique de génération de miniatures moderne (WebP) au niveau global de l'administration.

---
### 📖 Résumé de la session (16 Juin 2026 (Après-midi))
- **Déconstruction du "God Object" Chanson** :
    - Scission de `Chanson.php` (31 Ko) en trois classes spécialisées :
        - `Chanson.php` : Entité pure gérant les données et la persistance unitaire (CRUD).
        - `ChansonRepository.php` : Gestion des requêtes SQL complexes, filtres et recherches.
        - `ChansonRenderer.php` : Génération des composants visuels (cartes, thumbnails).
    - Maintien de la compatibilité ascendante via des wrappers "deprecated" dans la classe Chanson.
    - Validation par Smoke Tests (27 pages OK).
- **Correction UX & Sécurité** :
    - Correction des liens relatifs dans le profil utilisateur et les playlists.
    - Passage en Nowdoc pour les scripts JS afin d'éviter les warnings PHP d'interpolation.
    - Bascule officielle vers le nouveau formulaire de chanson (par défaut).

- **Déconstruction finale du "God Object" Chanson** :
    - Scission de `Chanson.php` terminée : l'entité ne gère plus que ses données et sa persistance.
    - Création de `ChansonRepository.php` pour toute la logique SQL (search, count, relations).
    - Création de `ChansonRenderer.php` pour les composants réutilisables (cartes).
- **Refactorisation de `chanson_voir.php`** :
    - Migration vers l'architecture SOLID : création de `ChansonService.php` et `ChansonVoirRenderer.php`.
    - Suppression de 332 lignes de code mélangeant logique et HTML dans le contrôleur.
    - Centralisation des styles et scripts dans le Renderer.
- **Validation Qualité** :
    - Succès des Smoke Tests (27 pages vérifiées sans erreur).
    - Correction des régressions de liens relatifs dans les vues déportées.

### 📖 Résumé de la session (16 Juin 2026 (Matin))
- **Refactorisation majeure du module Chanson** :
    - Mise aux normes SOLID du nouveau formulaire (`chanson_form_new.php`).
    - Création de `ChansonFormService` et `ChansonFormNewRenderer`.
    - Éradication totale des styles inline et intégration du Design System Canopée.
    - Fix d'un bug de typage PHP 8.2 dans la classe `Chanson` (crash lors des INSERT/UPDATE).
- **Refactorisation du module Playlist** :
    - Migration de `playlist_form.php` vers l'architecture Service/Renderer.
    - Création de `PlaylistFormService` et `PlaylistFormRenderer`.
    - Externalisation des styles dans `playlistform.css`.
    - Fix d'un bug critique (Fatal Error) dans `lienChansonPlaylist.php` lié à des noms de colonnes SQL incorrects (`idPlaylist` -> `id_playlist`).
- **Amélioration de l'environnement Local** :
    - Correction de `VENDOR_URL` dans l'autoloader pour restaurer les styles/scripts.
    - Création automatique du compte `invite` pour l'accès aux données publiques.
- **Validation Qualité** :
    - Mise à jour et succès des Smoke Tests (27 pages vérifiées).
    - Suppression des warnings PHP (passage en Nowdoc pour les scripts JS).

### 📖 Résumé de la session précédente (10 Avril 2026 (Fin d'après-midi))
- **Bugfix critique : suppression d'un morceau dans songbook** :
    - Restauration de la fonction `supprimeLienIdDocIdSongbook` et de `supprimeliensDocSongbookDuSongbook`.
    - Refactorisation vers la classe `LienDocSongbook` avec wrappers de compatibilité.
    - Sécurisation des imports dans `Songbook.php`.
- **Bugfix ergonomie : alignement de la croix de suppression** :
    - Alignement à droite automatique via `.sb-remove-btn` et `margin-left: auto`.
    - Suppression des styles inline dans `songbook_form.php` conformément aux standards.
- Validation de la stabilité via l'analyse statique des dépendances.

