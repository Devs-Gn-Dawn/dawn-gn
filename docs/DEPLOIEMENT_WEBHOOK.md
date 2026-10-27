# Phase 5 : déploiement par webhook (pull) sur o2switch

Plan, rien n'est encore implémenté. Il remplace `production_deploy.sh` et `production_deploy_rollback.sh`.

Décisions :

- Hébergement : mutualisé o2switch (cPanel, CloudLinux).
- Le serveur **tire** la version à déployer (pull) quand on appelle un webservice. Plus de connexion SSH ni de push depuis le poste.
- Le service de déploiement vit **hors du dépôt Dawn**, dans son propre dépôt `dawn-deploy` (aucun secret dedans).
- Modèle de référence : le déploiement pull de « bar les traders » (`docs/DEPLOY-PULL.md`, `scripts/o2switch/webhook.php`, `pull-deploy.sh`, `scripts/trigger-deploy.sh`). On reprend la structure, on durcit l'authentification et on adapte le pipeline à Symfony.

## 1. Constat du script actuel

`production_deploy.sh` :

- clone la branche `init_symfony` de GitHub sur le serveur, sans SHA précise : on ne sait pas ce qui part en production ;
- sauvegarde dans `/tmp` (effacé au redémarrage, lisible par d'autres comptes) ;
- demande une confirmation avec `read -p` : impossible à appeler par un service ;
- recopie `src`, `templates`, `public`, `assets`, `config` à la main ;
- n'exécute **aucune migration** Doctrine ;
- ne sauvegarde **pas la base** ;
- ne lance pas `composer install --no-dev` ;
- ne fait pas de health check, et le rollback ne restaure ni `vendor` ni la base ;
- exige une connexion au serveur, ce qui est le problème de départ.

On le remplace par un déploiement par release, non interactif, reproductible (SHA exacte) et réversible.

## 2. Architecture

```
GitHub (dépôt privé dawn-gn)
   ^  tarball de la SHA (jeton lecture seule)
   |
o2switch ── deploy.<domaine>/            sous-domaine séparé, HTTPS, hors docroot Symfony
   └─ ~/deploy/                          (dépôt dawn-deploy installé ici)
        ├─ webhook.php                   point d'entrée HTTPS signé
        ├─ pull-deploy.sh                pipeline
        ├─ config.env                    secrets serveur, chmod 600
        ├─ .htaccess                     bloque tout sauf webhook.php
        ├─ logs/                         un journal par déploiement (sans secrets)
        └─ state-<target>.json           SHA déployée, date, statut
   ~/dawn/<target>/
        ├─ releases/<sha>/               une release par SHA
        ├─ current -> releases/<sha>     lien symbolique, bascule atomique
        ├─ shared/                       var/, .env.local (ou .env prod), uploads éventuels
        └─ backups/                      mysqldump horodatés
```

Règles :

- le sous-domaine `deploy.` est distinct du site ; son docroot ne contient que `webhook.php` (les scripts, `config.env`, `logs/` sont hors docroot ou bloqués par `.htaccess`) ;
- le docroot du site (cPanel) pointe sur `~/dawn/<target>/current/app/public` (l'application Symfony est dans `app/` dans le dépôt) ;
- sources et builds restent hors de tout docroot ;
- HTTPS obligatoire (AutoSSL cPanel), refus du HTTP.

Poste de l'équipe : `make trigger-staging` / `make trigger-production` dans `dawn-gn` envoient la SHA de `HEAD`. Le jeton est dans `.env.deploy`, ignoré par git. GitHub Actions n'appelle **pas** le webhook (IP des runners bloquées chez o2switch, constat sur bar-traders).

## 3. Contrat du webhook

`POST https://deploy.<domaine>/webhook.php`, `Content-Type: application/json`.

```json
{"action": "deploy", "target": "staging", "sha": "<40 caractères hexadécimaux>"}
```

| Champ | Valeurs acceptées |
|-------|-------------------|
| `action` | `deploy`, `rollback`, `status` (liste blanche) |
| `target` | `staging`, `production` (liste blanche) |
| `sha` | 40 hex, obligatoire pour `deploy` ; pour `rollback`, SHA d'une release existante ou absente (= précédente) |

Authentification, à la place du Bearer statique de bar-traders :

- en-têtes `X-Deploy-Timestamp` (secondes Unix) et `X-Deploy-Signature: sha256=<hex>` ;
- signature = `HMAC-SHA256(secret, timestamp + "." + corps brut)` ;
- le serveur recalcule et compare avec `hash_equals` ;
- horodatage refusé au-delà de ±5 minutes (anti-rejeu) ; en plus, on mémorise les signatures vues pendant cette fenêtre (fichier dans `state/`) pour refuser un rejeu immédiat ;
- le secret ne circule jamais : un `curl` espionné ne permet pas de rejouer plus tard.

Autres garde-fous :

- méthode POST uniquement (405 sinon) ;
- corps limité à 4 Ko (413 sinon), JSON strict, champs inconnus refusés ;
- limite de débit : ex. 10 requêtes par minute et par IP, 5 échecs d'authentification par IP puis blocage 15 minutes (compteurs en fichier) ;
- messages d'erreur génériques (pas d'indice sur ce qui a échoué dans l'authentification) ;
- **réponse asynchrone** : le webhook valide, lance `pull-deploy.sh` en arrière-plan (`proc_open` détaché, `nohup`) et répond `202 {"ok":true,"id":"<id>"}` ; pas de requête HTTP de 15 minutes qui expire derrière le proxy ;
- `action: status` renvoie l'état (`running`, `success`, `failed`, `rolled_back`), la SHA, et la fin du journal du déploiement `id` (200 dernières lignes, filtrées) ;
- le poste (`trigger-deploy.sh`) envoie, puis interroge `status` jusqu'à la fin, et sort en erreur si l'état n'est pas `success`.

Jeton GitHub : fine-grained personal access token, limité au seul dépôt `dawn-gn`, permission **Contents : Read-only** uniquement, expiration courte (90 jours). Stocké uniquement dans `config.env` sur le serveur.

## 4. Pipeline `pull-deploy.sh` (adapté Symfony)

Arguments : `--target`, `--sha`, `--id`. Toutes les commandes en `set -euo pipefail`, aucune interaction.

1. Valider cible et SHA, charger `config.env`, vérifier les commandes requises (`curl tar rsync composer jq node npm mysqldump php`).
2. **Verrou par cible** (`mkdir` du dossier `lock`), nettoyé par `trap` ; refus si un déploiement est en cours, et reprise d'un verrou périmé (plus de 30 minutes).
3. **Idempotence** : si `state-<target>.json` contient déjà cette SHA avec `success`, sortir sans rien faire.
4. Télécharger `https://api.github.com/repos/<repo>/tarball/<sha>`, extraire dans `releases/<sha>` (hors docroot).
5. PHP : `composer install --no-dev --optimize-autoloader --no-interaction` dans `app/`, avec la CLI PHP 8.4 (variable `PHP_BIN`, voir §6). Nécessite `composer.lock` versionné (§8).
6. Assets : `npm ci` puis `npm run build` (Encore, webpack épinglé à `~5.104.1`). Le build **bloque** le déploiement s'il échoue ; vérifier ensuite la présence de `public/build/manifest.json`. Node par `NODE_BIN` (CloudLinux Node.js selector, ex. `/opt/alt/alt-nodejs22/root/usr/bin`). Mémoire : `NODE_OPTIONS=--max-old-space-size=1024`, build lancé seul (pas en parallèle d'un autre déploiement) ; si o2switch tue le processus, repli : construire les assets ailleurs et les publier (voir §9).
7. Liens vers le partagé : `var/` et `.env.local` (ou `.env` de prod) pointent vers `shared/`. Les secrets ne sont jamais dans la release.
8. **Sauvegarde de la base** : `mysqldump --single-transaction --routines --no-tablespaces` vers `backups/<target>-<date>-<sha-avant>.sql.gz` (chmod 600, hors docroot), puis rotation : garder les N dernières (N à fixer, proposition 10). Échec de la sauvegarde = arrêt, avant toute migration.
9. `php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration` avec `APP_ENV=prod`, et `doctrine:schema:validate` en information.
10. `APP_ENV=prod APP_DEBUG=0 php bin/console cache:clear` puis `cache:warmup`, dans la release (avant la bascule).
11. **Bascule atomique** : créer `current.new -> releases/<sha>`, puis `mv -Tf current.new current`. Si le PHP-FPM / OPcache de o2switch garde l'ancien code, vider OPcache (ex. `touch` + `opcache_reset` via un script d'admin protégé, à valider en §6).
12. **Health check** : `curl -fsS -o /dev/null -w '%{http_code}'` sur `https://<site>/login`, 200 attendu, 3 essais espacés de 5 secondes. En cas d'échec : **rollback automatique** (repointer `current` vers l'ancienne release), état `rolled_back`, code de sortie non nul.
13. Nettoyage : garder les 5 dernières releases (jamais la courante ni la précédente) et les journaux de 30 jours.
14. Écrire `state-<target>.json` : `{target, sha, previous_sha, deployed_at, status, backup}`, de façon atomique.

