# Routes de l'API Pathly utilisées par le module (V7)

État : **contrat simulé**. Ces routes n'existent pas encore dans l'API publique au moment où ce document est écrit (18/12/2026). Le module les appelle déjà ; les tests unitaires (`tests/Unit/Support/FakeTransport.php`) et le simulateur d'intégration (`tests/integration/mock-api.php`) les imitent. À aligner avec l'équipe API et avec le module WordPress, développé en parallèle, avant la sortie de la V7 (épique Pathly-Monitoring/pathly#1377, volet CMS #1404).

Règles communes, identiques aux routes existantes :

- Hôte unique : `https://api.pathlyhq.com`. Le module n'appelle aucune autre adresse.
- `Authorization: Bearer sp_…` (clé d'API du compte), `Accept: application/json`, `User-Agent: PathlyPrestaShop/<version du module> PrestaShop/<version>`.
- Corps en JSON. Une réponse hors 2xx lève une erreur ; `{"error": "…", "code": "…"}` est lu comme pour les autres routes.
- Les autorisations (portées) de clé proposées, `sites:verify` et `deploys:write`, sont des **noms provisoires** à confirmer.

## 1. Preuve de propriété en 1 clic

À la connexion du compte, le module demande un jeton, le pose dans le `<head>` de toutes les pages de la boutique (hook `displayHeader`), puis demande à Pathly de le lire. Tout se passe dans le même clic « Connecter ».

### `POST /v1/ownership/token`

Corps : `{"url": "https://boutique.example/"}` (adresse de la boutique, celle du Ping).

Réponse `200` :

```json
{ "metaName": "pathly-site-verification", "token": "pv_3f9a…", "verified": false }
```

- `verified: true` : le site est déjà prouvé pour ce compte, le module n'ajoute pas de balise.
- `metaName` est facultatif (défaut `pathly-site-verification`) ; il doit suivre `^[a-z][a-z0-9-]{2,63}$`.
- `token` doit suivre `^[A-Za-z0-9_-]{8,128}$`. Sinon, le module n'affiche rien et prévient l'administrateur.

Balise imprimée par le module :

```html
<meta name="pathly-site-verification" content="pv_3f9a…">
```

Elle reste en place tant que le module est connecté (Pathly peut la relire), et disparaît à la déconnexion ou à la désinstallation.

### `POST /v1/ownership/check`

Corps : `{"url": "https://boutique.example/"}`. Pathly charge la page d'accueil et cherche la balise.

Réponse `200` : `{"verified": true}` ou `{"verified": false}`.

Une erreur réseau ou serveur est traitée comme « en attente » : la balise est en place, Pathly la lira plus tard. Seul un refus de la clé (401) est affiché comme une erreur.

## 2. Signal « J'ai mis à jour »

### `POST /v1/deploy-signal`

Envoyé :

- après l'installation d'un module (hook `actionModuleInstallAfter`, PrestaShop 1.7, 8 et 9) : `trigger = module_install` ;
- après la mise à jour d'un module (`actionModuleUpgradeAfter` sur 9, `actionBeforeUpgradeModule` puis fin de requête sur 8) : `module_upgrade` ;
- quand la comparaison des versions (au plus toutes les 5 minutes, à l'ouverture du back-office) voit un changement : `module_upgrade`, `theme_update` ou `core_update` ;
- au clic sur « Je viens de mettre à jour ma boutique » (réglages du module et encart du tableau de bord) : `manual`.

En-tête : `Idempotency-Key: ps-deploy-<md5(url | tranche de 10 minutes)>`.

Corps :

```json
{
  "url": "https://boutique.example/",
  "source": "prestashop",
  "trigger": "module_upgrade",
  "detail": "ps_checkout 8.3.0 → 8.4.0",
  "platformVersion": "8.2.0",
  "moduleVersion": "1.1.0"
}
```

| Champ | Valeurs |
|---|---|
| `source` | `prestashop` (le module WordPress envoie `wordpress`) |
| `trigger` | `manual`, `module_install`, `module_upgrade`, `theme_update`, `core_update` |
| `detail` | texte court affiché à l'utilisateur ; nom et version du module ou du thème, jamais de donnée client |

Réponse attendue `202` : `{"id": "ds_…", "runs": 3}` (nombre de tests relancés). Le module ne lit pas le corps.

Deux signaux sont espacés d'au moins 10 minutes côté module : une série de mises à jour n'en envoie qu'un.

## 3. Résumé du tableau de bord

### `GET /v1/overview?url=https%3A%2F%2Fboutique.example%2F`

Réponse `200` :

```json
{
  "problems": [ { "area": "cart", "title": "Le bouton Commander ne répond plus" } ],
  "testsPassed": 42,
  "proposals": [ { "title": "Tester le formulaire de contact", "url": "https://pathlyhq.com/…" } ]
}
```

- `problems` : problèmes ouverts du site. `area` parmi `site`, `cart`, `checkout`, `payment`, `login`, `contact`, `other` ; le module en affiche 5 au plus. L'encart dit « Tout va bien », « 1 problème sur votre panier » ou « N problèmes sur votre boutique ».
- `testsPassed` : tests réussis **sur les 7 derniers jours**.
- `proposals` : tests que Pathly propose d'ajouter (3 au plus affichés). Un lien hors de `pathlyhq.com` est remplacé par `https://pathlyhq.com`.

Tant que la route répond `404` (API antérieure à la V7), le module déduit les problèmes de l'état du Ping (`site`) et du test du panier (`cart`), sans nombre de tests réussis ni propositions. La réponse est gardée 5 minutes en cache.
