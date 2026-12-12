# Liste de contrôle de l'essai dans WordPress

Statut : **à dérouler** (2026-12-12). Tirée de la conception du plugin (§3 à §5) et du README. Aucune case n'a encore été jouée.

## 0. Préparation
- [ ] Un WordPress local 5.8 ou plus, PHP 7.4 ou plus, extension `sodium` (LocalWP, `wp-env` ou Docker).
- [ ] Un Damba local qui sert les routes `/integrations` (la production ne les a pas encore) : backend sur 8787, redémarré après le build des paquets, et front sur 4200.
- [ ] Dans `wp-config.php` : `define('DAMBA_API_URL','http://127.0.0.1:8787');` et `define('DAMBA_APP_URL','http://localhost:4200');`. Sans cela, le plugin vise la production et la connexion échoue.
- [ ] Un compte Damba avec au moins un dossier public publié.
- [ ] Le zip : `node scripts/build-wordpress-zip.mjs` (dossier `dist/`), ou celui de la CI du dépôt du plugin.

## 1. Installation
- [ ] Extensions, Ajouter, Téléverser : le zip s'installe sans erreur.
- [ ] Le dossier installé s'appelle `damba-conversational-agent`.
- [ ] Activation sans avertissement PHP (`WP_DEBUG` allumé).
- [ ] Le menu **Damba AI** apparaît, et seulement pour un compte avec `manage_options`.
- [ ] Interface en français sur un site fr_FR, en anglais sinon (le `.mo` du zip est compilé).

## 2. Connexion par code (variante A)
- [ ] « Connect to Damba » ouvre l'écran de consentement avec `site`, `state` et `return`.
- [ ] L'écran demande de se connecter si besoin, puis propose le choix du dossier.
- [ ] Les portées sont listées : lire, modifier, lire les visiteurs.
- [ ] « Autoriser » ramène sur WordPress ; la page affiche « connecté » avec le dossier choisi.
- [ ] « Refuser » ramène sans jeton et sans erreur.
- [ ] Dans Damba (Partage, Intégrer) : le site apparaît avec son préfixe `dmb_wp_` et sa dernière utilisation.
- [ ] Dans la base WordPress, `wp_options` ne contient pas le jeton en clair.

## 3. Sécurité de la connexion
- [ ] Rejouer l'URL de retour (même code) : refusé, le code est à usage unique.
- [ ] Attendre plus de 60 s avant de revenir : refusé.
- [ ] Modifier `state` à la main dans l'URL de retour : refusé.
- [ ] Un utilisateur WordPress sans droit d'administration ne peut pas déclencher la connexion.
- [ ] Un `return` vers un autre hôte que `site` est refusé côté serveur.

## 4. Les huit onglets
- [ ] **Dossier** : modifier le titre et la langue, enregistrer, recharger : conservé, et visible côté Damba.
- [ ] **Instructions** : le valet prompt se valide ; un texte refusé affiche l'erreur en mots.
- [ ] **Documents** : attacher puis retirer un document ; seuls les documents du dossier apparaissent.
- [ ] **Actions**, **Visiteurs**, **Sans réponse** : les listes se chargent et un statut se change.
- [ ] **Usage** : les chiffres correspondent à ceux de Damba.
- [ ] Un champ vide est omis, un nombre à 0 est conservé.

## 5. Affichage sur le site
- [ ] Dossier non publié : rien ne s'affiche sur le site.
- [ ] Publié : la bulle apparaît sur toutes les pages.
- [ ] Modes « seulement ces pages » et « sauf ces pages » respectés.
- [ ] Shortcode `[damba_agent mode="inline" height="520"]` dans une page.
- [ ] Bloc « Damba AI chat » dans l'éditeur, avec sa prévisualisation.
- [ ] Le domaine du site est ajouté aux origines autorisées sans effacer les existantes ; une liste vide (tout le monde) reste vide.
- [ ] Une question posée dans le chat obtient une réponse, et la conversation apparaît dans l'onglet Visiteurs.

## 6. Révocation et fin de vie
- [ ] Révoquer dans Damba : le plugin affiche « déconnecté » et non une erreur brute.
- [ ] Le jeton révoqué reçoit 401 sur `GET /integrations/whoami`.
- [ ] Reconnecter le site fonctionne après révocation.
- [ ] Désinstaller le plugin supprime ses options dans `wp_options`.
- [ ] Jeton collé à la main (variante B) : fonctionne, et un jeton mal formé est refusé tout de suite. À vérifier : où se crée ce jeton dans l'interface Damba.

## 7. Hors dossier
- [ ] Avec le jeton, une route d'un autre dossier du même compte : 403.
- [ ] Une route hors liste (Coffre, mémoire, `tools/essai`) : 403.
- [ ] 120 requêtes en une minute : la 121e reçoit 429.
- [ ] `restore` sur des documents : faille ouverte tant que la décision produit n'est pas prise (le jeton agit sur des faits de tout le compte).

## À noter pendant l'essai
Pour chaque case qui échoue : l'étape, le message vu et la ligne de `debug.log`.
