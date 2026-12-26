# 🎸 Guide de Migration & Montée de Version — Top 5 (`partoches.top5.re`) vers Partoches v2

> **Stratégie : Déploiement Blue/Green (zéro coupure, rollback en 30 secondes)**  
> La v1 (`partoches.top5.re`, BDD actuelle) reste 100 % en ligne pendant toute la préparation et la recette de la v2 sur un sous-domaine dédié (`v2.partoches.top5.re`, dossier `/public_html/v2`, nouvelle BDD `u715493341_partoches_v2`).

---

## 🏗️ Architecture cible : « 1 même code Git, 2 associations »

Top 5 et Canopée exécutent **exactement le même code source PHP/JS/CSS**.  
Seuls 3 éléments sont propres à chaque instance :
1. **`params.ini`** : nom du site, URL, identifiants BDD, `logoSite = logo-top5.png`, `theme = top5`, `proxyAllowedOrigin = none`.
2. **La base de données MySQL** : base dédiée Top 5 migrée de v1 → v2.
3. **Le dossier `data/`** : partitions PDF, audios MP3, songbooks, avatars.

---

## 📋 Phase 1 — Préparation sur Hostinger (hPanel)

1. **Créer le sous-domaine de recette** :
   - Dans hPanel → **Domaines > Sous-domaines**, créer `v2.partoches.top5.re` pointant vers un dossier dédié (ex. `public_html_v2` ou un répertoire dédié indépendant de la v1).
   - **Important** : ne pas installer la v2 dans un sous-dossier (`partoches.top5.re/v2/`) car le routage `.htaccess` et les assets supposent une racine `/`.
2. **Configurer PHP 8.2 sur la v2 uniquement** :
   - Dans hPanel → **Avancé > Configuration PHP**, sélectionner **PHP 8.2** pour `v2.partoches.top5.re` (la v1 reste sur PHP 7.2 sans être impactée).
   - Vérifier les extensions actives : `mysqli`, `pdo_mysql`, `gd` (avec support WebP), `mbstring`, `fileinfo`, `openssl`, `zip`.
3. **Créer la nouvelle base de données MySQL** :
   - Dans hPanel → **Bases de données**, créer une base neuve (ex. `u715493341_partoches_v2`) + un utilisateur MySQL avec tous les droits sur cette nouvelle base.

---

## 🚀 Phase 2 — Déploiement du code v2 & Configuration Top 5

1. **Transférer le code source** vers la racine web de `v2.partoches.top5.re` en respectant [politique-de-deploiement.md](politique-de-deploiement.md) :
   - Tout `src/public/` (**sans** écraser `data/` ni `params.ini`), y compris :
     - `src/public/css/theme-top5.css`
     - `src/public/images/navigation/logo-top5.png`
   - `src/data/database/migrations/*.sql` (y compris `000_align_legacy_schema.sql` → `006_create_auth_token_table.sql`)
   - `scripts/migrate_top5_v1_to_v2.php`

2. **Créer `data/conf/params.ini`** sur la v2 (adapter les valeurs entre `<...>`):

```ini
[general]
titreSite = "Partoches Top 5"
sousTitreSite = "Club Ukulélé"
logoSite = "logo-top5.png"
theme = "top5"
urlSite = "https://v2.partoches.top5.re/"
EmailAdmin = "<email-admin-top5>"
loginParam = "<login-admin-top5>"
proxyAllowedOrigin = "none"

[mysql]
monServeur = "127.0.0.1"
maBase = "u715493341_partoches_v2"
login = "<user-mysql-v2>"
motDePasse = "<mot-de-passe-mysql-v2>"

[admin]
display_errors = "0"
log_level = "INFO"
```

---

## 🔄 Phase 3 — Copie des médias (`data/`) & Migration BDD en SSH

Connectez-vous en SSH à votre hébergement Hostinger (`ssh -p 65002 u715493341@<votre-hote>`).

### 1. Copie serveur-à-serveur des fichiers `data/` (rapide, sans FTP)

```bash
# Adapter V1_DIR et V2_DIR aux chemins réels sur Hostinger
V1_DIR="/home/u715493341/domains/partoches.top5.re/public_html"
V2_DIR="/home/u715493341/domains/v2.partoches.top5.re/public_html"

mkdir -p "$V2_DIR/data/chansons" "$V2_DIR/data/songbooks" "$V2_DIR/data/utilisateurs" "$V2_DIR/data/playlists" "$V2_DIR/data/temp" "$V2_DIR/data/logs"

rsync -av --progress "$V1_DIR/data/chansons/"     "$V2_DIR/data/chansons/"
rsync -av --progress "$V1_DIR/data/songbooks/"    "$V2_DIR/data/songbooks/"
rsync -av --progress "$V1_DIR/data/utilisateurs/" "$V2_DIR/data/utilisateurs/"
```

