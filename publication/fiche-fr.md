# Fiche du module — français

## Nom

Pathly, l'agent IA de test

## Résumé court (moins de 200 caractères)

Pathly teste votre boutique comme un client : le site répond, le panier et la commande marchent. Après chaque mise à jour, il relance les tests. Vous savez avant vos clients.

## Description

### Le problème

Le serveur répond, la page d'accueil s'affiche, et pourtant plus personne ne peut commander : un module mis à jour a cassé le bouton « Commander », le panier ne se remplit plus, la page de paiement reste blanche. Vous l'apprenez par un client, ou par la chute des ventes.

### Ce que fait Pathly

Pathly, l'agent IA de test, visite votre boutique comme un client et vous prévient dès que quelque chose casse.

- **Votre boutique répond** : dès la connexion, Pathly vérifie toutes les 5 minutes que votre boutique est en ligne.
- **Votre panier et votre commande marchent** : Pathly reconnaît PrestaShop et prépare le test de votre panier : ajouter un produit, puis aller jusqu'à la page de paiement. Vous choisissez le test avant qu'il soit enregistré.
- **Après chaque mise à jour** : quand vous installez ou mettez à jour un module, le thème ou PrestaShop, Pathly relance vos tests tout seul. Un bouton « Je viens de mettre à jour ma boutique » fait la même chose à la main.
- **Un encart lisible en 2 secondes** dans le tableau de bord PrestaShop : « Tout va bien » ou « 1 problème sur votre panier », le nombre de tests réussis, et ce que Pathly vous propose de tester ensuite.
- **Preuve de propriété en 1 clic** : en connectant votre compte, la boutique est reconnue comme la vôtre. Rien à copier, rien à coller.
- **Badge de disponibilité** en pied de page, relié à votre page de statut publique. Éteint par défaut.

### Pathly ne fait rien à votre place

Il ne paie rien, n'envoie aucun formulaire et ne saisit que des valeurs de test.

### Données et sécurité

- Rien ne part vers Pathly avant que vous ayez connecté le module.
- Ensuite, seuls l'adresse de la boutique, les versions de PrestaShop et du module, et le nom d'un module ou d'un thème que vous mettez à jour sont envoyés. Aucune donnée de client, aucune commande.
- La clé d'API est chiffrée dans la boutique, jamais réaffichée.
- Nous appliquons le RGPD. Application, API, workers et captures : GCP europe-west1. DPA disponible.
- Écrans réservés aux administrateurs.

### Bon à savoir

Chaque passage du test du panier crée un panier de test sur la boutique. Il peut déclencher vos relances de panier abandonné.

### Prix

Le module se connecte à un compte Pathly : 7, 19 ou 49 € HT par mois et par scénario de test. Essai gratuit de 14 jours.

### Compatibilité

PrestaShop 1.7.7 à 9, PHP 7.2 ou plus. Multiboutique : le module surveille la boutique du contexte courant.

## Questions fréquentes

**Faut-il un compte Pathly ?**
Oui. Le module propose de l'essayer gratuitement pendant 14 jours, puis vous collez une clé d'API.

**Quelle clé d'API créer ?**
Dans Pathly, Réglages puis Clés d'API, avec les autorisations indiquées sur la page de réglages du module.

**Le test du panier passe-t-il de vraies commandes ?**
Non. Il s'arrête avant le paiement et ne saisit que des valeurs de test. Il crée en revanche un panier de test à chaque passage.

**Que se passe-t-il après la mise à jour d'un module ?**
Le module prévient Pathly, qui relance vos tests dans la foulée. Deux relances sont espacées d'au moins 10 minutes.

**Comment Pathly sait-il que la boutique est à moi ?**
À la connexion, le module ajoute dans les pages une petite balise invisible pour vos visiteurs. Pathly la lit et confirme que la boutique est la vôtre.

**Mes clients voient-ils quelque chose ?**
Seulement si vous allumez le badge : une petite image en pied de page, chargée depuis pathlyhq.com, qui renvoie vers votre page de statut.

**Et si je désinstalle le module ?**
Ses réglages et la balise de vérification sont effacés de la boutique. Vos tests restent dans votre compte Pathly, où vous pouvez les supprimer.

**Pathly reconnaît-il toutes les boutiques ?**
Il reconnaît PrestaShop. Si votre thème est très personnalisé et que Pathly ne trouve pas le panier, vous pouvez enregistrer le test vous-même dans Pathly, sans code.

## Journal des changements

### V7 (à paraître)

- Nouveau nom : Pathly, l'agent IA de test. Textes sans termes techniques.
- Preuve de propriété de la boutique en 1 clic, à la connexion.
- Encart du tableau de bord : « Tout va bien » ou le problème en clair, tests réussis, propositions.
- Tests relancés après l'installation ou la mise à jour d'un module, du thème ou de PrestaShop, et bouton « Je viens de mettre à jour ma boutique ».

### 1.0.0

- Connexion par clé d'API.
- Vérification de la boutique toutes les 5 minutes, créée ou reprise automatiquement.
- Test du panier préparé par Pathly, validé en un clic.
- Tests relancés après la mise à jour de PrestaShop ou d'un module.
- Encart du tableau de bord, badge de disponibilité éteint par défaut.
- Traductions français, anglais, espagnol et allemand.
