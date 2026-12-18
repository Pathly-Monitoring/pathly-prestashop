# Pathly for PrestaShop

**Pathly, the AI testing agent.** It tests your shop like a customer would, and tells you before your customers when something breaks.

[Pathly](https://pathlyhq.com?utm_source=github&utm_campaign=pathly-prestashop) checks that your shop answers, that the cart fills and that a visitor can go up to the payment page. Again after each update.

What the module does:

- **Proof of ownership in one click.** When you connect your Pathly account, the module adds a verification tag in the `<head>` of the shop (hook `displayHeader`) and Pathly reads it at once. Nothing to copy, nothing to paste.
- **A widget on the PrestaShop dashboard, read in 2 seconds.** "All is well" or "1 problem on your cart", the number of tests passed in the last 7 days, and what Pathly suggests to test next.
- **"I just updated my shop".** After the install or update of a module, of the theme or of PrestaShop, the module tells Pathly (`POST /v1/deploy-signal`) and your tests run again. A button does the same by hand.
- **The test of your cart, prepared by Pathly.** Pathly recognises PrestaShop and prepares it: add a product to the cart, go up to the payment page. It never pays.
- **Availability badge** in the footer, linked to your public status page. Off by default.

**Prices:** 7, 19 or 49 € excl. VAT per month and per test scenario. Free for 14 days.

Works with PrestaShop 1.7.7 to 9, PHP 7.2 or later.

## Install

1. Download `pathly-x.y.z.zip` from the [releases](https://github.com/Pathly-Monitoring/pathly-prestashop/releases) (or from PrestaShop Addons once the listing is online).
2. In the back office: **Modules > Module Manager > Upload a module**, then pick the zip.
3. Click **Configure**. No account yet? **Try free for 14 days**.
4. In Pathly, create an API key under **Settings > API keys**, with these permissions:
   `org:read scenarios:read scenarios:write runs:read runs:trigger assistant:run assistant:save status:read status:write sites:verify deploys:write`
5. Paste the key in the module and click **Connect**. Pathly confirms the shop is yours and starts checking it. Then click **Let Pathly prepare the test of your cart**.

Only an administrator (SuperAdmin profile) can see the settings page and the widget.

## What is sent to Pathly

- Nothing before an administrator saves an API key.
- Then only: the address of the shop, the versions of PrestaShop and of this module, and the name and version of a module or theme that was just installed or updated (in the deploy signal).
- No customer data, no order, no full list of modules: the versions are compared inside the shop.
- The module only calls `https://api.pathlyhq.com`. It never calls an address typed by a user.
- The API key is stored encrypted with the shop's own secret (`PhpEncryption`), never displayed again and never logged.
- The verification tag holds only a token given by Pathly. It is checked (letters, digits, `-` and `_`) before it is printed, and removed on disconnection or uninstall.

When the badge is on, the browsers of your visitors load the badge image from `api.pathlyhq.com`, like any image hosted elsewhere. Mention it in your privacy policy if you turn the badge on.

## Good to know

- **Test carts.** Each run of the cart test creates a real cart on the shop, with test values. It can trigger your abandoned-cart reminders and appear in your cart statistics.
- **Updates.** `actionModuleInstallAfter` (1.7, 8 and 9) signals a new module, `actionModuleUpgradeAfter` (9) and `actionBeforeUpgradeModule` (8) a module update. On every version, the module also compares the versions of PrestaShop, of the modules and of the theme, at most every 5 minutes, when an administrator opens the back office. Two signals are at least 10 minutes apart.
- **Uninstall** deletes every setting of the module from the shop, the verification tag included. Your tests stay in your Pathly account.
- **API of the V7.** The routes used by this version are described in [docs/api-v7.md](docs/api-v7.md).

## Development

```bash
composer install
vendor/bin/phpunit                                   # unit tests, simulated API
php -d memory_limit=2G vendor/bin/phpunit --path-coverage --coverage-cobertura build/cobertura.xml
php tools/coverage-check.php build/cobertura.xml     # 100 % of lines and branches, or failure
composer install --working-dir=tools/cs
tools/cs/vendor/bin/php-cs-fixer fix --dry-run       # PrestaShop coding standard
php tools/translations.php                           # rebuild translations/ from tools/i18n/*.json
tools/build.sh                                       # build/pathly-x.y.z.zip
php tools/validate.php build/pathly                  # rules of the PrestaShop Validator
tests/integration/run.sh 8                           # real PrestaShop in Docker (1.7.8, 8 or 9)
tools/cs/vendor/bin/phpstan analyse -c phpstan.neon.dist   # PHPStan, level 8
```

The lines `exit; // @codeCoverageIgnore` are the `_PS_VERSION_` guards required by PrestaShop: they cannot run in a test.

## License

[Academic Free License 3.0](LICENSE.md).