### 2. Dump frais de la BDD v1 → Import dans la BDD v2 → Migration automatique

```bash
# 1) Export de la BDD v1 (sans rien modifier sur la v1)
mysqldump -h 127.0.0.1 -u "<user_v1>" -p"<pass_v1>" u715493341_dbPartoches > ~/backup_top5_v1_$(date +%F_%H%M).sql

# 2) Import dans la nouvelle BDD v2
mysql -h 127.0.0.1 -u "<user_v2>" -p"<pass_v2>" u715493341_partoches_v2 < ~/backup_top5_v1_$(date +%F_%H%M).sql

# 3) Exécution du script de migration idempotent (000 -> 006 + contrôles d'intégrité)
php /chemin/vers/scripts/migrate_top5_v1_to_v2.php \
    --host=127.0.0.1 \
    --user="<user_v2>" \
    --pass="<pass_v2>" \
    --db="u715493341_partoches_v2"
```

> **Note :** Ce script est 100 % **idempotent** et vérifie automatiquement les 15 tables, la casse exacte des colonnes (`nomTable`/`idTable`), l'activation des 41 utilisateurs existants, la migration des 372 liens `strum`, et la normalisation des types `lienurl`.

---

## ✅ Phase 4 — Post-migration & Recette sur `https://v2.partoches.top5.re`

1. Ouvrir `https://v2.partoches.top5.re` : vérifier l'affichage du **thème Top 5** (Noir `#141212`, Or `#EEB91B`, Rouge `#EA1A22`, Blanc `#FEF8F8`), du logo Top 5 et du footer Top 5 (`footerHtml`).
2. Se connecter avec un **compte Top 5 existant** (les mots de passe sont nativement compatibles, aucun reset requis).
3. Aller dans **Paramétrage (`php/admin/params.php`)** :
   - **Onglet Diagnostic** : vérifier que les 6 migrations (`000` à `006`) sont toutes marquées ✅.
   - **Onglet Santé & Audits** :
     - Cliquer sur **Régénération Vignettes WebP**
     - Cliquer sur **Régénération Catalogue Médias**
     - Contrôler **Audit des Liens** et **Orphelins & Doublons**
4. **Tests fonctionnels clés** :
   - Consulter une fiche chanson (PDF, lecteur audio pédagogique avec vitesse `0.75x`/`1.0x`, vidéos YouTube, strums).
   - Ouvrir un songbook et générer un PDF.
   - Créer une playlist (test recherche autocomplétée + mosaïque).
   - Tester la case **« Rester connecté (14 jours) »**.

---

## 🔀 Phase 5 — Bascule finale (Go-Live, ~10 minutes) & Rollback

Une fois la v2 validée avec les membres testeurs :

1. **Rattraper le delta** (chansons/membres ajoutés sur la v1 depuis la recette) :
   - Rejouer les 3 commandes `rsync` de la Phase 3 (seuls les fichiers nouveaux/modifiés sont copiés, cela prend quelques secondes).
   - Refaire un dump frais de la BDD v1 → vider et ré-importer dans la BDD v2 → relancer `php scripts/migrate_top5_v1_to_v2.php ...`.
   - Relancer **Régénération Catalogue Médias** dans **Paramétrage > Santé & Audits**.
2. **Mettre à jour l'URL publique** dans `data/conf/params.ini` de la v2 :
   ```ini
   urlSite = "https://partoches.top5.re/"
   ```
3. **Basculer le domaine `partoches.top5.re`** :
   - Dans hPanel : basculer la version PHP de `partoches.top5.re` sur **PHP 8.2**.
   - En SSH (ou gestionnaire de fichiers), permuter les dossiers en conservant la v1 intacte en backup :
     ```bash
     cd /home/u715493341/domains/partoches.top5.re/
     mv public_html public_html_v1_backup
     cp -a /home/u715493341/domains/v2.partoches.top5.re/public_html public_html
     ```
     *(Ou directement changer le répertoire racine du domaine dans hPanel si votre offre le permet.)*
4. **Vérifier `https://partoches.top5.re`** (navigation, connexion, téléchargement PDF/MP3).

### 🛟 Plan de Rollback (retour arrière en 30 secondes)
Si un problème critique survenait après la bascule :
1. En SSH : `mv public_html public_html_v2_hold && mv public_html_v1_backup public_html`
2. Dans hPanel : remettre `partoches.top5.re` sur PHP 7.2.
3. L'ancienne base `u715493341_dbPartoches` n'ayant **jamais été modifiée**, la v1 repart immédiatement à l'identique.
