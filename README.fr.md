# Pathly pour PrestaShop

**Pathly, l'agent IA de test.** Il teste votre boutique comme un client, et vous prévient avant vos clients quand quelque chose casse.

[Pathly](https://pathlyhq.com?utm_source=github&utm_campaign=pathly-prestashop) vérifie que votre boutique répond, que le panier se remplit et qu'un visiteur peut aller jusqu'à la page de paiement. Et de nouveau après chaque mise à jour.

Ce que fait le module :

- **Preuve de propriété en 1 clic.** À la connexion de votre compte Pathly, le module pose une balise de vérification dans le `<head>` de la boutique (hook `displayHeader`) et Pathly la lit aussitôt. Rien à copier, rien à coller.
- **Un encart dans le tableau de bord PrestaShop, lu en 2 secondes.** « Tout va bien » ou « 1 problème sur votre panier », le nombre de tests réussis ces 7 derniers jours, et ce que Pathly vous propose de tester.
- **« Je viens de mettre à jour ma boutique ».** Après l'installation ou la mise à jour d'un module, du thème ou de PrestaShop, le module prévient Pathly (`POST /v1/deploy-signal`) et vos tests sont relancés. Un bouton fait la même chose à la main.
- **Le test de votre panier, préparé par Pathly.** Pathly reconnaît PrestaShop et le prépare : ajouter un produit au panier, aller jusqu'à la page de paiement. Il ne paie jamais.
- **Badge de disponibilité** en pied de page, relié à votre page de statut publique. Éteint par défaut.

**Prix :** 7, 19 ou 49 € HT par mois et par scénario de test. Gratuit pendant 14 jours.

Compatible avec PrestaShop 1.7.7 à 9, PHP 7.2 ou plus.

## Installation

1. Téléchargez `pathly-x.y.z.zip` depuis les [versions](https://github.com/Pathly-Monitoring/pathly-prestashop/releases) (ou depuis PrestaShop Addons une fois la fiche en ligne).
2. Dans le back-office : **Modules > Gestionnaire de modules > Installer un module**, puis choisissez le zip.
3. Cliquez sur **Configurer**. Pas encore de compte ? **Essayer gratuitement 14 jours**.
4. Dans Pathly, créez une clé d'API dans **Réglages > Clés d'API**, avec ces autorisations :
   `org:read scenarios:read scenarios:write runs:read runs:trigger assistant:run assistant:save status:read status:write sites:verify deploys:write`
5. Collez la clé dans le module et cliquez sur **Connecter**. Pathly confirme que la boutique est la vôtre et commence à la vérifier. Cliquez ensuite sur **Laisser Pathly préparer le test de votre panier**.

Seul un administrateur (profil SuperAdmin) voit la page de réglages et l'encart.

## Ce qui part vers Pathly

- Rien avant qu'un administrateur enregistre une clé d'API.
- Ensuite seulement : l'adresse de la boutique, les versions de PrestaShop et de ce module, et le nom et la version d'un module ou d'un thème qui vient d'être installé ou mis à jour (dans le signal de mise à jour).
- Aucune donnée de client, aucune commande, pas la liste complète des modules : les versions sont comparées dans la boutique.
- Le module n'appelle que `https://api.pathlyhq.com`. Il n'appelle jamais une adresse saisie par un utilisateur.
- La clé d'API est chiffrée avec le secret propre à la boutique (`PhpEncryption`), jamais réaffichée et jamais écrite dans les journaux.
- La balise de vérification ne contient qu'un jeton donné par Pathly. Il est contrôlé (lettres, chiffres, `-` et `_`) avant d'être affiché, et retiré à la déconnexion ou à la désinstallation.

Quand le badge est allumé, le navigateur de vos visiteurs charge l'image du badge depuis `api.pathlyhq.com`, comme toute image hébergée ailleurs. Mentionnez-le dans votre politique de confidentialité si vous l'allumez.

## Bon à savoir

- **Paniers de test.** Chaque passage du test du panier crée un vrai panier sur la boutique, avec des valeurs de test. Il peut déclencher vos relances de panier abandonné et apparaître dans vos statistiques de paniers.
- **Mises à jour.** `actionModuleInstallAfter` (1.7, 8 et 9) signale un nouveau module, `actionModuleUpgradeAfter` (9) et `actionBeforeUpgradeModule` (8) la mise à jour d'un module. Sur toutes les versions, le module compare aussi les versions de PrestaShop, des modules et du thème, au plus toutes les 5 minutes, quand un administrateur ouvre le back-office. Deux signaux sont espacés d'au moins 10 minutes.
- **La désinstallation** efface tous les réglages du module dans la boutique, balise de vérification comprise. Vos tests restent dans votre compte Pathly.
- **API de la V7.** Les routes utilisées par cette version sont décrites dans [docs/api-v7.md](docs/api-v7.md).

Développement : voir le [README anglais](README.md#development).

## Licence

[Academic Free License 3.0](LICENSE.md).
