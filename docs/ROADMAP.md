# Roadmap Dawn GN

Établie à partir de [l'audit](AUDIT.md) du 27/10/2026. Les durées sont des estimations à affiner. Chaque phase se termine par une branche relue puis déployée avant de passer à la suivante.

## Phase 0 : remise à niveau du dépôt (0,5 jour)

- [ ] Commiter ou stasher les 16 fichiers modifiés (commit WIP sur une branche dédiée).
- [ ] `git pull --rebase` pour rattraper les 6 commits de retard sur `origin/init_symfony`.
- [ ] Installer les extensions PHP manquantes (`xml`, `dom`, `gd`) pour pouvoir lancer `phpunit`.
- [ ] Lancer la suite de tests existante et noter l'état de départ.

## Phase 0 bis : passage à PHP 8.4 (priorité haute, 1 à 2 jours)

Suite à la faille PHP, la montée en PHP 8.4 est décidée. Elle passe avant les autres chantiers de dépendances.

- [ ] Docker : passer `docker/php/Dockerfile` de `php:8.2-apache` à `php:8.4-apache`, et vérifier les extensions (`pdo_mysql`, `intl`, `zip`, `gd`, Xdebug compatible 8.4).
- [ ] `composer.json` : fixer `"php": ">=8.4"` (ou `^8.4`) et `config.platform.php`, puis `composer update` pour obtenir des versions compatibles.
- [ ] Vérifier la compatibilité de Symfony 7.2 et des bundles avec PHP 8.4. Les versions actuelles peuvent émettre des dépréciations, ce qui renforce l'intérêt du passage à Symfony 7.4 LTS (phase 7).
- [ ] Corriger les dépréciations propres à PHP 8.4, en particulier les paramètres typés implicitement nullables (`Type $x = null` devient `?Type $x = null`).
- [ ] Lancer les tests et parcourir les logs de dépréciation en dev.
- [ ] Mettre à jour l'hébergement de production (version PHP du serveur, modules) et le script de déploiement avant de déployer le code.
- [ ] Environnement de dev local (`docker/docker-compose.yml`, services web, db MySQL 8.0, adminer, mailhog) : reconstruire l'image web en PHP 8.4 (`docker compose build --no-cache`) et vérifier que `make up`, `make install` et `make migrate` fonctionnent.
- [ ] Ajouter la cible `bash` au `Makefile` (`docker compose exec web bash`), citée dans le README mais absente, et l'inscrire dans `.PHONY` et `make help`.
- [ ] Confirmer le correctif de la faille visé (version de PHP corrigée, exemple 8.4.x) et vérifier la version installée en prod.

## Phase 1 : correctifs de sécurité urgents (1 à 2 jours)

- [ ] Retirer les `|raw` sur `character.name`, `character.background` et `user.fullName` (templates `orga/*`, `character/*`, `partials/_navbar`).
- [ ] Corriger le breadcrumb d'`OrgaController::editCharacter` (plus de HTML concaténé).
- [ ] Assainir `background` à l'écriture avec `symfony/html-sanitizer`.
- [ ] Remplacer les `innerHTML` des JS inline par `textContent` ou un rendu sûr (7 occurrences).
- [ ] Webhook HelloAsso : configurer `trusted_proxies`, vérifier montant et état via l'API HelloAsso, rendre le traitement idempotent, ne plus logger le payload complet.
- [ ] Ne plus renvoyer `$e->getMessage()` dans les réponses JSON.
- [ ] Tests de non-régression sur la XSS et sur le webhook.

## Phase 2 : dépendances à jour (1 à 2 jours)

- [ ] `composer update` pour `twig/twig` (>= 3.26), `symfony/cache`, `symfony/dom-crawler`, `symfony/expression-language`, `phpunit`.
- [ ] `npm audit fix` (dont `sweetalert2`).
- [ ] Figer la version de `composer` dans le Dockerfile (l'alignement sur PHP 8.4 est traité en phase 0 bis).
- [ ] Vérifier que `composer audit` et `npm audit` ne remontent plus rien de haute gravité.

## Phase 3 : CI et filet de tests (2 à 3 jours)

- [ ] Workflow CI : `composer install`, `phpunit`, `composer audit`, `phpstan`, `php-cs-fixer`.
- [ ] Cibles `test` et `lint` dans le `Makefile`.
- [ ] `WebTestCase` sur les accès par rôle (Admin, Orga, joueur) pour chaque route sensible, dont `/characters/{id}/check`, `/main` et `/api/classes`.
- [ ] Tests fonctionnels du webhook HelloAsso.
- [ ] Remplacer les `error_log`, `dump` et `dd` par le logger PSR.

## Phase 4 : durcissement de l'API et des comptes (3 à 4 jours)

- [ ] Protection CSRF commune sur les ~35 routes POST `/api/...` (header `X-CSRF-Token` vérifié par un subscriber).
- [ ] DTO avec `Assert` et `MapRequestPayload` pour `createUser`, `updateUser`, `api_contact_player` et les autres endpoints JSON.
- [ ] Liste blanche des rôles acceptés.
- [ ] `ExceptionListener` JSON avec messages d'erreur génériques.
- [ ] Rate-limit et nettoyage du contenu sur `api_contact_player`.
- [ ] `login_throttling` et politique de mot de passe (longueur minimale, `NotCompromisedPassword`) à l'inscription et au changement.
- [ ] Suppression d'utilisateur : méthode DELETE seule, interdiction de se supprimer soi-même, gestion explicite des données liées.
- [ ] Revoir `role_hierarchy` (faire hériter ORGA d'ADMIN si c'est voulu).

## Phase 5 : déploiement fiable (2 à 3 jours)

- [ ] Réécrire `production_deploy.sh` : déploiement par release avec lien symbolique `current`, non interactif, `APP_ENV=prod`.
- [ ] `composer install --no-dev`, `doctrine:migrations:migrate`, `cache:warmup` scriptés.
- [ ] Sauvegarde de la base avant migration, stockée hors `/tmp`.
- [ ] Échec bloquant si `npm run build` échoue.
- [ ] Healthcheck après déploiement et rollback complet (fichiers, `vendor` et base).
- [ ] Image Docker de production séparée, basée sur PHP 8.4 (sans Xdebug, sans Adminer ni MySQL exposés).

## Phase 6 : performance et architecture (3 à 5 jours)

- [ ] Mesurer avec le profiler les listes `/orga/characters` et `/orga/players`, puis corriger les N+1 avec jointures et `addSelect`, et ajouter la pagination.
- [ ] Ajouter des `#[ORM\Index]` sur `character.user_id`, `character.status`, `registration.event`, `user.email` (via migration).
- [ ] Mettre en cache les listes de référence (skills, gear, assets).
- [ ] Sortir la logique métier de `CharacterController`, `OrgaController` et `AdminController` vers des services.
- [ ] Découper `Character`, `User` et `CharacterService` si les responsabilités le permettent.
- [ ] Supprimer `src/Form`, `src/Doctrine` s'ils restent vides, et `templates/html.sample/`.
- [ ] Utiliser `Symfony\Component\Routing\Attribute\Route`.

## Phase 7 : montée de version (3 à 5 jours)

- [ ] Passer Symfony 7.2 en 7.4 LTS (changelog des dépréciations, tests verts avant et après), en vérifiant la compatibilité PHP 8.4.
- [ ] Planifier `doctrine/orm` 3.x et `doctrine-bundle` 3.x, puis `phpunit` 10+, dans des branches séparées.

## Phase 8 : front et accessibilité (en continu)

- [ ] Choisir un seul pipeline d'assets (Webpack Encore ou AssetMapper) et supprimer l'autre.
- [ ] Faire entrer les modifications manuelles du CSS « soft-ui-dashboard » dans la configuration Tailwind.
- [ ] Déplacer le JS inline vers des contrôleurs Stimulus.
- [ ] Passe d'accessibilité : textes `alt`, attributs `aria-`, navigation clavier des formulaires et modales, contrastes.
- [ ] Harmoniser le branding (« Dawn 38 », « Dawn 37 » vers « Dawn »).

## Ordre conseillé

Phase 0, puis 0 bis (PHP 8.4, à cause de la faille PHP), puis 1 et 2 en priorité (risques de sécurité), 3 avant toute grosse refonte, puis 4 et 5. Les phases 6 à 8 peuvent se faire en parallèle une fois la CI en place.
