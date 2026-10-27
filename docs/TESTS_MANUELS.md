# Tests manuels à faire (phases 0 à 4)

À réaliser dans le navigateur sur l'environnement de test (Docker audit, `http://localhost:18080`, base contenant les données de dev), après `npm run build`. Cocher chaque case une fois validée et noter les anomalies dans la section « Anomalies » en bas.

Comptes nécessaires : un joueur, un orga, un admin.

## 0. Pré-requis

- [ ] Les conteneurs du projet `dawn-gn-audit` tournent (`localhost:18080` répond).
- [ ] `npm run build` a été exécuté (pas d'erreur `entrypoints.json`).
- [ ] La migration `Version20261027160000` est appliquée (`doctrine:migrations:status`).
- [ ] Connexion possible avec un compte joueur, un compte orga et un compte admin.

## 1. Connexion, mots de passe et comptes (phases 2 et 4)

- [ ] Connexion avec de bons identifiants : accès à l'application.
- [ ] Après 5 mauvais mots de passe en moins d'une minute : le login est bloqué avec un message clair, puis redevient possible après attente.
- [ ] Inscription d'un nouveau compte : le formulaire passe (champ CSRF présent) et refuse un mot de passe de moins de 12 caractères avec un message lisible.
- [ ] Inscription : un mot de passe courant ou compromis (ex. `Password123456`) est refusé.
- [ ] Réinitialisation du mot de passe : demande, réception du mail dans MailHog (`localhost:18025`), lien de reset, nouveau mot de passe de 12 caractères accepté.
- [ ] Réinitialisation : un nouveau mot de passe trop court est refusé.
- [ ] Changement de mot de passe depuis « Mon compte » : fonctionne, et la contrainte de 12 caractères est visible (attribut `minlength` et message).
- [ ] Modification des infos de compte (nom, téléphone, contact d'urgence) : enregistrement OK.
- [ ] Déconnexion puis reconnexion avec le nouveau mot de passe.

## 2. Personnages : XSS et rendu (phase 1)

- [ ] Créer un personnage avec le nom `<script>alert(1)</script>` : aucune alerte, le nom s'affiche en texte brut partout (liste, fiche, navbar, breadcrumb, espace orga).
- [ ] Nom avec une apostrophe et des guillemets (`L'Ombre "Noire"`) : affiché correctement, sans double encodage (pas de `&amp;#039;`).
- [ ] Les noms des personnages existants (anciennement encodés en base) s'affichent correctement après la migration.
- [ ] Fond de personnage (éditeur Quill) : mise en forme (gras, listes) conservée à l'enregistrement et à l'affichage.
- [ ] Fond de personnage : collage de `<img src=x onerror=alert(1)>` ou `<script>` : le code dangereux est retiré, aucune alerte.
- [ ] Anciens fonds de personnages existants : s'affichent correctement.
- [ ] Nom complet d'un utilisateur contenant du HTML : affiché en texte brut dans la navbar et les listes orga.
- [ ] Enregistrement du nom et du fond d'un personnage : message de succès, pas d'erreur 500.
- [ ] Création d'un personnage avec une donnée invalide : message d'erreur métier lisible (en français), pas de message technique.

## 3. Création et édition de personnage (phases 1 et 4)

- [ ] Formulaire « Nouveau personnage » : envoi OK (champ CSRF présent).
- [ ] Ajout d'une compétence à un personnage : OK.
- [ ] Ajout d'un équipement (gear), puis modification, puis suppression : OK.
- [ ] Ajout d'un asset, puis modification, puis suppression : OK.
- [ ] Passage d'un personnage en « principal » (setType / promoteToMain) : comportement attendu, pas d'erreur.
- [ ] Suppression d'un personnage principal avec un secondaire : promotion automatique du secondaire, sans erreur.
- [ ] Modales SweetAlert de la fiche (notes, détails du personnage) : s'ouvrent, textes correctement échappés.
- [ ] Un joueur ne peut pas ouvrir ni modifier le personnage d'un autre joueur (accès refusé ou redirection).

## 4. Espace orga

- [ ] Tableau de bord orga : s'affiche, avec la colonne « Fiches à valider » par faction et les totaux cohérents.
- [ ] Liste des personnages et des joueurs : s'affichent, noms échappés, modales d'édition fonctionnelles.
- [ ] Validation d'un personnage, puis réouverture de la validation : OK.
- [ ] Mode check-in : bascule du mode fonctionnelle, pas d'erreur 500, rien d'inattendu dans les logs.
- [ ] Modale « Contacter le joueur » : envoi OK, l'e-mail arrive dans MailHog, texte sans HTML injecté.
- [ ] Contact joueur : au-delà de 20 envois par heure, réponse 429 avec un message compréhensible.
- [ ] Lien « Contacter mon orga » visible pour un joueur, masqué pour un admin.
- [ ] Un orga n'a pas accès aux pages `/admin` (403).

## 5. Espace admin

- [ ] Liste des utilisateurs : s'affiche, noms échappés.
- [ ] Création d'un utilisateur : OK, avec mot de passe conforme. Un mot de passe trop court est refusé avec un message lisible.
- [ ] Modification d'un utilisateur : nom, email, rôles (liste blanche) : OK. Un rôle inconnu est refusé.
- [ ] Suppression d'un utilisateur de test : modale de confirmation, puis suppression OK, données liées supprimées (personnages, possessions).
- [ ] Un admin ne peut pas se supprimer lui-même (message d'erreur).
- [ ] Un admin ne peut pas retirer son propre rôle admin.
- [ ] Ajout d'une participation (add_participation) et import de billets (import_tickets) : OK.
- [ ] Envoi d'invitations (send-invite) : test à blanc et envoi réel dans MailHog.
- [ ] Un admin accède aux pages orga (hiérarchie des rôles) : OK. Il voit tous les personnages et PDF.

## 6. Formulaire de contact

- [ ] Formulaire de contact public : envoi OK, mail dans MailHog.
- [ ] Formulaire de contact public : sujet et message trop longs refusés (150 et 5000 caractères).
- [ ] Formulaire de contact : au-delà de 5 envois en 15 minutes, réponse 429.
- [ ] Formulaire de contact connecté : OK.

## 7. Inscriptions aux événements

- [ ] Édition de sa propre inscription : OK.
- [ ] Tentative de modifier l'inscription d'un autre joueur (URL modifiée à la main) : refusée.
- [ ] Un orga peut modifier l'inscription d'un joueur.

## 8. Webhook HelloAsso

- [ ] Appel du webhook depuis une IP non autorisée : refus (401).
- [ ] Appel avec un `X-Forwarded-For` usurpé : refus.
- [ ] Appel avec un JSON invalide ou non objet : 400.
- [ ] Appel avec un payload valide depuis l'IP autorisée (ou `TRUSTED_PROXIES` configuré) : billet créé une seule fois (idempotence).
- [ ] Les logs ne contiennent pas d'e-mail ni de payload complet.
- [ ] Import CSV HelloAsso (`import_tickets`) : OK, sans dépréciation visible.

## 9. Protection CSRF et API (phase 4)

- [ ] Depuis les outils de développement du navigateur, rejouer une requête `POST /api/...` sans l'en-tête `X-CSRF-Token` : réponse 403.
- [ ] Même requête avec un mauvais jeton : 403.
- [ ] Les actions normales de l'interface (toutes les modales et fetch) continuent de fonctionner, preuve que le jeton est bien envoyé.
- [ ] Un POST JSON vide sur `/api/user/create` renvoie 400 et non 500.

## 10. Logs et divers

- [ ] Aucun jeton de réinitialisation ni URL de reset dans `app/var/log/dev.log` après un reset de mot de passe.
- [ ] Aucune erreur 500 nouvelle dans `app/var/log/dev.log` après le parcours ci-dessus.
- [ ] Console du navigateur sans erreur JavaScript sur les principales pages.
- [ ] Affichage correct sur mobile (menu latéral, formulaires).

## Avant déploiement en production

- [ ] Sauvegarde complète de la base faite.
- [ ] `composer.lock` et `symfony.lock` commités (ou stratégie de déploiement décidée).
- [ ] `doctrine:migrations:migrate` exécuté, dont `Version20261027160000`.
- [ ] `TRUSTED_PROXIES` renseigné dans le `.env` de prod si l'application est derrière un reverse proxy.
- [ ] Sortie réseau autorisée pour la vérification des mots de passe compromis.
- [ ] Anciens logs de production purgés (ils peuvent contenir des jetons de reset valides).
- [ ] Version de PHP du serveur de production en 8.4.

## Anomalies constatées

| Date | Page / action | Problème | Gravité | Corrigé |
| --- | --- | --- | --- | --- |
|  |  |  |  | [ ] |
