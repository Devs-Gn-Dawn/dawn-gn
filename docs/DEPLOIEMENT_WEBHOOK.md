# Phase 5 : déploiement par webhook (pull) sur o2switch

Plan, rien n'est encore implémenté. Il remplace `production_deploy.sh` et `production_deploy_rollback.sh` (application Symfony) et `deploy.sh` (site statique, dépôt `dawn-gn_public`).

## 0. Décisions

- Hébergement : mutualisé o2switch (cPanel, CloudLinux).
- Le serveur **tire** la version à déployer (pull) quand on appelle un webservice. Plus de connexion SSH, ni de mot de passe (`sshpass`), ni de push depuis le poste.
- Un seul service, **hors des dépôts Dawn**, dans son propre dépôt privé `dawn-deploy` (aucun secret dedans). Il déploie **plusieurs projets** : `dawn-gn` (Symfony) et `dawn-public` (site statique). Le projet et la cible sont des **paramètres**.
- Domaine du webhook : `deploy.dawn-gn.com`.
- Un **staging** sera créé (sous-domaine et base séparés) : étapes en §10.D.
- Sauvegardes de base : **10 sauvegardes au maximum, 30 jours au maximum**.
- Build des assets **sur o2switch par défaut**, avec une option pour les construire sur le poste (§5).
- **Pas de page de maintenance** (migrations courtes, compatibles avec la release précédente).
- Pour le moment, **seul Damien déclenche** les mises en production : un seul secret HMAC (rotation et évolution en §9).
- Modèle de référence : le déploiement pull de « bar les traders » (`docs/DEPLOY-PULL.md`, `scripts/o2switch/webhook.php`, `pull-deploy.sh`, `scripts/trigger-deploy.sh`). On reprend la structure, on durcit l'authentification, on généralise à plusieurs projets et on adapte les pipelines.
- Le dépôt `dawn-gn_public` a déjà une spécification de migration vers Astro (`docs/superpowers/specs/2026-07-19-astro-migration-design.md`) qui prévoit son propre `webhook.php` copié de bar-traders. **On la remplace par ce service partagé** : le pipeline `static` couvre le site actuel et le futur `dist/` d'Astro (§6).

## 1. Constat des déploiements actuels

### 1.1 Application Symfony : `production_deploy.sh`

- clone la branche `init_symfony` de GitHub sur le serveur, sans SHA précise : on ne sait pas ce qui part en production ;
- sauvegarde dans `/tmp` (effacé au redémarrage, lisible par d'autres comptes) ;
- demande une confirmation avec `read -p` : impossible à appeler par un service ;
- recopie `src`, `templates`, `public`, `assets`, `config` à la main ;
- n'exécute **aucune migration** Doctrine, ne sauvegarde **pas la base**, ne lance pas `composer install --no-dev` ;
- pas de health check ; le rollback ne restaure ni `vendor` ni la base ;
- exige une connexion au serveur, ce qui est le problème de départ.

### 1.2 Site statique : `dawn-gn_public/deploy.sh`

Ce que fait réellement le script (lu, sans toucher au `.env`) :

1. charge `.env` (`DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PATH`, `DEPLOY_PASSWORD`) ;
2. crée une archive `tar.gz` de **tout le dossier du projet** (`tar -C . .`) en excluant seulement `./node_modules` et `./.env` ;
3. se connecte en SSH avec `sshpass` (mot de passe en clair dans `.env`, `StrictHostKeyChecking=accept-new`), fait `mkdir -p`, `scp` de l'archive dans `/tmp`, puis `tar -xzf` **par-dessus** `DEPLOY_PATH` ;
4. aucun build (`assets/style.css` est versionné, compilé à la main avec `npm run sass:build`), aucune sauvegarde, aucun rollback, aucun health check, pas de SHA ni de branche : ce qui est sur le poste part, y compris des changements non commités.

Conséquences :

- l'archive contient aussi `.git/` (50 Mo d'historique), `.worktrees/`, `deploy.sh`, `server.js`, `package*.json`, `docs/superpowers/`, `docs-technique/`, `.ftpquota`, `scss/`… : tout est copié dans le dossier servi. `.htaccess` ne contient que `Options -Indexes`. **À vérifier : `https://www.dawn-gn.com/.git/config` est-il accessible ?** Le pipeline `static` envoie seulement les fichiers utiles (§6) ;
- `galleries/` pèse **29 Go** sur le poste et **n'est pas dans git** (seuls `.gitkeep` et `README.md` le sont). Le script tente de l'archiver à chaque fois ; avec un déploiement depuis git, les photos ne partent plus, elles restent **sur le serveur** (§6) ;
- les PDF de `docs/` (listés par `docs/index.php`) ne sont pas dans git non plus : ils doivent rester sur le serveur ;
- le site utilise `server.js` (Node) pour `GET /api/galleries` et `POST /api/contact` (Nodemailer, SMTP). La doc du dépôt (`docs-technique/deploiement-o2switch.md`) recommande « Setup Node.js App » (Passenger), et `deploy.sh` ne fait ni `npm install` ni redémarrage. **Le mode réel en production n'est pas connu** (Node/Passenger ou Apache seul) : question ouverte §11.

## 2. Architecture

