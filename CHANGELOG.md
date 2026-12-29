# Changelog

## [1.2.0](https://github.com/Pathly-Monitoring/pathly-prestashop/compare/v1.1.0...v1.2.0) (2026-12-29)


### Évolutions

* module PrestaShop 1.1.0, preuve de propriété, signal de mise à jour, état de la boutique ([82bb61d](https://github.com/Pathly-Monitoring/pathly-prestashop/commit/82bb61de9d6bd45d32f8e3fca26e7560900af804))
* module PrestaShop pathly 1.0.0 ([4fe65cb](https://github.com/Pathly-Monitoring/pathly-prestashop/commit/4fe65cb28ac43f2b2bfe59edc415560575c26230))


### Corrections

* le port compte pour retrouver le Ping et le Flow d'un site ([22babed](https://github.com/Pathly-Monitoring/pathly-prestashop/commit/22babed34a02a9192385169a5396b4b092f8befa))

## 1.1.0 (2026-12-22)


### Évolutions

* preuve de propriété en 1 clic : à l'enregistrement de la clé d'API, le module demande le jeton à `GET /v1/sites/{site}/ownership-proof` et imprime `<meta name="pathly-verification">` dans l'en-tête de la page d'accueil (hook `displayHeader`), sans fichier ni DNS ; rien n'est imprimé tant que la boutique n'est pas connectée
* signal « J'ai mis en ligne » : `POST /v1/sites/{site}/deployed` envoyé après une mise à jour de PrestaShop ou d'un module, et bouton manuel dans la page de configuration ; un signal au plus toutes les 10 minutes
* état de la boutique (`GET /v1/sites/{site}/status`) et propositions de Pathly (`GET /v1/sites/{site}/proposals`) lisibles dans la page de configuration et dans l'encart du tableau de bord ; les routes pas encore déployées (404) sont tolérées
* traductions en français, anglais, espagnol, allemand, italien et portugais (Brésil), avec contrôle des phrases manquantes (`php tools/translations.php --check` et test unitaire)
* tests unitaires de `Proof`, `DeploySignal`, `StatusProvider` et des nouvelles routes de `Client`

## 1.0.0 (2026-11-03)


### Évolutions

* module PrestaShop pathly 1.0.0 ([4fe65cb](https://github.com/Pathly-Monitoring/pathly-prestashop/commit/4fe65cb28ac43f2b2bfe59edc415560575c26230))


### Corrections

* le port compte pour retrouver le Ping et le Flow d'un site ([22babed](https://github.com/Pathly-Monitoring/pathly-prestashop/commit/22babed34a02a9192385169a5396b4b092f8befa))
