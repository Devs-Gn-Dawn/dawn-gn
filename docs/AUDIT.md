# Audit Dawn GN

Audit en lecture seule réalisé le 27/10/2026. Aucun fichier modifié, aucun contenu de `.env` lu. Les tests n'ont pas été lancés (extensions PHP `xml`, `dom` et `gd` manquantes sur la machine d'audit).

## Top 5 des actions à faire en premier

1. Supprimer les `|raw` sur les noms et fonds de personnages (XSS stocké), assainir `background`, corriger le breadcrumb.
2. Sécuriser le webhook HelloAsso : `trusted_proxies`, vérification via l'API, pas de données personnelles dans les logs.
3. `composer update` (twig et autres packages vulnérables), planifier Symfony 7.4 LTS, `npm audit fix`.
4. Mettre en place une CI (tests, `composer audit`, `phpstan`) et des tests fonctionnels sur l'accès Admin/Orga et le webhook.
5. Fiabiliser le déploiement : sauvegarde BDD, migrations scriptées, release avec rollback. Ajouter CSRF et validation par DTO sur les routes `/api`.

Avant tout : mettre la branche à jour (6 commits de retard) après avoir commité ou stashé les modifications en cours.

## Sécurité

1. **Haute, XSS stocké, possible escalade de privilèges.**
   - `|raw` est appliqué à `character.name`, `character.background` et `user.fullName` dans `templates/orga/{characters,character_edit,checkin,player}.html.twig`, `character/{index,edit,background}.html.twig` et `partials/_navbar.html.twig`.
   - Le breadcrumb d'`OrgaController::editCharacter` concatène `'<b>'.$character->getName()` puis l'affiche en `|raw`.
   - Un joueur peut exécuter du JS dans la session d'un orga ou d'un admin.
   - Correctif : retirer `|raw` sur les noms (autoescape). Pour `background`, assainir à l'écriture avec `symfony/html-sanitizer`. Pour la navbar, utiliser `<b>{{ }}</b>` dans le template.
2. **Haute, webhook HelloAsso.**
   - `HelloAssoWebhookController` et `HelloAssoWebhookService::isClientIpAllowed` n'authentifient que par IP source.
   - Aucun `trusted_proxies` dans `framework.yaml` : derrière un proxy, `getClientIp()` renvoie l'IP du proxy et le webhook est refusé. Configuré trop large, X-Forwarded-For devient falsifiable.
   - `process()` fait un `logger->warning(..., $payload)` qui écrit des données personnelles dans les logs.
   - Correctif : configurer `trusted_proxies` précisément, utiliser une signature ou un secret dans l'URL si HelloAsso le permet, vérifier montant et état via l'API HelloAsso avant d'agir, ne logger que la forme du payload, rendre le traitement idempotent.
3. **Moyenne, CSRF absent sur les endpoints JSON.**
   - Seuls le login et 2 formulaires admin (`add_participation`, `import_tickets`) vérifient un token.
   - Les ~35 routes POST `/api/...` (`api_user_delete`, `api_character_validate`, `api_contact_player`…) n'en ont pas. `SameSite=lax` limite le risque sans le remplacer.
   - Correctif : header `X-CSRF-Token` vérifié par un subscriber commun, ou `IsCsrfTokenValid`.
4. **Moyenne, validation des entrées et erreurs.**
   - `AdminController::createUser` et `updateUser` passent un `json_decode` brut à `UserService`.
   - `$data['roles']` n'est pas validé : une valeur arbitraire est acceptée.
   - Pas de contrainte sur l'email, le mot de passe ou le téléphone.
   - `$e->getMessage()` est renvoyé au client dans les réponses JSON.
   - Correctif : DTO avec `Assert` et `MapRequestPayload`, liste blanche de rôles, messages d'erreur génériques.
5. **Moyenne, `api_contact_player` (`OrgaController`).** Un orga peut envoyer un email au contenu libre à n'importe quel `userId`, sans limite ni CSRF, avec le message d'exception renvoyé en 500. Correctif : rate-limit et nettoyage du contenu.
6. **Moyenne, mots de passe.**
   - `RegistrationController` et `UserService::updateLoginInfo` n'imposent aucune politique (ni longueur minimale, ni `NotCompromisedPassword`).
   - Le login n'a pas de `login_throttling`.
   - Correctif : activer `login_throttling` et ajouter ces contraintes.
7. **Faible/moyenne, suppression d'utilisateur.**
   - `api_user_delete` accepte POST et DELETE, sans confirmation côté serveur.
   - Rien n'empêche l'admin de se supprimer lui-même, ni la suppression en cascade de données.
   - `role_hierarchy` ne définit que `ROLE_ADMIN → ALLOWED_TO_SWITCH` : un admin n'est pas orga par héritage.