```
GitHub (dépôts privés dawn-gn et static-website)
   ^  tarball de la SHA (jeton lecture seule)  +  asset de release (build local, §5)
   |
o2switch ── deploy.dawn-gn.com               sous-domaine séparé, HTTPS (AutoSSL)
   ~/deploy/                                 dépôt dawn-deploy installé ici
        ├─ public/                           seul dossier servi (docroot de deploy.dawn-gn.com)
        │    ├─ webhook.php                  point d'entrée HTTPS signé
        │    └─ .htaccess
        ├─ bin/pull-deploy.sh                pipelines (symfony, static)
        ├─ lib/                              fonctions communes (verrou, journal, santé, sauvegarde…)
        ├─ config.env                        secrets globaux (HMAC, jeton GitHub), chmod 600
        ├─ projects.d/                       une configuration par projet et par cible (§4), chmod 600
        │    ├─ dawn-gn.staging.env
        │    ├─ dawn-gn.production.env
        │    ├─ dawn-public.production.env
        │    └─ dawn-public.staging.env      (seulement si un staging statique est créé)
        ├─ logs/                             un journal par déploiement (sans secrets)
        ├─ state/                            <project>-<target>.json, signatures vues, compteurs
        └─ locks/                            un verrou par projet et par cible
   ~/dawn/<target>/                          projet dawn-gn (RELEASES_ROOT)
        ├─ releases/<sha>/                   une release par SHA
        ├─ current -> releases/<sha>         lien symbolique, bascule atomique
        ├─ shared/                           var/, .env.local, uploads éventuels
        └─ backups/                          mysqldump horodatés
   ~/dawn-public/<target>/                   projet dawn-public (RELEASES_ROOT)
        ├─ releases/<sha>/
        └─ shared/                           contact.config.php, etc. (galleries : voir §6)
```

Règles :

- le docroot de `deploy.dawn-gn.com` ne contient que `webhook.php` et `.htaccess` ; scripts, `config.env`, `projects.d/`, `logs/`, `state/` sont **hors docroot** (et protégés aussi par `.htaccess` par sécurité) ;
- le docroot de chaque site (cPanel) pointe sur `current/<sous-dossier public>` : `current/app/public` pour `dawn-gn` ; pour `dawn-public`, soit un lien `current`, soit une copie dans le docroot (`DOCROOT_MODE`, §4 et §6) ;
- sources et builds restent hors de tout docroot ;
- HTTPS obligatoire (AutoSSL cPanel), refus du HTTP ;
- l'ajout d'un projet = un fichier `projects.d/<project>.<target>.env`, **sans modifier le code** du service.

Poste de Damien : `make trigger-staging` / `make trigger-production` dans chaque projet appellent le script commun `dawn-deploy/bin/trigger.sh` (§7). GitHub Actions n'appelle **pas** le webhook (IP des runners bloquées chez o2switch, constat sur bar-traders ; la spécification Astro a aussi décidé de ne pas utiliser GitHub Actions pour déployer).

## 3. Contrat du webhook

`POST https://deploy.dawn-gn.com/webhook.php`, `Content-Type: application/json`.

```json
{
  "action": "deploy",
  "project": "dawn-gn",
  "target": "production",
  "sha": "<40 caractères hexadécimaux>",
  "build": "remote",
  "artifact_sha256": null
}
```

| Champ | Valeurs acceptées |
|-------|-------------------|
| `action` | `deploy`, `rollback`, `status` (liste blanche) |
| `project` | `dawn-gn` ou `dawn-public` (`^[a-z0-9-]{1,32}$`, et la configuration doit exister) |
| `target` | `staging` ou `production` (liste blanche, et `projects.d/<project>.<target>.env` doit exister : un projet sans staging refuse `staging`) |
| `sha` | 40 hex, obligatoire pour `deploy` ; pour `rollback`, SHA d'une release existante ou absente (= précédente) ; absente pour `status` |
| `build` | optionnel : `remote` (build sur o2switch) ou `local` (artefact construit sur le poste). Absent = valeur par défaut du projet (`BUILD_DEFAULT`) |
| `artifact_sha256` | 64 hex, **obligatoire si** `build = local`, interdit sinon |
| `id` | `status` seulement : identifiant d'un déploiement ; absent = dernier déploiement du projet et de la cible |

Le nom du projet n'est jamais utilisé tel quel dans un chemin avant d'avoir été validé par l'expression régulière **et** retrouvé dans la liste des fichiers de `projects.d/`. Aucune URL, aucun chemin, aucune commande ne viennent de l'appelant.

Authentification, à la place du Bearer statique de bar-traders :

- en-têtes `X-Deploy-Timestamp` (secondes Unix) et `X-Deploy-Signature: sha256=<hex>` ;
- signature = `HMAC-SHA256(secret, timestamp + "." + corps brut)` : elle couvre le projet, la cible, la SHA et l'empreinte de l'artefact ;
- le serveur recalcule et compare avec `hash_equals` ;
- horodatage refusé au-delà de ±5 minutes (anti-rejeu) ; en plus, on mémorise les signatures vues pendant cette fenêtre (fichier dans `state/`) pour refuser un rejeu immédiat ;
- le secret ne circule jamais : un `curl` espionné ne permet pas de rejouer plus tard.

Autres garde-fous :

- méthode POST uniquement (405 sinon) ;
- corps limité à 4 Ko (413 sinon), JSON strict, champs inconnus refusés ;
- limite de débit : ex. 10 requêtes par minute et par IP, 5 échecs d'authentification par IP puis blocage 15 minutes (compteurs en fichier) ;
- messages d'erreur génériques (pas d'indice sur ce qui a échoué dans l'authentification) ;
- **réponse asynchrone** : le webhook valide, lance `pull-deploy.sh` en arrière-plan (`proc_open` détaché, `nohup`) et répond `202 {"ok":true,"id":"<id>"}` ; pas de requête HTTP de 15 minutes qui expire derrière le proxy ;
- `action: status` renvoie l'état (`running`, `success`, `failed`, `rolled_back`), le projet, la cible, la SHA, et la fin du journal du déploiement (200 dernières lignes, filtrées) ;
- le poste (`trigger.sh`) envoie, puis interroge `status` jusqu'à la fin, et sort en erreur si l'état n'est pas `success`.