Chaque étape écrit une ligne horodatée dans `logs/<id>.log`, sans variable d'environnement ni contenu de `config.env`. `set +x` partout, pas de `bash -x`.

## 5. Rollback

- `action: rollback` repointe `current` vers la release précédente (ou la SHA demandée si la release existe encore), puis refait le health check et vide OPcache.
- Pas de retour automatique de la base : les migrations Doctrine ne sont pas toutes réversibles. La restauration de la base reste **manuelle**, documentée dans `dawn-deploy/docs/RESTAURATION.md` (`gunzip -c <sauvegarde> | mysql ...`, après mise en maintenance du site), et uniquement si la migration a modifié des données de façon incompatible.
- Règle de conception : chaque migration doit rester compatible avec la release précédente (ajouter avant de supprimer, en deux déploiements), pour que le rollback de code seul suffise.

## 6. Contraintes o2switch à vérifier (checklist)

À faire avant d'écrire le moindre script, et à noter dans `dawn-deploy/docs/O2SWITCH.md` :

- [ ] PHP 8.4 sélectionné dans cPanel (MultiPHP Manager) pour le site **et** disponible en CLI (`php -v` en SSH, chemin `/opt/alt/php84/usr/bin/php` à confirmer, sinon `PHP_BIN`).
- [ ] Extensions PHP requises par Symfony et Doctrine présentes (`pdo_mysql`, `intl`, `mbstring`, `xml`, `ctype`, `iconv`).
- [ ] Composer 2 disponible en SSH (sinon installation dans `~/bin`).
- [ ] Node via « Setup Node.js App » / CloudLinux selector : version 20 ou 22, `npm` accessible au processus lancé par Apache (pas seulement en SSH).
- [ ] `rsync`, `curl`, `tar`, `jq`, `mysqldump` installés.
- [ ] `proc_open`, `exec`, `shell_exec` **non désactivés** dans `disable_functions` pour le sous-domaine du webhook.
- [ ] Limites de mémoire et de temps (LVE/CloudLinux) suffisantes pour `npm ci` et le build Encore ; mesurer un build réel.
- [ ] Accès à l'API GitHub sortant depuis le serveur (`api.github.com`, `codeload.github.com`).
- [ ] cPanel permet de pointer le docroot de chaque domaine sur `~/dawn/<target>/current/app/public` (et que le suivi d'un lien symbolique est autorisé par Apache : `FollowSymLinks`).
- [ ] Base de données de staging et de production distinctes, utilisateur MySQL avec droit de dump et de migration.
- [ ] Cron cPanel éventuel : purge des sauvegardes et des journaux, rappel du `status`.
- [ ] IP des runners GitHub bloquées : on le suppose comme sur bar-traders, déclenchement manuel depuis le poste.
- [ ] Sous-domaine `deploy.` en HTTPS (AutoSSL) et accessible depuis le poste.

## 7. Sécurité

- Aucun secret dans `dawn-gn` ni dans `dawn-deploy` : `config.env`, `.env.deploy`, jetons et sauvegardes sont gitignorés ; `config.example.env` ne contient que des noms de variables.
- Secrets sur le serveur : `config.env` en `chmod 600`, propriétaire le compte cPanel ; `shared/.env.local` en `600` ; sauvegardes en `600`, dossier en `700`.
- `.htaccess` du dossier de déploiement : `Require all denied` pour `config.env`, `*.sh`, `logs/`, `state*`, `backups/`, n'autoriser que `webhook.php`.
- Journaux : ni jeton, ni signature, ni en-têtes, ni sorties de `env`. Masquer toute ligne contenant `PAT`, `SECRET`, `TOKEN`, `PASSWORD`.
- Rotation : secret HMAC et jeton GitHub tous les 90 jours et à chaque départ d'une personne qui les connaît. Le secret HMAC est partagé via un gestionnaire de mots de passe, jamais par mail ni chat.
- Révocation : retirer le jeton GitHub (Settings → Developer settings), changer `DEPLOY_SECRET` dans `config.env`, vider le fichier des signatures vues, désactiver le sous-domaine en cas de doute. Procédure écrite dans `dawn-deploy/docs/SECURITE.md`.
- Données personnelles de joueurs (identité, inscriptions, paiements HelloAsso) : sauvegardes chiffrées ou au moins en `600` hors docroot, rétention limitée (RGPD), jamais copiées sur un poste ni dans un dépôt, restauration en staging seulement avec données anonymisées.
- Le webhook ne déploie que des SHA du dépôt configuré (tarball tiré par SHA via l'API, pas d'URL fournie par l'appelant).
- Journal d'audit : qui (IP), quand, action, cible, SHA, résultat.

## 8. Plan par étapes

### A. Préparation

- [ ] Répondre aux questions ouvertes (§9).
- [ ] Parcourir la checklist o2switch (§6) en SSH et noter les valeurs (chemins PHP/Node, limites).
- [ ] Décider du versionnement de `app/composer.lock` et `app/symfony.lock` : ils sont suivis par git mais en `skip-worktree` et périmés. Il faut les mettre à jour (`composer update` validé par les tests), puis les commiter et retirer `skip-worktree` et la règle `*.lock` du `.gitignore`. Indispensable pour un build reproductible avec `composer install`.

### B. Dépôt `dawn-deploy`

- [ ] Créer le dépôt `dawn-deploy` (privé), avec README, `docs/`, `.gitignore` (`config.env`, `logs/`, `state*`).
- [ ] Écrire `webhook.php` (contrat §3 : HMAC + horodatage, rejeu, liste blanche, limite de débit, 202 asynchrone, `status`).
- [ ] Écrire `pull-deploy.sh` (pipeline §4) et `rollback` (§5).
- [ ] Écrire `install-on-server.sh`, `.htaccess`, `config.example.env` (variables : `GITHUB_PAT`, `GITHUB_REPO`, `DEPLOY_SECRET`, `NODE_BIN`, `PHP_BIN`, `STAGING_ROOT`, `PROD_ROOT`, `STAGING_URL`, `PROD_URL`, `DB_*` par cible, `KEEP_BACKUPS`, `KEEP_RELEASES`).
- [ ] Écrire `docs/` : installation, RESTAURATION, SECURITE, O2SWITCH.

### C. Déclencheur dans `dawn-gn`

- [ ] Ajouter `scripts/trigger-deploy.sh` (signature HMAC, envoi, sondage de `status`).
- [ ] Ajouter `make trigger-staging` et `make trigger-production` (SHA de `HEAD`, refus si l'arbre n'est pas poussé), et `.env.deploy` dans `.gitignore`.

### D. Staging

- [ ] Installer `dawn-deploy` sur le serveur (staging) et renseigner `config.env`.
- [ ] Premier déploiement staging, vérifier l'application dans le navigateur (checklist `docs/TESTS_MANUELS.md`).
- [ ] Test : SHA invalide (refusée, 400).
- [ ] Test : rejeu (même requête après la fenêtre, et immédiatement : refusés).
- [ ] Test : signature fausse et horodatage hors tolérance (refusés, limite de débit).
- [ ] Test : déploiement nominal, idempotence (même SHA : pas de rebuild).
- [ ] Test : échec du build (état `failed`, `current` inchangé).
- [ ] Test : échec du health check (rollback automatique, état `rolled_back`).
- [ ] Test : rollback manuel (`action: rollback`).
- [ ] Test : verrou (deux déploiements simultanés, le second est refusé).
- [ ] Mesurer durée et mémoire du build sur o2switch.

### E. Production

- [ ] Sauvegarde manuelle de la base de production avant la première utilisation (copie hors serveur sécurisée).
- [ ] Définir `TRUSTED_PROXIES` dans l'environnement de production (selon le proxy o2switch).
- [ ] Placer `shared/.env.local` de production (secrets HelloAsso, base, `APP_SECRET`, mailer) sur le serveur.
- [ ] Installer en production, pointer le docroot sur `current/app/public`.
- [ ] Premier déploiement production : la migration `Version20261027160000` s'exécute, après la sauvegarde automatique ; vérifier le résultat.
- [ ] Vérifier le webhook HelloAsso et la connexion après bascule.
- [ ] Purger les anciens journaux de production contenant des jetons de réinitialisation de mot de passe.

### F. Nettoyage

- [ ] Retirer `production_deploy.sh` et `production_deploy_rollback.sh` de `dawn-gn` (après un premier déploiement production réussi).
- [ ] Mettre à jour `README.md` et `docs/` avec la nouvelle procédure (`make trigger-*`).
- [ ] Planifier la rotation des jetons (rappel à 90 jours).

## 9. Questions ouvertes

1. Un environnement de **staging** existe-t-il (sous-domaine, base séparée) ? Sinon, on en crée un : déployer d'abord en staging est la valeur principale du système.
2. Quel **domaine** pour le webhook (`deploy.<domaine>`) ?
3. **Rétention** des sauvegardes de base : proposition 10 sauvegardes, 30 jours maximum (RGPD).
4. Le build Encore passe-t-il en mémoire sur o2switch ? Sinon, repli : construire `public/build` sur le poste ou en CI et le publier comme artefact de release (GitHub Release, tirée par le serveur avec le même jeton).
5. Faut-il une page de **maintenance** pendant les migrations lourdes ? Probablement pas pour l'instant (migrations courtes).
6. Qui a le droit de déclencher la production (partage du secret HMAC) ?
