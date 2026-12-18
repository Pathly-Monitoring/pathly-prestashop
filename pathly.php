<?php

/**
 * Pathly for PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Pathly <https://pathlyhq.com>
 * @copyright Pathly
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit; // @codeCoverageIgnore
}

require_once __DIR__ . '/vendor/autoload.php';

use PrestaShop\Module\Pathly\Adapter\ConfigurationStore;
use PrestaShop\Module\Pathly\Adapter\InstalledModules;
use PrestaShop\Module\Pathly\Adapter\PhpEncryptionCipher;
use PrestaShop\Module\Pathly\Api\ApiException;
use PrestaShop\Module\Pathly\Api\Client;
use PrestaShop\Module\Pathly\Api\CurlTransport;
use PrestaShop\Module\Pathly\Config\Settings;
use PrestaShop\Module\Pathly\Service\BadgeService;
use PrestaShop\Module\Pathly\Service\DashboardService;
use PrestaShop\Module\Pathly\Service\FlowService;
use PrestaShop\Module\Pathly\Service\Links;
use PrestaShop\Module\Pathly\Service\OwnershipService;
use PrestaShop\Module\Pathly\Service\PingService;
use PrestaShop\Module\Pathly\Service\ReplayService;

class Pathly extends Module
{
    /**
     * actionModuleInstallAfter exists from PrestaShop 1.7, actionModuleUpgradeAfter
     * from PrestaShop 9, actionBeforeUpgradeModule from PrestaShop 8. Updates
     * without a hook (theme, PrestaShop itself, upgrade on 1.7) are found by the
     * comparison of versions.
     */
    public const HOOKS = [
        'dashboardZoneOne',
        'displayBackOfficeHeader',
        'displayHeader',
        'actionModuleInstallAfter',
        'actionModuleUpgradeAfter',
        'actionBeforeUpgradeModule',
        'displayFooter',
    ];

    /** @var bool */
    private $shutdownRegistered = false;

    public function __construct()
    {
        $this->name = 'pathly';
        $this->tab = 'administration';
        $this->version = '1.0.0'; // x-release-please-version
        $this->author = 'Pathly';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.7.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Pathly, the AI testing agent');
        $this->description = $this->l('Pathly tests your shop like a customer would: the site answers, the cart and the checkout work up to the payment page. Again after each update. You know before your customers.');
        $this->confirmUninstall = $this->l('The module settings will be deleted. Your tests stay in your Pathly account.');
    }

    /**
     * Nothing is sent to Pathly before an administrator saves an API key.
     *
     * @return bool
     */
    public function install()
    {
        return parent::install() && $this->registerHook(self::HOOKS);
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        $this->settings()->deleteAll();

        return parent::uninstall();
    }

    // --- Back office: settings page ------------------------------------------------

    /**
     * @return string
     */
    public function getContent()
    {
        if (!$this->isAdmin()) {
            return $this->displayError($this->l('Only an administrator can set up Pathly.'));
        }
        $output = '';
        if (Tools::isSubmit('submitPathly')) {
            $output = Tools::getValue('pathly_token') === $this->formToken()
                ? $this->handle((string) Tools::getValue('pathly_action'))
                : $this->displayError($this->l('The form has expired. Reload the page and try again.'));
        }

        return $output . $this->renderSettings();
    }

    /**
     * @param string $action
     *
     * @return string
     */
    private function handle($action)
    {
        try {
            switch ($action) {
                case 'save_key':
                    return $this->saveKey(trim((string) Tools::getValue('pathly_api_key')));
                case 'disconnect':
                    $this->settings()->forgetAccount();

                    return $this->displayConfirmation($this->l('The API key is deleted from this shop.'));
                case 'lumi':
                    return $this->startLumi();
                case 'validate':
                    $this->flowService()->validate((int) Tools::getValue('pathly_index'));

                    return $this->displayConfirmation($this->l('Your checkout test is saved. Pathly runs it now, then regularly.'));
                case 'cancel_trial':
                    $this->flowService()->cancel();

                    return '';
                case 'badge_on':
                    (new BadgeService($this->client(), $this->settings()))->enable();

                    return $this->displayConfirmation($this->l('The badge is shown in your shop footer.'));
                case 'badge_off':
                    (new BadgeService($this->client(), $this->settings()))->disable();

                    return $this->displayConfirmation($this->l('The badge is hidden.'));
                case 'deploy_signal':
                    return $this->replayService()->replay($this->l('update announced by hand'), $this->now(), 'manual')
                        ? $this->displayConfirmation($this->l('Thank you. Pathly replays your tests now.'))
                        : $this->displayWarning($this->l('Pathly already replayed your tests less than 10 minutes ago, or cannot be reached. Try again in a few minutes.'));
            }
        } catch (ApiException $e) {
            return $this->displayError($this->apiMessage($e));
        }

        return '';
    }

    /**
     * @param string $key
     *
     * @return string
     */
    private function saveKey($key)
    {
        if (!preg_match('/^sp_[A-Za-z0-9_-]{8,200}$/', $key)) {
            return $this->displayError($this->l('This is not a Pathly API key. It starts with sp_.'));
        }
        $account = $this->client($key)->account();
        $settings = $this->settings();
        $settings->saveApiKey($key);
        $settings->set(Settings::ORG_NAME, isset($account['organization']['name']) ? (string) $account['organization']['name'] : '');
        $settings->set(Settings::DASHBOARD_CACHE, null);
        $this->replayService()->baseline(_PS_VERSION_, $this->moduleVersions(), $this->now());
        $output = $this->displayConfirmation($this->l('Your shop is connected to Pathly.')) . $this->proveOwnership();
        try {
            $ping = (new PingService($this->client(), $settings))->ensure($this->shopUrl(), $this->now());
        } catch (ApiException $e) {
            return $output . $this->displayWarning($this->l('The availability check of your shop could not be created:') . ' ' . $this->apiMessage($e));
        }

        return $output . $this->displayConfirmation($ping['created']
            ? $this->l('Pathly now checks every 5 minutes that your shop answers.')
            : $this->l('Pathly already checked that your shop answers: the module uses this check.'));
    }

    /**
     * Proof of ownership in one click, right after the connection: the tag is
     * added to the <head> of the shop (hook displayHeader), then Pathly reads it.
     *
     * @return string
     */
    private function proveOwnership()
    {
        try {
            $result = (new OwnershipService($this->client(), $this->settings()))->prove($this->shopUrl());
        } catch (ApiException $e) {
            return $this->displayWarning($this->l('Pathly could not yet confirm that this shop is yours:') . ' ' . $this->apiMessage($e));
        }
        if ($result === 'verified') {
            return $this->displayConfirmation($this->l('Pathly confirmed that this shop is yours.'));
        }
        if ($result === 'pending') {
            return $this->displayConfirmation($this->l('A verification tag is now in your shop. Pathly confirms that the shop is yours within a few minutes.'));
        }

        return $this->displayWarning($this->l('Pathly could not yet confirm that this shop is yours. Connect the key again in a few minutes.'));
    }

    /**
     * @return string
     */
    private function startLumi()
    {
        if (Tools::getValue('pathly_confirm_owner') !== '1') {
            return $this->displayError($this->l('Confirm that you manage this shop.'));
        }
        $result = $this->flowService()->prepare($this->shopUrl(), $this->now());
        if ($result['state'] !== 'unavailable') {
            return '';
        }
        $reasons = [
            'quota' => $this->l('You have used all of today\'s automatic preparations. Try again tomorrow, or choose a larger plan.'),
            'unreachable' => $this->l('Pathly cannot reach your shop from the internet. Check that it is online and not in maintenance mode.'),
            'url_blocked' => $this->l('This address cannot be checked from the internet (local or private address).'),
        ];

        return $this->displayWarning(isset($reasons[$result['reason']])
            ? $reasons[$result['reason']]
            : $this->l('Automatic preparation is paused for now. You can record your test in Pathly.'));
    }

    /**
     * @param ApiException $e
     *
     * @return string
     */
    private function apiMessage(ApiException $e)
    {
        if ($e->isAuthError()) {
            return $this->l('Pathly refused this API key. Check that it is valid and not revoked.');
        }
        $messages = [
            'network' => $this->l('Pathly cannot be reached from your server. Try again in a few minutes.'),
            'assistant_busy' => $this->l('Pathly is very busy. Try again in a minute.'),
            'assistant_quota' => $this->l('You have used all of today\'s automatic preparations. Try again tomorrow, or choose a larger plan.'),
            'assistant_off' => $this->l('Automatic preparation is paused for now. You can record your test in Pathly.'),
            'url_blocked' => $this->l('This address cannot be checked from the internet (local or private address).'),
            'PLAN_LIMIT' => $this->l('Your Pathly plan has reached its limit. Change plan in Pathly to add more.'),
        ];
        $code = (string) $e->getErrorCode();
        if (isset($messages[$code])) {
            return $messages[$code];
        }
        if ($e->getStatus() === 403) {
            return $this->l('This API key lacks a permission. Create a new key with the permissions listed on the settings page of the module.');
        }

        return $this->l('Pathly answered with an error:') . ' ' . $e->getMessage();
    }

    /**
     * @return string
     */
    private function renderSettings()
    {
        $settings = $this->settings();
        $lumi = null;
        $lumiError = null;
        if ($settings->isConfigured() && $settings->get(Settings::FLOW_ID) === null) {
            try {
                $lumi = $this->flowService()->state();
            } catch (ApiException $e) {
                $lumiError = $this->apiMessage($e);
            }
        }
        $pingId = $settings->get(Settings::PING_ID);
        $flowId = $settings->get(Settings::FLOW_ID);
        $iso = (string) $this->context->language->iso_code;
        $this->context->smarty->assign([
            'pathly' => [
                'action' => $this->settingsLink(),
                'token' => $this->formToken(),
                'configured' => $settings->isConfigured(),
                'keyHint' => (string) $settings->get(Settings::KEY_HINT),
                'organization' => (string) $settings->get(Settings::ORG_NAME),
                'signupUrl' => Links::signup($iso),
                'shopUrl' => $this->shopUrl(),
                'pingUrl' => $pingId === null ? null : Links::scenario($pingId),
                'flowUrl' => $flowId === null ? null : Links::scenario($flowId),
                'lumi' => $lumi,
                'lumiError' => $lumiError,
                'badgeEnabled' => $settings->flag(Settings::BADGE_ENABLED),
                'verified' => $settings->flag(Settings::VERIFIED),
                'verifyPending' => !$settings->flag(Settings::VERIFIED) && $settings->get(Settings::VERIFY_TOKEN) !== null,
                'jsUrl' => $this->_path . 'views/js/configure.js?v=' . $this->version,
            ],
        ]);

        return $this->context->smarty->fetch($this->local_path . 'views/templates/admin/configure.tpl');
    }

    // --- Back office: dashboard ----------------------------------------------------

    /**
     * @param array<string, mixed> $params
     *
     * @return string
     */
    public function hookDashboardZoneOne($params)
    {
        if (!$this->isAdmin()) {
            return '';
        }
        $data = (new DashboardService($this->client(), $this->settings(), $this->shopUrl()))->build($this->now());
        if (!empty($data['summary'])) {
            $data['summary'] = $this->describe($data['summary']);
        }
        if (!empty($data['lastFailure']['at'])) {
            $data['lastFailure']['at'] = $this->formatDate(strtotime((string) $data['lastFailure']['at']));
        }
        if (!empty($data['lastReplay'])) {
            $data['lastReplay']['at'] = $this->formatDate($data['lastReplay']['at']);
        }
        $this->context->smarty->assign([
            'pathly' => $data,
            'pathly_token' => $this->formToken(),
            'pathly_settings_url' => $this->settingsLink(),
            'pathly_signup_url' => Links::signup((string) $this->context->language->iso_code),
        ]);

        return $this->display(__FILE__, 'views/templates/hook/dashboard.tpl');
    }

    /**
     * The sentences of the widget, in the language of the employee.
     *
     * @param array<string, mixed> $summary problems, testsPassed, proposals
     *
     * @return array<string, mixed> the same, with headline, ok and passed
     */
    private function describe(array $summary)
    {
        $areas = [
            'site' => $this->l('on your shop'),
            'cart' => $this->l('on your cart'),
            'checkout' => $this->l('on your checkout'),
            'payment' => $this->l('on the payment page'),
            'login' => $this->l('on the customer login'),
            'contact' => $this->l('on the contact form'),
            'other' => $this->l('on your shop'),
        ];
        $count = count($summary['problems']);
        if ($count === 0) {
            $summary['headline'] = $this->l('All is well');
        } elseif ($count === 1) {
            $summary['headline'] = sprintf($this->l('1 problem %s'), $areas[$summary['problems'][0]['area']]);
        } else {
            $summary['headline'] = sprintf($this->l('%d problems on your shop'), $count);
        }
        $summary['ok'] = $count === 0;
        $passed = $summary['testsPassed'];
        $summary['passed'] = $passed === null ? '' : ($passed === 1
            ? $this->l('1 test passed in the last 7 days')
            : sprintf($this->l('%d tests passed in the last 7 days'), $passed));

        return $summary;
    }

    /**
     * Compares the installed versions (every 5 minutes at most) and loads the CSS.
     *
     * @param array<string, mixed> $params
     *
     * @return string
     */
    public function hookDisplayBackOfficeHeader($params)
    {
        $this->checkVersions(false);
        if (Tools::getValue('controller') === 'AdminDashboard' || Tools::getValue('configure') === $this->name) {
            return '<link rel="stylesheet" href="' . $this->_path . 'views/css/admin.css?v=' . $this->version . '">';
        }

        return '';
    }

    // --- Updates -------------------------------------------------------------------

    /**
     * PrestaShop 9: called once a module is upgraded.
     *
     * @param array<string, mixed> $params module_name, old_version, new_version
     *
     * @return void
     */
    public function hookActionModuleUpgradeAfter($params)
    {
        $name = isset($params['module_name']) ? (string) $params['module_name'] : '';
        $old = isset($params['old_version']) ? (string) $params['old_version'] : '';
        $new = isset($params['new_version']) ? (string) $params['new_version'] : '';
        $replay = $this->replayService();
        $now = $this->now();
        $this->safely(function () use ($replay, $name, $old, $new, $now) {
            $replay->replay($name . ' ' . $old . ' → ' . $new, $now, 'module_upgrade');
        });
        $this->checkVersions(true);
    }

    /**
     * PrestaShop 1.7, 8 and 9: called once a module is installed.
     *
     * @param array<string, mixed> $params object: the installed module
     *
     * @return void
     */
    public function hookActionModuleInstallAfter($params)
    {
        $module = isset($params['object']) && is_object($params['object']) ? $params['object'] : null;
        if ($module === null || !isset($module->name) || $module->name === $this->name) {
            return;
        }
        $reason = $module->name . (isset($module->version) ? ' ' . $module->version : '');
        $replay = $this->replayService();
        $now = $this->now();
        $this->safely(function () use ($replay, $reason, $now) {
            $replay->replay((string) $reason, $now, 'module_install');
        });
        $this->checkVersions(true);
    }

    /**
     * PrestaShop 8: called before a module upgrade. The comparison runs at the
     * end of the request, once the new version is written.
     *
     * @param array<string, mixed> $params
     *
     * @return void
     */
    public function hookActionBeforeUpgradeModule($params)
    {
        if (!$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function([$this, 'checkAfterUpgrade']);
        }
    }

    /**
     * @return void
     */
    public function checkAfterUpgrade()
    {
        $this->checkVersions(true);
    }

    /**
     * @param bool $force
     *
     * @return void
     */
    private function checkVersions($force)
    {
        $replay = $this->replayService();
        $modules = [$this, 'moduleVersions'];
        $now = $this->now();
        $this->safely(function () use ($replay, $modules, $now, $force) {
            $replay->check(_PS_VERSION_, $modules, $now, $force);
        });
    }

    /**
     * The back office must never break because of Pathly.
     *
     * @param callable $work
     *
     * @return void
     */
    private function safely(callable $work)
    {
        try {
            $work();
        } catch (Exception $e) {
            // Network or database error: the next check tries again.
        }
    }

    // --- Front office ---------------------------------------------------------------

    /**
     * Meta tag of the proof of ownership, in the <head> of every page. No call to Pathly here.
     *
     * @param array<string, mixed> $params
     *
     * @return string
     */
    public function hookDisplayHeader($params)
    {
        return OwnershipService::metaTag($this->settings());
    }

    /**
     * Off by default. No call to Pathly here: both links were stored when the badge was turned on.
     *
     * @param array<string, mixed> $params
     *
     * @return string
     */
    public function hookDisplayFooter($params)
    {
        $badge = BadgeService::view($this->settings());
        if ($badge === null) {
            return '';
        }
        $this->context->smarty->assign(['pathly_badge' => $badge]);

        return $this->display(__FILE__, 'views/templates/hook/badge.tpl');
    }

    // --- Wiring (overridden in tests) ----------------------------------------------

    /**
     * @return Settings
     */
    public function settings()
    {
        return new Settings(new ConfigurationStore(), new PhpEncryptionCipher(_NEW_COOKIE_KEY_));
    }

    /**
     * @return array<string, string>
     */
    public function moduleVersions()
    {
        $versions = InstalledModules::versions();
        $theme = isset($this->context->shop->theme) ? $this->context->shop->theme : null;
        if (is_object($theme) && method_exists($theme, 'getName') && method_exists($theme, 'get')) {
            $versions[ReplayService::THEME_PREFIX . $theme->getName()] = (string) $theme->get('version');
        }

        return $versions;
    }

    /**
     * @param string|null $key
     *
     * @return Client
     */
    protected function client($key = null)
    {
        return new Client(
            $key !== null ? $key : (string) $this->settings()->apiKey(),
            $this->transport(),
            'PathlyPrestaShop/' . $this->version . ' PrestaShop/' . _PS_VERSION_
        );
    }

    /**
     * @return PrestaShop\Module\Pathly\Api\Transport
     */
    protected function transport()
    {
        return new CurlTransport(10);
    }

    /**
     * @return int
     */
    protected function now()
    {
        return time();
    }

    /**
     * @return FlowService
     */
    private function flowService()
    {
        return new FlowService($this->client(), $this->settings());
    }

    /**
     * @return ReplayService
     */
    private function replayService()
    {
        return new ReplayService($this->client(), $this->settings(), [
            'url' => $this->shopUrl(),
            'platformVersion' => _PS_VERSION_,
            'moduleVersion' => (string) $this->version,
        ]);
    }

    /**
     * @return string
     */
    private function shopUrl()
    {
        return (string) $this->context->shop->getBaseURL(true);
    }

    /**
     * @return bool
     */
    private function isAdmin()
    {
        return isset($this->context->employee) && $this->context->employee->isSuperAdmin();
    }

    /**
     * @return string
     */
    private function settingsLink()
    {
        return (string) $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
    }

    /**
     * Same token as the module page URL: tied to the employee and the shop secret.
     *
     * @return string
     */
    private function formToken()
    {
        return Tools::getAdminTokenLite('AdminModules');
    }

    /**
     * @param int|false $timestamp
     *
     * @return string
     */
    private function formatDate($timestamp)
    {
        return $timestamp ? date('Y-m-d H:i', (int) $timestamp) : '';
    }
}