Jeton GitHub : un seul fine-grained personal access token, limité aux **deux dépôts** (`dawn-gn`, `static-website`), permission **Contents : Read-only** uniquement (elle suffit pour le tarball et pour les assets de release, à vérifier au premier essai), expiration courte (90 jours). Stocké uniquement dans `config.env` sur le serveur.

## 4. Configuration par projet et par cible (`projects.d/`)

Un fichier par couple projet/cible, `projects.d/<project>.<target>.env`, `chmod 600`, au format `CLE=valeur` (lu par `source` après validation du nom de fichier). Le dépôt `dawn-deploy` ne contient que des modèles `*.example.env`. Les secrets (mot de passe de base) ne sont **jamais** dans le dépôt : ils sont dans le fichier du serveur, ou mieux dans un `DB_CNF` (fichier `~/.my-dawn-<target>.cnf`, `chmod 600`, lu par `mysqldump --defaults-extra-file`).

| Clé | Rôle | `dawn-gn` | `dawn-public` |
|-----|------|-----------|----------------|
| `PIPELINE` | type de pipeline | `symfony` | `static` |
| `GITHUB_REPO` | dépôt source | `Devs-Gn-Dawn/dawn-gn` | `Devs-Gn-Dawn/static-website` |
| `RELEASES_ROOT` | racine des releases (hors docroot) | `~/dawn/<target>` | `~/dawn-public/<target>` |
| `APP_SUBDIR` | dossier de l'application dans le dépôt | `app` | `.` |
| `PUBLIC_SUBDIR` | dossier à servir | `app/public` | `.` (aujourd'hui), `dist` (après Astro) |
| `DOCROOT` | docroot cPanel du site | `~/dawn/<target>/current/app/public` (lien) | selon `DOCROOT_MODE` |
| `DOCROOT_MODE` | `symlink` (lien `current`) ou `rsync` (copie dans un docroot existant, ex. `public_html`) | `symlink` | `rsync` pour la production si le docroot reste `public_html` (à confirmer), `symlink` pour un staging |
| `SYNC_EXCLUDES` | fichiers jamais copiés vers le docroot (mode `static`) | sans objet | `.git*`, `.worktrees/`, `.cursor/`, `.env*`, `*.sh`, `server.js`, `package*.json`, `scss/`, `build-scss.js`, `generate-thumbs.js`, `docs/superpowers/`, `docs-technique/`, `README.md`, `.ftpquota` (liste à valider) |
| `SYNC_PROTECT` | chemins du docroot que `rsync --delete` ne touche jamais | sans objet | `galleries/`, `docs/*.pdf`, `.well-known/`, `cgi-bin/`, `contact.config.php`, `.htaccess` serveur éventuel |
| `SHARED_LINKS` | liste `chemin_dans_release=chemin_partagé` créée dans la release | `var=shared/var`, `.env.local=shared/.env.local` (relatifs à `app/`) | `galleries=/home/<compte>/dawn-public/galleries` (mode `symlink`) |
| `PHP_BIN` / `NODE_BIN` | binaires à utiliser | PHP 8.4 CLI, Node 20 ou 22 | Node seulement si un build est configuré |
| `INSTALL_CMD` | dépendances | `composer install --no-dev --optimize-autoloader --no-interaction` (dans `app/`) | vide (puis `composer install --no-dev` dans `public/` si PHPMailer, comme la spec Astro) |
| `BUILD_DEFAULT` | `remote` ou `local` (§5) | `remote` | `remote` |
| `BUILD_CMD` | commande de build | `npm ci && npm run build` (dans `app/`) | vide aujourd'hui ; `npm ci && npm run build` après Astro |
| `BUILD_ARTIFACT_PATH` | dossier produit par le build, publié en mode `local` | `app/public/build` | `dist` (Astro) ou `assets/style.css` (aujourd'hui) |
| `NODE_MEMORY_MB` | `--max-old-space-size` | `1024` | `1024` |
| `DB_ENABLED` | `yes` ou `no` | `yes` | `no` |
| `DB_CNF` / `DB_NAME` | accès pour le dump | propre à la cible | sans objet |
| `MIGRATE_CMD` | migrations | `php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration` | sans objet |
| `POST_BUILD_CMD` | cache, etc., dans la release avant la bascule | `APP_ENV=prod APP_DEBUG=0 php bin/console cache:clear` puis `cache:warmup` | vide |
| `POST_SWITCH_CMD` | après la bascule | vider OPcache | vide (ou `touch tmp/restart.txt` si Node/Passenger, §1.2) |
| `HEALTH_URL` | URL testée | `https://<site>/login` | `https://<site>/` (+ `HEALTH_EXPECT` : texte attendu, ex. `DAWN`) |
| `HEALTH_EXPECT_CODE` | code HTTP attendu | `200` | `200` |
| `KEEP_RELEASES` | releases conservées | `5` | `5` |
| `KEEP_BACKUPS` / `BACKUP_MAX_DAYS` | rétention des sauvegardes de base | `10` / `30` | sans objet |
| `LOG_RETENTION_DAYS` | journaux | `30` | `30` |
| `REQUIRE_STAGING_FIRST` | la production exige un déploiement `success` de la même SHA en staging | `yes` | `no` tant qu'il n'y a pas de staging statique |

`REQUIRE_STAGING_FIRST` est une proposition, pas une décision de Damien : à confirmer.

Le service lit les clés avec une liste blanche de noms (une clé inconnue arrête le déploiement), n'exécute que les commandes de ces fichiers (jamais une valeur venue de la requête), et refuse un `RELEASES_ROOT` ou un `DOCROOT` situé hors du compte.

## 5. Build des assets : `remote` par défaut, `local` en option

Choix : **artefact publié comme asset de release GitHub, tiré par le serveur avec le même jeton en lecture seule, et dont l'empreinte SHA-256 est signée dans la requête HMAC.**

Pourquoi cette option, parmi les trois possibles :

| Option | Verdict |
|--------|---------|
| Envoyer l'artefact au webhook (upload) | Rejetée : corps de plusieurs Mo, limites PHP (`upload_max_filesize`, temps), surface d'attaque plus grande sur le point d'entrée public |
| SCP/rsync depuis le poste | Rejetée : on revient à une connexion SSH, le problème de départ |
| **Asset de release GitHub** | **Retenue** : le serveur ne reçoit rien d'inconnu, il va chercher un fichier sur GitHub comme il le fait déjà pour le code ; aucun nouveau secret sur le serveur ; l'intégrité ne dépend pas de GitHub, car l'empreinte attendue est dans la requête signée ; la taille n'est pas un problème |

Fonctionnement :

1. `make trigger-production BUILD=local` (ou `trigger.sh --build local`) ; la valeur par défaut reste celle de `BUILD_DEFAULT` (`remote`).
2. Le poste vérifie que l'arbre est propre et que `HEAD` est poussé, puis fait `git archive <sha>` dans un dossier temporaire (le build ne dépend donc pas des fichiers non commités) et lance `BUILD_CMD` avec les mêmes versions de Node que le serveur (`.nvmrc` du projet).
3. Il archive `BUILD_ARTIFACT_PATH` en `build-<project>-<sha7>.tar.gz`, calcule le SHA-256 et publie une release **pré-version** `build-<project>-<sha7>` avec `gh release create` (compte GitHub de Damien sur le poste ; rien à stocker sur le serveur).
4. Il envoie le webhook avec `"build": "local"` et `"artifact_sha256": "<empreinte>"`.
5. Le serveur télécharge l'asset par l'API (nom de release **calculé** à partir de projet et SHA, jamais fourni), vérifie le SHA-256 contre la valeur signée, contrôle la liste de l'archive (aucun chemin absolu, aucun `..`, aucun lien symbolique, tout est sous `BUILD_ARTIFACT_PATH`), l'extrait dans la release, vérifie la présence de `manifest.json` (Symfony) ou de `index.html` (statique), et **saute** `npm ci` et `BUILD_CMD`.
6. Après un déploiement réussi, le poste supprime la release de build (`gh release delete --cleanup-tag`). Le serveur supprime l'asset de son côté dès qu'il est extrait.

Si le téléchargement ou la vérification échoue : état `failed`, `current` inchangé. Sans `gh` ou sans droit d'écriture, le poste s'arrête avant d'appeler le webhook.

Utilité : repli si le build Encore dépasse les limites mémoire de o2switch (§8, mesure à faire), ou construction avec la chaîne exacte du poste. Le secret HMAC et le jeton de lecture ne donnent **aucun** droit d'écriture sur GitHub ; seule la session `gh` de Damien publie.

## 6. Pipelines

Étapes communes (début, fin) :

1. Valider `project`, `target`, `sha` ; charger `config.env` et `projects.d/<project>.<target>.env` ; vérifier les commandes requises selon le pipeline.
2. **Verrou par projet et cible** (`mkdir locks/<project>-<target>`), nettoyé par `trap` ; refus si un déploiement est en cours, reprise d'un verrou périmé (plus de 30 minutes).
3. **Idempotence** : si `state/<project>-<target>.json` contient déjà cette SHA avec `success`, sortir sans rien faire.
4. Si `REQUIRE_STAGING_FIRST=yes` et cible `production` : la même SHA doit être `success` dans l'état de la cible `staging`.
5. Télécharger `https://api.github.com/repos/<GITHUB_REPO>/tarball/<sha>`, extraire dans `releases/<sha>`.
6. (pipeline) …
7. **Health check** : `curl -fsS` sur `HEALTH_URL`, code et texte attendus, 3 essais espacés de 5 secondes. Échec : **rollback automatique**, état `rolled_back`, sortie non nulle.
8. Nettoyage : `KEEP_RELEASES` dernières releases (jamais la courante ni la précédente), journaux de `LOG_RETENTION_DAYS` jours.
9. Écrire `state/<project>-<target>.json` : `{project, target, sha, previous_sha, deployed_at, status, backup, build}`, de façon atomique.

Chaque étape écrit une ligne horodatée dans `logs/<id>.log`, sans variable d'environnement ni contenu de `config.env`. `set +x` partout, pas de `bash -x`.

### 6.1 Pipeline `symfony` (`dawn-gn`)

Après l'étape 5 :

1. `INSTALL_CMD` avec la CLI PHP 8.4 (`PHP_BIN`) dans `app/`. Nécessite `composer.lock` versionné (§10.A).
2. Assets : si `build = remote`, `npm ci` puis `npm run build` (Encore, webpack épinglé à `~5.104.1`) avec `NODE_OPTIONS=--max-old-space-size=$NODE_MEMORY_MB`, build lancé seul. Il **bloque** le déploiement s'il échoue ; vérifier `public/build/manifest.json`. Si `build = local` : voir §5.
3. Liens vers le partagé (`SHARED_LINKS`) : `var/`, `.env.local` (ou `.env` de prod). Les secrets ne sont jamais dans la release.
4. **Sauvegarde de la base** : `mysqldump --single-transaction --routines --no-tablespaces` vers `backups/<target>-<date>-<sha-avant>.sql.gz` (`chmod 600`, dossier `700`, hors docroot). Rotation : supprimer les sauvegardes de plus de `BACKUP_MAX_DAYS` (30) jours, puis garder au plus `KEEP_BACKUPS` (10), **en conservant toujours la plus récente**. Échec de la sauvegarde = arrêt, avant toute migration.
5. `MIGRATE_CMD` en `APP_ENV=prod`, puis `doctrine:schema:validate` en information.
6. `POST_BUILD_CMD` : `cache:clear` puis `cache:warmup` (`APP_ENV=prod APP_DEBUG=0`) dans la release, avant la bascule.
7. **Bascule atomique** : `current.new -> releases/<sha>`, puis `mv -Tf current.new current`. Puis `POST_SWITCH_CMD` (vider OPcache si besoin, à valider §8).
8. Health check (`/login`, 200) et rollback automatique si échec.

### 6.2 Pipeline `static` (`dawn-public`)

Ce que le pipeline doit reprendre de `deploy.sh`, en le corrigeant :

| `deploy.sh` actuel | Pipeline `static` |
|--------------------|--------------------|
| archive tout le dossier du poste | tarball de la **SHA** poussée sur GitHub |
| copie `.git`, `.worktrees`, `server.js`, `docs-technique/`, `scss/`… | n'envoie que les fichiers utiles (`SYNC_EXCLUDES`) ; après Astro, uniquement `dist/` |
| tente d'archiver 29 Go de `galleries/` | `galleries/` et les PDF de `docs/` **restent sur le serveur**, hors release, protégés (`SYNC_PROTECT` ou lien `SHARED_LINKS`) |
| `tar -xzf` par-dessus, jamais de suppression | `rsync --delete` (mode `rsync`) ou bascule de lien (mode `symlink`) : un fichier retiré du dépôt disparaît du site |
| aucun build | build **optionnel** (`BUILD_CMD`), nul aujourd'hui car `assets/style.css` est versionné ; avec Astro : `npm ci && npm run build` produit `dist/` |
| mot de passe SSH dans `.env` | aucun accès au serveur depuis le poste |
| aucun contrôle, aucun rollback | health check, rollback par re-synchronisation de la release précédente |

Étapes, après l'étape 5 :

1. Si `INSTALL_CMD` est défini (ex. `composer install --no-dev` dans `public/` pour PHPMailer après Astro), l'exécuter ; si `BUILD_CMD` est défini et `build = remote`, l'exécuter avec `NODE_BIN` (bloquant) ; si `build = local`, voir §5.
2. Vérifier que `PUBLIC_SUBDIR` contient `index.html`.
3. Fichiers du serveur : en mode `symlink`, créer dans la release les liens de `SHARED_LINKS` (ex. `galleries`) ; en mode `rsync`, s'assurer que `SYNC_PROTECT` couvre `galleries/`, les PDF, `.well-known/`, `cgi-bin/` et la config de contact.
4. **Publication** :
   - mode `symlink` : `current.new -> releases/<sha>/<PUBLIC_SUBDIR>`, puis `mv -Tf` ;
   - mode `rsync` : `rsync -a --delete-after --exclude-from=<SYNC_EXCLUDES> --filter='P <chemin protégé>'` de `releases/<sha>/<PUBLIC_SUBDIR>/` vers `DOCROOT/`. Avant une première exécution : `rsync -n` (essai à blanc) pour relire la liste des suppressions.
5. `POST_SWITCH_CMD` : vide pour un site Apache. Si la production est aujourd'hui servie par Node/Passenger (§1.2), il faut `INSTALL_CMD="npm ci --omit=dev"` et `touch tmp/restart.txt` ; ce n'est qu'un palier jusqu'à la migration Astro (qui supprime `server.js`).
6. Health check : `HEALTH_URL` (`/`) avec texte attendu ; en option, un second contrôle de `/pages/photos.html` et de `/gallery-manifest.json`.
7. **Rollback** : en mode `symlink`, repointage ; en mode `rsync`, nouvelle synchronisation depuis `releases/<sha précédente>/` (conservée par `KEEP_RELEASES`). Les releases du site statique sont petites (les photos n'y sont pas), donc 5 releases suffisent sans souci d'espace.
8. Pas de base de données : étapes de sauvegarde, migrations et cache **ignorées** (`DB_ENABLED=no`).

Particularité des galeries : le manifeste actuel `gallery-manifest.json` est versionné ; la spécification Astro prévoit de le **générer sur le serveur** à partir de `galleries/` (script `generate-gallery-manifest.mjs`, variable `GALLERIES_PATH`). Ce sera une `PRE_BUILD_CMD` du projet `dawn-public` (à ajouter à la liste du §4 à ce moment-là) : le service reste générique.

Staging du site statique : **à décider** (§11). Si oui, il partage le même `GALLERIES_PATH` en lecture, avec un docroot et un sous-domaine distincts.

## 7. Poste de Damien : `trigger.sh` et `make`

Le script de déclenchement vit dans `dawn-deploy/bin/trigger.sh`. Les projets n'ont qu'un `Makefile` de quelques lignes. Le jeton n'est dans aucun dépôt :

- URL et secret dans `~/.config/dawn-deploy/env` (`chmod 600`, hors des dépôts) : `DEPLOY_URL=https://deploy.dawn-gn.com/webhook.php`, `DEPLOY_SECRET=…`.
- `trigger.sh --project <p> --target <t> [--sha <sha>] [--build remote|local] [--rollback] [--status]`.
- Contrôles avant l'envoi : arbre propre, `HEAD` (ou la SHA donnée) **poussé** sur GitHub, SHA de 40 caractères ; pour `production`, rappel de la SHA actuellement déployée en staging. Il signe, envoie, interroge `status` toutes les 5 secondes, affiche la fin du journal, sort en erreur si l'état n'est pas `success`.

Dans `dawn-gn/Makefile` :

```make
PROJECT ?= dawn-gn
DEPLOY_DIR ?= ../dawn-deploy
BUILD ?=

trigger-staging:
	$(DEPLOY_DIR)/bin/trigger.sh --project $(PROJECT) --target staging $(if $(BUILD),--build $(BUILD))

trigger-production:
	$(DEPLOY_DIR)/bin/trigger.sh --project $(PROJECT) --target production $(if $(BUILD),--build $(BUILD))
```

Dans `dawn-gn_public`, un `Makefile` identique avec `PROJECT ?= dawn-public`, qui remplace le script npm `deploy` (`bash ./deploy.sh`). `make trigger-staging PROJECT=dawn-public` n'est autorisé qu'une fois la cible créée. `deploy.sh` est supprimé après le premier déploiement réussi par le nouveau service, et le mot de passe `DEPLOY_PASSWORD` du `.env` est **changé** (il a circulé dans un script `sshpass`).

## 8. Checklist o2switch à vérifier avant d'écrire le moindre script

À noter dans `dawn-deploy/docs/O2SWITCH.md` :

- [ ] PHP 8.4 sélectionné dans cPanel (MultiPHP Manager) pour le site **et** disponible en CLI (`php -v` en SSH, chemin `/opt/alt/php84/usr/bin/php` à confirmer, sinon `PHP_BIN`).
- [ ] Extensions PHP requises par Symfony et Doctrine présentes (`pdo_mysql`, `intl`, `mbstring`, `xml`, `ctype`, `iconv`).
- [ ] Composer 2 disponible en SSH (sinon installation dans `~/bin`).
- [ ] Node via « Setup Node.js App » / CloudLinux selector : version 20 ou 22, `npm` accessible au processus lancé par Apache (pas seulement en SSH).
- [ ] `rsync`, `curl`, `tar`, `jq`, `mysqldump` installés ; `gh` installé **sur le poste** pour le build local.
- [ ] `proc_open`, `exec`, `shell_exec` **non désactivés** dans `disable_functions` pour le sous-domaine du webhook.
- [ ] Limites de mémoire et de temps (LVE/CloudLinux) suffisantes pour `npm ci` et le build Encore ; mesurer un build réel.
- [ ] Accès à l'API GitHub sortant depuis le serveur (`api.github.com`, `codeload.github.com`, téléchargement d'assets de release).
- [ ] Le jeton fine-grained (Contents : lecture seule) télécharge bien un asset de release d'un dépôt privé.
- [ ] cPanel permet de pointer le docroot de chaque domaine sur `~/dawn/<target>/current/app/public` et Apache suit les liens symboliques (`FollowSymLinks`).
- [ ] Docroot actuel du site statique de production : `public_html` ? (si oui, mode `rsync`, un docroot principal ne peut pas devenir un lien).
- [ ] `https://www.dawn-gn.com/.git/config` et `/deploy.sh` inaccessibles (sinon corriger tout de suite, indépendamment du déploiement).
- [ ] Bases de données de staging et de production distinctes, utilisateur MySQL avec droit de dump et de migration.
- [ ] Cron cPanel éventuel : purge des sauvegardes et des journaux, rappel du `status`.
- [ ] IP des runners GitHub bloquées : on le suppose comme sur bar-traders, déclenchement manuel depuis le poste.
- [ ] Sous-domaine `deploy.dawn-gn.com` en HTTPS (AutoSSL) et accessible depuis le poste.

## 9. Sécurité

- Aucun secret dans `dawn-gn`, `dawn-gn_public` ni `dawn-deploy` : `config.env`, `projects.d/*.env` (hors `*.example.env`), jetons et sauvegardes sont gitignorés ; les `.example.env` ne contiennent que des noms de variables. Sur le poste, secret et URL sont dans `~/.config/dawn-deploy/env`, hors dépôts.
- Secrets sur le serveur : `config.env` et `projects.d/*.env` en `chmod 600`, propriétaire le compte cPanel ; `shared/.env.local` en `600` ; sauvegardes en `600`, dossier en `700`.
- `.htaccess` du dossier de déploiement : `Require all denied` pour tout, sauf `webhook.php` dans `public/`.
- Journaux : ni jeton, ni signature, ni en-têtes, ni sorties de `env`. Masquer toute ligne contenant `PAT`, `SECRET`, `TOKEN`, `PASSWORD`.
- **Un seul secret HMAC**, partagé entre le poste de Damien et le serveur. Rotation du secret et du jeton GitHub tous les 90 jours et à chaque départ d'une personne qui les connaît. Le secret est partagé via un gestionnaire de mots de passe, jamais par mail ni chat.
- **Si quelqu'un d'autre doit déclencher plus tard** : ne pas lui donner le secret de Damien. Évolution prévue, sans changer le contrat : un secret par personne, identifié par un en-tête `X-Deploy-Key-Id`, avec pour chaque clé les couples projet/cible autorisés (par exemple staging seulement), dans `config.env`. Révoquer une personne = supprimer sa ligne. Tant que Damien est seul, un secret unique suffit.
- Révocation : retirer le jeton GitHub (Settings → Developer settings), changer `DEPLOY_SECRET` dans `config.env`, vider le fichier des signatures vues, désactiver le sous-domaine en cas de doute. Procédure écrite dans `dawn-deploy/docs/SECURITE.md`.
- Le build local ne donne aucun accès en écriture au serveur : un asset de release falsifié est rejeté par la comparaison SHA-256 avec la valeur signée.
- Données personnelles de joueurs (identité, inscriptions, paiements HelloAsso) : sauvegardes en `600` hors docroot, rétention limitée (10 sauvegardes, 30 jours), jamais copiées sur un poste ni dans un dépôt, restauration en staging seulement avec données anonymisées.
- Le webhook ne déploie que des SHA des dépôts configurés (tarball tiré par SHA via l'API, pas d'URL fournie par l'appelant).
- Journal d'audit : qui (IP), quand, action, projet, cible, SHA, résultat.

### Rollback et base de données

- `action: rollback` repointe `current` vers la release précédente (ou la SHA demandée si elle existe encore) ou, en mode `rsync`, resynchronise la release précédente ; puis health check et vidage d'OPcache.
- Pas de retour automatique de la base : les migrations Doctrine ne sont pas toutes réversibles. La restauration reste **manuelle**, documentée dans `dawn-deploy/docs/RESTAURATION.md` (`gunzip -c <sauvegarde> | mysql ...`), et seulement si une migration a modifié des données de façon incompatible. Pas de page de maintenance : on s'en passe, car la règle de conception ci-dessous évite d'en avoir besoin.
- Règle : chaque migration reste compatible avec la release précédente (ajouter avant de supprimer, en deux déploiements), pour que le rollback de code seul suffise.

## 10. Plan par étapes

### A. Préparation

- [x] Décisions prises : domaine `deploy.dawn-gn.com`, rétention 10 sauvegardes et 30 jours, build `remote` par défaut avec option `local`, pas de maintenance, Damien seul déclencheur, service partagé pour `dawn-gn` et `dawn-public`.
- [ ] Répondre aux questions ouvertes (§11).
- [ ] Parcourir la checklist o2switch (§8) en SSH et noter les valeurs (chemins PHP/Node, limites).
- [ ] Décider du versionnement de `app/composer.lock` et `app/symfony.lock` : ils sont suivis par git mais en `skip-worktree` et périmés. Il faut les mettre à jour (`composer update` validé par les tests), puis les commiter et retirer `skip-worktree` et la règle `*.lock` du `.gitignore`. Indispensable pour un build reproductible avec `composer install`.

### B. Dépôt `dawn-deploy`

- [ ] Créer le dépôt `dawn-deploy` (privé), avec README, `docs/`, `.gitignore` (`config.env`, `projects.d/*.env` sauf `*.example.env`, `logs/`, `state/`, `locks/`).
- [ ] Écrire `public/webhook.php` (contrat §3 : HMAC + horodatage, rejeu, liste blanche projet/cible/action, limite de débit, 202 asynchrone, `status`).
- [ ] Écrire `bin/pull-deploy.sh` et `lib/` (étapes communes §6, pipeline `symfony` §6.1, pipeline `static` §6.2, rollback, build local §5).
- [ ] Écrire `bin/trigger.sh` (§7) et `bin/install-on-server.sh`.
- [ ] Écrire `config.example.env` (`GITHUB_PAT`, `DEPLOY_SECRET`, `ALLOWED_PROJECTS`) et les modèles `projects.d/<project>.<target>.example.env` (clés du §4).
- [ ] Écrire `docs/` : installation, ajout d'un projet, RESTAURATION, SECURITE, O2SWITCH.

### C. Déclencheurs dans les projets

- [ ] `dawn-gn` : `make trigger-staging` et `make trigger-production` (§7, `PROJECT` en variable), `make help` à jour.
- [ ] `dawn-gn_public` : `Makefile` identique avec `PROJECT ?= dawn-public`, script npm `deploy` pointé vers `make trigger-production`.
- [ ] Documenter `~/.config/dawn-deploy/env` (aucun secret dans les dépôts).

### D. Staging

Création de l'environnement (cPanel), pour **`dawn-gn`** :

- [ ] Créer le sous-domaine de staging de `dawn-gn` (nom à fixer, §11), docroot `~/dawn/staging/current/app/public`, AutoSSL actif.
- [ ] Créer la base MySQL de staging, un utilisateur dédié (droits sur cette seule base : accès complet pour migrer, dump compris), noter le nom dans `projects.d/dawn-gn.staging.env`.
- [ ] Créer `~/dawn/staging/shared/.env.local` de staging (`chmod 600`) : `APP_ENV=prod`, `APP_SECRET` **différent** de la production, `DATABASE_URL` de staging, clés HelloAsso **sandbox**, `MAILER_DSN` neutre (`null://null` ou boîte de test) pour ne jamais écrire à de vrais joueurs.
- [ ] Protéger le staging : authentification HTTP (cPanel « Protection par mot de passe des répertoires ») et `noindex` (`X-Robots-Tag` ou `robots.txt`).
- [ ] Alimenter la base de staging : jeu de données **anonymisé** ou fixtures, jamais un export brut de la production.
- [ ] Créer `projects.d/dawn-gn.staging.env` à partir du modèle (`REQUIRE_STAGING_FIRST` sans objet, `HEALTH_URL` du staging).

Pour **`dawn-public`** (si un staging est décidé, §11) :

- [ ] Créer le sous-domaine de staging du site statique, docroot `~/dawn-public/staging/current`, AutoSSL, protection HTTP et `noindex`.
- [ ] Créer `projects.d/dawn-public.staging.env` ; `SHARED_LINKS` vers les galeries partagées en **lecture**, sans duplication des 29 Go.

Service de déploiement :

- [ ] Créer le sous-domaine `deploy.dawn-gn.com` (cPanel), docroot `~/deploy/public`, AutoSSL.
- [ ] Installer `dawn-deploy` sur le serveur et renseigner `config.env`, `projects.d/`.

Tests (staging) :

- [ ] Premier déploiement staging de `dawn-gn`, vérifier l'application dans le navigateur (checklist `docs/TESTS_MANUELS.md`).
- [ ] Test : projet ou cible inconnus (refusés), projet avec chemin piégé (`../`) refusé.
- [ ] Test : SHA invalide (refusée, 400).
- [ ] Test : rejeu (même requête après la fenêtre, et immédiatement : refusés).
- [ ] Test : signature fausse et horodatage hors tolérance (refusés, limite de débit).
- [ ] Test : déploiement nominal, idempotence (même SHA : pas de rebuild).
- [ ] Test : échec du build (état `failed`, `current` inchangé).
- [ ] Test : build local (artefact valide, puis artefact altéré : empreinte refusée, `current` inchangé).
- [ ] Test : échec du health check (rollback automatique, état `rolled_back`).
- [ ] Test : rollback manuel (`action: rollback`).
- [ ] Test : verrou (deux déploiements simultanés d'un même projet et d'une même cible, le second est refusé ; deux projets différents en parallèle : acceptés).
- [ ] Test : rétention des sauvegardes (11e sauvegarde supprime la plus ancienne ; sauvegarde de plus de 30 jours supprimée ; la plus récente jamais).
- [ ] Mesurer durée et mémoire du build sur o2switch.
- [ ] Site statique : essai à blanc `rsync -n` (liste des suppressions relue), puis déploiement de `dawn-public` (en staging si décidé, sinon directement en production après relecture), `galleries/` et PDF intacts, `.git` absent du docroot.

### E. Production

- [ ] Sauvegarde manuelle de la base de production avant la première utilisation (copie hors serveur sécurisée).
- [ ] Définir `TRUSTED_PROXIES` dans l'environnement de production (selon le proxy o2switch).
- [ ] Placer `shared/.env.local` de production (secrets HelloAsso, base, `APP_SECRET`, mailer) sur le serveur.
- [ ] Créer `projects.d/dawn-gn.production.env` et `projects.d/dawn-public.production.env`.
- [ ] Installer en production, pointer le docroot de `dawn-gn` sur `current/app/public`.
- [ ] Premier déploiement production de `dawn-gn` : la migration `Version20261027160000` s'exécute, après la sauvegarde automatique ; vérifier le résultat.
- [ ] Vérifier le webhook HelloAsso et la connexion après bascule.
- [ ] Premier déploiement production de `dawn-public` ; vérifier `/`, `/pages/photos.html` (galerie), le formulaire de contact (mode Node ou PHP selon §1.2).
- [ ] Purger les anciens journaux de production contenant des jetons de réinitialisation de mot de passe.

### F. Nettoyage

- [ ] Retirer `production_deploy.sh` et `production_deploy_rollback.sh` de `dawn-gn` (après un premier déploiement production réussi).
- [ ] Retirer `deploy.sh` de `dawn-gn_public`, et **changer le mot de passe** de l'accès SSH/FTP qu'il utilisait.
- [ ] Mettre à jour les `README.md` et `docs/` des deux projets (`make trigger-*`), et remplacer, dans la spécification Astro de `dawn-gn_public`, le `webhook.php` propre au projet par ce service partagé.
- [ ] Planifier la rotation du secret et du jeton (rappel à 90 jours).

## 11. Questions ouvertes

1. **Staging du site statique** (`dawn-public`) : oui ou non ? Si oui, quel sous-domaine ? Sinon, la production du site statique se déploie sans passage par un staging, avec `REQUIRE_STAGING_FIRST=no` et l'essai à blanc `rsync -n`.
2. **Noms exacts des sous-domaines de staging** : pour `dawn-gn` (application Symfony) et pour `dawn-public` (site statique), par exemple `staging.<…>.dawn-gn.com`. Et quel est le domaine de production de l'application Symfony (le site statique est `www.dawn-gn.com`) ?
3. Questions soulevées par l'examen de `dawn-gn_public`, à confirmer pour fixer `DOCROOT_MODE` et le pipeline : la production statique est-elle servie par **Apache seul** ou par **Node/Passenger** (`server.js`, `/api/contact`) ? Son docroot est-il `public_html` ?
4. `REQUIRE_STAGING_FIRST=yes` pour `dawn-gn` : d'accord pour refuser une mise en production d'une SHA jamais passée en staging ?