8. **Contrôle d'accès (point positif).** `AdminController` est protégé par `IsGranted(ROLE_ADMIN)` et `OrgaController` par `IsGranted(ROLE_ORGA)`. `CharacterController` appelle `checkCharacterAccess`. Toutes les routes n'ont pas été relues : à vérifier sur `/characters/{id}/check`, `/main` et `/api/classes`.
9. **Secrets.**
   - `.env`, `.env.dev` et `.env.test` ne sont pas versionnés (seul `.env.dist` l'est) : correct.
   - `docker-compose.yml` monte ces fichiers dans le conteneur et expose MySQL (3306), Adminer (8081) et Xdebug en clair : acceptable en dev uniquement.
   - Aucun secret en dur repéré dans `src`.
   - Pas d'upload de fichiers côté code (aucun `UploadedFile`).

## Qualité et architecture

- **Moyenne, logique métier dans les contrôleurs.** `CharacterController` (542 lignes), `OrgaController` (372) et `AdminController` (336) contiennent de la logique métier. `Character` fait 549 lignes, `User` 476, `CharacterService` 433.
- **Moyenne, duplication.** Le schéma `try { json_decode … } catch (\Exception)` est répété partout. Correctif : DTO, un `ExceptionListener` JSON et des `ParamConverter`.
- **Faible.** 11 occurrences de `error_log`/`dump`/`dd` dans `src` (par ex. `modeCheckin`) : les remplacer par le logger PSR. `src/Form` et `src/Doctrine` sont vides, `templates/html.sample/` contient des maquettes. Utiliser `Route` depuis `Symfony\Component\Routing\Attribute` (l'`Annotation` est dépréciée).

## Performance

- **Moyenne, risque de N+1.**
  - 19 `createQueryBuilder` dans les repositories, seulement 4 `leftJoin`/`addSelect`.
  - Les listes orga (`/orga/characters`, `/orga/players`) et `findVisibleForUser` itèrent sur des relations lazy dans Twig.
  - Correctif : `addSelect` avec jointures, pagination, profiler pour mesurer.
- **Moyenne, index.** Aucun `#[ORM\Index]` sur les entités. À ajouter sur les clés étrangères et colonnes de filtre (`character.user_id`, `character.status`, `registration.event`, `user.email`).
- **Faible.** Aucun cache applicatif pour les listes de référence (skills, gear, assets).

## Tests et CI

- **Haute, pas de CI.** Aucun `.github`, aucune pipeline. Correctif : un workflow avec `composer install`, `phpunit`, `composer audit`, `phpstan` et `php-cs-fixer`.
- **Moyenne, couverture partielle.** 4 fichiers de test (`EventType`, `CharacterService`, webhook, import CSV) pour 7 000 lignes de `src`, dont 2 encore non commités. Aucun test fonctionnel : contrôleurs, accès par rôle et routes webhook ne sont pas couverts. Priorité à des `WebTestCase` sur les accès Admin/Orga et le webhook.

## Déploiement et Docker

- **Haute, `production_deploy.sh`.**
  - Il clone `init_symfony` puis écrase `src`, `templates`, `public`, `assets` et `config` sans verrou ni mode maintenance.
  - Il n'exécute ni `composer install --no-dev`, ni `doctrine:migrations:migrate`, ni `cache:warmup`. Les 17 migrations sont donc manuelles.
  - La sauvegarde est dans `/tmp` (vidée au redémarrage) et ne contient pas la base de données.
  - Le déploiement est interactif (`read -p`) et un échec de `npm run build` est ignoré (`||`).
  - Le rollback ne restaure que les fichiers : pas la base, ni `vendor`.
  - Correctif : déploiement par release (symlink `current`), sauvegarde BDD avant migration, `APP_ENV=prod` explicite, healthcheck, chemin de sauvegarde persistant.
- **Moyenne, `docker/php/Dockerfile`.** Image `php:8.2-apache` avec Xdebug, `composer:latest` non figé, dev uniquement (pas de cible prod). Inutilisable tel quel en production.
- **Faible.** Le `Makefile` n'a pas de cibles `test` ni `lint`.

## Dépendances

- **Haute, Symfony 7.2.4 est en fin de vie** (support terminé mi-2025). Passer à 7.4 LTS.
- **Haute, `composer audit`.** 4 packages touchés : `twig/twig` (CVE-2026-47732, haute, et CVE-2026-46634, moyenne), `phpunit` (haute, dev), `symfony/cache` (moyenne), `symfony/dom-crawler` (faible), plus une alerte sur `symfony/expression-language`. Correctif : `composer update` (twig ≥ 3.26).
- **Moyenne.** `doctrine/orm` 2.20 → 3.x, `doctrine-bundle` 2.13 → 3.x et `phpunit` 9.6 → 10+ sont des montées majeures. `composer.json` impose `php >=8.1` alors que Docker utilise 8.2 : aligner.
- **Moyenne, `npm audit`.** 6 vulnérabilités (4 hautes, 2 faibles), dont `sweetalert2`. À corriger avec `npm audit fix`.

## Front

- **Moyenne, deux systèmes d'assets.** Webpack Encore et AssetMapper (`importmap.php`) coexistent, avec Tailwind 3.4 et un CSS « soft-ui-dashboard » modifié à la main (non commité). Choisir un seul pipeline.
- **Faible.** 106 occurrences de `alt`/`aria-` seulement, ce qui est peu pour ce volume de templates. Beaucoup de JS inline dans les templates (`innerHTML` à 7 endroits : risque XSS en plus), qui pourrait être dans des contrôleurs Stimulus. Formulaires et modales à contrôler au clavier et au lecteur d'écran.
- **Faible.** Les libellés mélangent « Dawn 38 », « Dawn 37 » et « Dawn » (migration de branding en cours).

## État git

- Branche `init_symfony` : 0 commit en avance, 6 de retard sur l'origine.
- 16 fichiers modifiés non commités : contrôleurs, entités, repositories, `CharacterService`, templates, CSS et `config/packages/helloasso.yaml`. Tests non suivis (`tests/Entity/`, `CharacterServiceTest.php`).
- Risque de conflits au rebase : `git stash` ou commit WIP, puis `git pull --rebase`, avant tout travail.
