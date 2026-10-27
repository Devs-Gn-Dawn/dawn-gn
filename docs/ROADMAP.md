# Roadmap Dawn GN

Établie à partir de [l'audit](AUDIT.md) du 27/10/2026. Les durées sont des estimations à affiner. Chaque phase se termine par une branche relue puis déployée avant de passer à la suivante.

## Phase 0 : remise à niveau du dépôt (0,5 jour)

- [ ] Commiter ou stasher les 16 fichiers modifiés (commit WIP sur une branche dédiée).
- [ ] `git pull --rebase` pour rattraper les 6 commits de retard sur `origin/init_symfony`.
- [ ] Installer les extensions PHP manquantes (`xml`, `dom`, `gd`) pour pouvoir lancer `phpunit`.
- [ ] Lancer la suite de tests existante et noter l'état de départ.

## Phase 0 bis : passage à PHP 8.4 (priorité haute, 1 à 2 jours)

Suite à la faille PHP, la montée en PHP 8.4 est décidée. Elle passe avant les autres chantiers de dépendances.

- [x] Docker : passer `docker/php/Dockerfile` de `php:8.2-apache` à `php:8.4-apache`, et vérifier les extensions (`pdo_mysql`, `intl`, `zip`, `gd`, Xdebug compatible 8.4).
- [x] `composer.json` : fixer `"php": ">=8.4"` (ou `^8.4`) et `config.platform.php`, puis `composer update` pour obtenir des versions compatibles.
- [ ] Vérifier la compatibilité de Symfony 7.2 et des bundles avec PHP 8.4. Les versions actuelles peuvent émettre des dépréciations, ce qui renforce l'intérêt du passage à Symfony 7.4 LTS (phase 7).
- [x] Corriger les dépréciations propres à PHP 8.4, en particulier les paramètres typés implicitement nullables (`Type $x = null` devient `?Type $x = null`).
- [x] Lancer les tests et parcourir les logs de dépréciation en dev.
- [ ] Mettre à jour l'hébergement de production (version PHP du serveur, modules) et le script de déploiement avant de déployer le code.
- [x] Environnement de dev local (`docker/docker-compose.yml`, services web, db MySQL 8.0, adminer, mailhog) : reconstruire l'image web en PHP 8.4 (`docker compose build --no-cache`) et vérifier que `make up`, `make install` et `make migrate` fonctionnent.
- [x] Ajouter la cible `bash` au `Makefile` (`docker compose exec web bash`), citée dans le README mais absente, et l'inscrire dans `.PHONY` et `make help`.
- [ ] Confirmer le correctif de la faille visé (version de PHP corrigée, exemple 8.4.x) et vérifier la version installée en prod.

## Phase 1 : correctifs de sécurité urgents (1 à 2 jours)

Branche `fix/phase1-security` (non poussée, à relire avant fusion).

- [x] Retirer les `|raw` sur `character.name`, `character.background` et `user.fullName` (templates `orga/*`, `character/*`, `partials/_navbar`). Le background passe par le filtre `|sanitize_html`.
- [x] Corriger le breadcrumb d'`OrgaController::editCharacter` (plus de HTML concaténé : libellé et nom fournis séparément, échappés par le template).
- [x] Assainir `background` à l'écriture avec `symfony/html-sanitizer` (sanitizer `app.rich_text`, installé en `^7.4` car les 7.2.x ont des avis de sécurité), et à l'affichage pour les données déjà en base.
- [x] Remplacer les `innerHTML` des JS inline par `textContent` ou un rendu sûr (restent seulement les lectures `quill.root.innerHTML`). Échappement aussi des données injectées dans les modales SweetAlert et dans les chaînes JS (`|e('js')`).
- [x] Webhook HelloAsso : `trusted_proxies` configurable via `TRUSTED_PROXIES` (vide par défaut, documenté dans `.env.dist`), traitement idempotent par billet (y compris au sein d'un même payload), plus de payload complet ni d'e-mail dans les logs.
- [ ] Webhook HelloAsso : vérifier montant et état du paiement via l'API HelloAsso (hors périmètre de cette branche, à faire).
- [ ] Webhook HelloAsso : contrainte d'unicité en base sur `registration.helloasso_ticket` (migration à prévoir après nettoyage des éventuels doublons).
- [ ] Renseigner `TRUSTED_PROXIES` dans le `.env` de production si l'application est derrière un reverse proxy (sinon le filtrage par IP du webhook rejette HelloAsso).
- [x] Ne plus renvoyer `$e->getMessage()` dans les réponses JSON (`UserFacingException` + `JsonErrorResponseTrait`).
- [x] Tests de non-régression sur la XSS et sur le webhook.
- [ ] À exécuter au déploiement : `doctrine:migrations:migrate` (migration de données `Version20261027160000` qui décode les noms de personnages stockés encodés).

## Phase 2 : dépendances à jour (1 à 2 jours)

Branche `chore/phase2-dependencies` (non poussée, à relire avant fusion).

- [x] `composer update` : Symfony 7.2 passe en 7.4 LTS (7.4.17 à 7.4.21 selon les composants), car la branche 7.2 est en fin de vie et ne reçoit plus de correctifs : Composer bloque toute résolution en 7.2.*. `twig/twig` 3.20 vers 3.30, `phpunit` 9.6.22 vers 9.6.38, `doctrine/orm` 2.20.13 (reste en 2.x). `composer audit` : aucun avis de sécurité (39 avis avant).
- [x] `npm audit fix` : 50 vulnérabilités avant, 10 après (dont `sweetalert2` à jour). `webpack` est figé en `~5.104.1`, car 5.105+ casse `copy-files-loader` de Webpack Encore 4.x. `npm run build` passe.
- [x] Figer la version de `composer` dans le Dockerfile (`composer:2.10.3`).
- [x] Dépréciation PHP 8.4 de `ResetPasswordController` (paramètre implicitement nullable).
- [ ] Vérifier que `npm audit` ne remonte plus rien de haute gravité : restent 3 avis hauts, tous dans la chaîne de build de `@symfony/webpack-encore` 4.x (`serialize-javascript`, `webpack-dev-server`, `webpack-dev-middleware`). Ils demandent Encore 6, un changement majeur (conflits de peer dependencies avec webpack-cli 4), à traiter avec le choix du pipeline d'assets en phase 8. Ces paquets ne sont utilisés qu'au build ou en serveur de dev, jamais en production.
- [ ] `quill` 2.0.3 (avis XSS sur l'export HTML) : aucune version corrigée n'est publiée. Le contenu est assaini côté serveur (phase 1) et le code n'utilise pas `getSemanticHTML`.
- [ ] Gérer `composer.lock` et `symfony.lock` : ils sont en `skip-worktree` dans git (index tracké, modifications locales ignorées). Les versions installées ne sont donc pas versionnées. À décider : les commiter pour que la CI (phase 3) et le déploiement installent les mêmes versions.
- [ ] Dépréciation restante : « Passing a boolean as exposeSecurityErrors » (`symfony/security-http` 7.3), émise par le noyau de Symfony pendant les tests du webhook, pas par le code de l'application. À revérifier à la prochaine mise à jour de Symfony.

## Phase 3 : CI et filet de tests (2 à 3 jours)

Branche `chore/phase3-ci-tests` (non poussée, à relire avant fusion).

- [x] Workflow CI (`.github/workflows/ci.yml`) : PHP 8.4, MySQL 8.0, `composer install` (repli sur `composer update` si `composer.lock` est absent ou périmé), `composer audit --abandoned=report`, `lint:yaml`, `lint:twig`, `lint:container`, `phpunit`, `phpstan`, `php-cs-fixer --dry-run` (non bloquant), build des assets, job `npm audit` informatif. Simulé en local sans `app/.env`, mais pas encore exécuté sur GitHub.
- [x] PHPStan niveau 5 (extensions Symfony, Doctrine, PHPUnit) avec baseline (121 erreurs existantes dans `app/phpstan-baseline.neon`).
- [x] Cibles `make test`, `make lint` et `make audit` (base dédiée `app_db_test`, jamais la base de développement).
- [x] `WebTestCase` sur les accès par rôle (anonyme, joueur, orga, admin) pour les routes `/admin*`, `/orga*` et les routes authentifiées, dont `/characters/{id}/check`, `/characters/main` et `/characters/api/classes/{faction}`, et sur l'IDOR (personnages et compte). 255 tests, 581 assertions.
- [x] Remplacer les `error_log`, `dump` et `dd` de `app/src` par le logger PSR (`OrgaController`, `ResetPasswordController`). Le jeton de réinitialisation de mot de passe n'est plus journalisé.
- [x] IDOR corrigé : `AccountController::editRegistration` n'avait aucun contrôle de propriété.
- [ ] Tests fonctionnels du webhook HelloAsso : seuls le filtre d'IP et le JSON invalide sont couverts (`HelloAssoWebhookControllerTest`). Ajouter un test de bout en bout avec IP autorisée et payload valide (création d'inscription, idempotence).
- [ ] Commiter `composer.lock` et `symfony.lock` (voir phase 2) puis retirer le repli `composer update` de la CI.
- [ ] Appliquer le style : lancer `php-cs-fixer fix` (35 fichiers sur 77 à reformater) dans un commit dédié, puis rendre l'étape CI bloquante.
- [ ] Réduire la baseline PHPStan (121 erreurs) puis monter le niveau (6, 7).
- [ ] Les tests créent le schéma depuis les entités (`SchemaTool`), pas depuis les migrations : ajouter une vérification `doctrine:schema:validate` / migrations vides en CI.
- [ ] `User::modeCheckin()` utilise une session PHP native dans l'entité (non testable, contourné par `session.use_cookies=0` dans `phpunit.xml.dist`) : déplacer dans un service avec la session de la requête.
- [x] Anomalies relevées par les tests : corrigées en phase 4 (400 au lieu de 500 sur JSON vide ou invalide, contrôle de propriété sur `available-skills` / `available-gear`). Plus aucun appel à `Request::get()` dans `src`.

## Phase 4 : durcissement de l'API et des comptes (3 à 4 jours)

Branche `chore/phase4-api-hardening` (non poussée, à relire avant fusion).

- [x] Protection CSRF commune sur les routes d'écriture (en-tête `X-CSRF-Token` ou champ `_csrf_token`, vérifié par `ApiCsrfSubscriber`).
- [x] DTO avec `Assert` et `MapRequestPayload` (`src/DTO/Api`) pour `createUser`, `updateUser`, `api_contact_player`, `asset/add` et les autres endpoints JSON principaux.
- [x] Liste blanche des rôles acceptés.
- [x] Réponses JSON d'erreur propres (`ApiPayloadExceptionSubscriber` : 400 / 415, messages génériques, jamais de 500 sur un corps vide ou invalide).
- [x] Rate-limit (`symfony/rate-limiter`) et nettoyage du contenu sur `api_contact_player` et `/api/contact`.
- [x] `login_throttling` (5 tentatives par minute) et politique de mot de passe (12 caractères minimum, `NotCompromisedPassword`, désactivé en test/CI) à l'inscription, au changement et à la réinitialisation.
- [x] Suppression d'utilisateur : DELETE seul, interdiction de se supprimer soi-même, données liées via les cascades Doctrine.
- [x] `role_hierarchy` : ADMIN hérite d'ORGA, ORGA et ADMIN héritent de USER (vérifié : un orga n'obtient aucun droit admin). `User::isOrga()` vaut aussi pour un admin.
- [x] Contrôle de propriété sur `available-skills` / `available-gear`, et IDOR corrigé sur `editGear`, `deleteGear` et `editAsset`.
- [ ] Reste à faire : `updateLoginInfo` ne demande pas le mot de passe actuel.
- [ ] Reste à faire : `registration/edit` laisse l'utilisateur choisir l'événement et le billet.
- [ ] Reste à faire : les endpoints classe / faction / type et `deleteAsset` ne sont pas encore sur des DTO.
- [ ] Reste à faire : la validation du corps passe avant le contrôle de propriété (un non-propriétaire avec un corps invalide reçoit 400 et non 403 / 404).
- [ ] Reste à faire : la route de filtre des utilisateurs accepte un JSON qui n'est pas un objet.
- [ ] Reste à faire : les limiteurs de débit et le throttling de login sont indexés sur l'IP, donc dépendants de `TRUSTED_PROXIES` derrière un reverse proxy. Prévoir un stockage partagé (cache Redis / base) si plusieurs serveurs.
- [ ] Reste à faire : `NotCompromisedPassword` appelle l'API HaveIBeenPwned en production (réseau sortant requis, échec silencieux si elle est injoignable).
- [ ] Reste à faire : `composer.lock` est en `skip-worktree` (voir phase 2) : `symfony/rate-limiter` est déclaré dans `composer.json`, le verrou n'est pas versionné.
- [ ] Reste à faire : `User::modeCheckin()` ouvre une session PHP native (voir phase 3).

## Phase 5 : déploiement fiable par webhook sur o2switch (3 à 4 jours)

Plan détaillé : [`DEPLOIEMENT_WEBHOOK.md`](DEPLOIEMENT_WEBHOOK.md). Un **service unique** `dawn-deploy`, dans un dépôt séparé, déploie `dawn-gn` (Symfony) et `dawn-public` (site statique, dépôt `dawn-gn_public`) : le projet et la cible sont des paramètres du webhook (`{action, project, target, sha}`). Il remplace `production_deploy.sh`, `production_deploy_rollback.sh` et `deploy.sh`. Décisions : webhook `deploy.dawn-gn.com` ; production `https://gestion.dawn-gn.com/` (`dawn-gn`, health check `/login`) et `https://dawn-gn.com/` (`dawn-public`) ; staging `staging-gestion.dawn-gn.com` et `staging.dawn-gn.com` (premier niveau, pour un certificat AutoSSL simple) ; **production refusée si la SHA n'est pas passée en staging** (`REQUIRE_STAGING_FIRST=yes` pour les deux projets, sans contournement par le webhook) ; site statique servi par Apache seul avec son propre docroot (mode `symlink`, `server.js` disparaît avec la réécriture) ; 10 sauvegardes et 30 jours au maximum ; build des assets sur o2switch avec option `local` (asset de release GitHub) ; pas de page de maintenance ; Damien seul déclencheur (un seul secret HMAC).

- [ ] **En priorité, indépendant du plan** : vérifier que `https://dawn-gn.com/.git/config` n'est pas accessible, changer le mot de passe SSH de l'ancien `deploy.sh`, ne réutiliser aucun ancien secret.
- [ ] Répondre aux 3 questions restantes (§11 du plan : mode actuel de la production statique, dossier de sortie du build statique, docroot actuel de `dawn-gn.com`) et vérifier la checklist o2switch (PHP 8.4 CLI et site, Composer, Node, rsync, mysqldump, `proc_open`, mémoire, docroot dédié).
- [ ] Versionner `composer.lock` et `symfony.lock` à jour (retirer `skip-worktree` et la règle `*.lock` du `.gitignore`) pour un build reproductible.
- [ ] Créer le dépôt `dawn-deploy` : `webhook.php` (HMAC SHA-256 avec horodatage anti-rejeu, liste blanche projet/cible/action, limite de débit, réponse 202 et `status`), `pull-deploy.sh`, `trigger.sh`, `install`, `config.example.env`, modèles `projects.d/<project>.<target>.example.env`, docs, aucun secret.
- [ ] Configuration par projet et par cible (`projects.d/`) : dépôt GitHub, chemin des releases et docroot, pipeline (`symfony` ou `static`), build, base (oui/non), health check, rétention.
- [ ] Pipeline `symfony` : verrou par projet et cible, idempotence par SHA, tarball GitHub, `composer install --no-dev --optimize-autoloader`, `npm ci` et build Encore bloquant (ou artefact local), `cache:clear` et `cache:warmup` en `APP_ENV=prod`.
- [ ] Sauvegarde `mysqldump` avant migration (hors `/tmp`, `chmod 600`, 10 sauvegardes et 30 jours maximum), puis `doctrine:migrations:migrate --no-interaction`.
- [ ] Releases `releases/<sha>`, partagés (`var/`, `.env.local`), lien `current` basculé atomiquement, nettoyage des anciennes releases.
- [ ] Pipeline `static` : tarball de la SHA, seulement les fichiers utiles (pas de `.git`, `server.js`, `scss/`…), `galleries/` et PDF conservés sur le serveur, bascule du lien `current` (docroot dédié, Apache seul), dossier de build défini par la réécriture (`dist/` ou équivalent), pas de base.
- [ ] Option de build local : build du poste sur la SHA, asset de release GitHub, empreinte SHA-256 signée dans la requête, vérifiée par le serveur.
- [ ] Contrôle `REQUIRE_STAGING_FIRST` côté serveur (journal des SHA réussies en staging, refus d'une production sans staging, aucun paramètre de contournement).
- [ ] Health check (`https://gestion.dawn-gn.com/login` pour `dawn-gn`, `https://dawn-gn.com/` pour `dawn-public`, identifiants de la protection HTTP en staging) avec rollback automatique ; rollback manuel ; restauration de la base manuelle et documentée.
- [ ] `make trigger-staging` et `make trigger-production` dans `dawn-gn` et dans `dawn-gn_public` (`PROJECT` en variable, secret dans `~/.config/dawn-deploy/env`, hors dépôts).
- [ ] Créer le staging de `dawn-gn` (`staging-gestion.dawn-gn.com` : sous-domaine, base MySQL de staging, `.env.local` de staging, protection HTTP et `noindex`, données anonymisées).
- [ ] Créer le staging du site statique (`staging.dawn-gn.com` : sous-domaine, docroot `~/dawn-public/staging/current`, protection HTTP, `noindex`).
- [ ] Créer `deploy.dawn-gn.com`, installer et tester en staging : projet/cible inconnus, SHA invalide, rejeu, signature fausse, déploiement, échec du build, build local, échec du health check, rollback, verrou, rétention des sauvegardes.
- [ ] Production : sauvegarde préalable de la base, migration `Version20261027160000`, `TRUSTED_PROXIES` défini, docroot de `gestion.dawn-gn.com` sur `current/app/public` ; premier déploiement de `dawn-public` après passage en staging, docroot de `dawn-gn.com` repointé sur `current`.
- [ ] Purger les anciens journaux de production contenant des jetons de réinitialisation de mot de passe.
- [ ] Retirer `production_deploy.sh`, `production_deploy_rollback.sh` et `deploy.sh` après les premiers déploiements de production réussis, et changer le mot de passe SSH qu'utilisait `deploy.sh`.
- [ ] (Plus tard, hors o2switch mutualisé) Image Docker de production séparée, basée sur PHP 8.4 (sans Xdebug, sans Adminer ni MySQL exposés).

## Phase 6 : performance et architecture (3 à 5 jours)

- [ ] Mesurer avec le profiler les listes `/orga/characters` et `/orga/players`, puis corriger les N+1 avec jointures et `addSelect`, et ajouter la pagination.
- [ ] Ajouter des `#[ORM\Index]` sur `character.user_id`, `character.status`, `registration.event`, `user.email` (via migration).
- [ ] Mettre en cache les listes de référence (skills, gear, assets).
- [ ] Sortir la logique métier de `CharacterController`, `OrgaController` et `AdminController` vers des services.
- [ ] Découper `Character`, `User` et `CharacterService` si les responsabilités le permettent.
- [ ] Supprimer `src/Form`, `src/Doctrine` s'ils restent vides, et `templates/html.sample/`.
- [ ] Utiliser `Symfony\Component\Routing\Attribute\Route`.

## Phase 7 : montée de version (3 à 5 jours)

- [x] Passer Symfony 7.2 en 7.4 LTS : fait en phase 2 (tests verts, `lint:container` et `lint:twig` OK, PHP 8.4). Reste à parcourir les dépréciations de 7.3 et 7.4 dans les logs.
- [ ] Planifier `doctrine/orm` 3.x et `doctrine-bundle` 3.x, puis `phpunit` 10+, dans des branches séparées.

## Phase 8 : front et accessibilité (en continu)

- [ ] Choisir un seul pipeline d'assets (Webpack Encore ou AssetMapper) et supprimer l'autre.
- [ ] Faire entrer les modifications manuelles du CSS « soft-ui-dashboard » dans la configuration Tailwind.
- [ ] Déplacer le JS inline vers des contrôleurs Stimulus.
- [ ] Passe d'accessibilité : textes `alt`, attributs `aria-`, navigation clavier des formulaires et modales, contrastes.
- [ ] Harmoniser le branding (« Dawn 38 », « Dawn 37 » vers « Dawn »).

## Ordre conseillé

Phase 0, puis 0 bis (PHP 8.4, à cause de la faille PHP), puis 1 et 2 en priorité (risques de sécurité), 3 avant toute grosse refonte, puis 4 et 5. Les phases 6 à 8 peuvent se faire en parallèle une fois la CI en place.
