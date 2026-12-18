<?php

namespace PrestaShop\Module\Pathly\Tests;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\Pathly\Adapter\ConfigurationStore;
use PrestaShop\Module\Pathly\Adapter\InstalledModules;
use PrestaShop\Module\Pathly\Adapter\PhpEncryptionCipher;
use PrestaShop\Module\Pathly\Api\CurlTransport;
use PrestaShop\Module\Pathly\Config\Settings;
use PrestaShop\Module\Pathly\Tests\Support\FakeTransport;

/**
 * The module class, run against the PrestaShop doubles of tests/stubs.
 */
class ModuleTest extends TestCase
{
    public const NOW = 1793600000;

    /** @var FakeTransport */
    private $api;

    /** @var \TestablePathly */
    private $module;

    protected function setUp(): void
    {
        \Configuration::$values = [];
        \Tools::$values = [];
        \Db::$rows = [['name' => 'ps_checkout', 'version' => '1.0.0']];
        \Module::$installResult = true;
        \Context::reset();
        $this->api = new FakeTransport();
        $this->module = new \TestablePathly($this->api, self::NOW);
    }

    private function submit($action, array $values = [])
    {
        \Tools::$values = array_merge([
            'submitPathly' => '1',
            'pathly_token' => 'token-AdminModules',
            'pathly_action' => $action,
        ], $values);

        return $this->module->getContent();
    }

    private function connected()
    {
        $this->module->settings()->saveApiKey('sp_testkey1234');
    }

    public function testIdentityAndInstall()
    {
        $this->assertSame('pathly', $this->module->name);
        $this->assertSame('1.7.7.0', $this->module->ps_versions_compliancy['min']);
        $this->assertTrue($this->module->install());
        $this->assertSame(\Pathly::HOOKS, $this->module->registeredHooks);
        \Module::$installResult = false;
        $this->assertFalse($this->module->install());
        $this->assertSame([], $this->api->calls);
    }

    public function testUninstallDeletesEverySetting()
    {
        $this->connected();
        \Configuration::$values['PS_OTHER'] = 'kept';
        $this->assertTrue($this->module->uninstall());
        $this->assertSame(['PS_OTHER' => 'kept'], \Configuration::$values);
    }

    public function testOnlyASuperAdminSeesTheSettings()
    {
        \Context::getContext()->employee->superAdmin = false;
        $this->assertStringStartsWith('[error]', $this->module->getContent());
        $this->assertSame('', $this->module->hookDashboardZoneOne([]));
        \Context::getContext()->employee = null;
        $this->assertStringStartsWith('[error]', $this->module->getContent());
    }

    public function testSettingsPageWithoutSubmit()
    {
        $this->assertSame('[fetch configure.tpl]', $this->module->getContent());
        $vars = \Context::getContext()->smarty->vars['pathly'];
        $this->assertFalse($vars['configured']);
        $this->assertSame('https://pathlyhq.com/fr/login?mode=signup&ref=prestashop&utm_source=prestashop&utm_medium=cms_module', $vars['signupUrl']);
        $this->assertSame('index.php?controller=AdminModules&configure=pathly', $vars['action']);
        $this->assertSame('token-AdminModules', $vars['token']);
        $this->assertNull($vars['pingUrl']);
        $this->assertSame('/modules/pathly/views/js/configure.js?v=1.0.0', $vars['jsUrl']);
        $this->assertSame([], $this->api->calls);
    }

    public function testAWrongTokenIsRefused()
    {
        $out = $this->submit('save_key', ['pathly_token' => 'forged', 'pathly_api_key' => 'sp_testkey1234']);
        $this->assertStringStartsWith('[error] The form has expired', $out);
        $this->assertSame([], $this->api->calls);
    }

    public function testUnknownActionDoesNothing()
    {
        $this->assertSame('[fetch configure.tpl]', $this->submit('nope'));
    }

    public function testSaveKeyRejectsSomethingElse()
    {
        $this->assertStringStartsWith('[error] This is not a Pathly API key', $this->submit('save_key', ['pathly_api_key' => 'hello']));
        $this->assertSame([], $this->api->calls);
    }

    public function testSaveKeyConnectsAndCreatesThePing()
    {
        $this->api
            ->on('GET', '/v1/account', 200, ['organization' => ['name' => 'Boutique']])
            ->on('GET', '/v1/scenarios', 200, ['items' => []])
            ->on('POST', '/v1/scenarios', 201, ['id' => 'ping-1'])
            ->on('POST', '/v1/ownership/token', 200, ['metaName' => 'pathly-site-verification', 'token' => 'pv_abcdef123456', 'verified' => false])
            ->on('POST', '/v1/ownership/check', 200, ['verified' => true]);
        $out = $this->submit('save_key', ['pathly_api_key' => ' sp_testkey1234 ']);
        $this->assertStringContainsString('[ok] Your shop is connected to Pathly.', $out);
        $this->assertStringContainsString('[ok] Pathly confirmed that this shop is yours.', $out);
        $this->assertStringContainsString('Pathly now checks every 5 minutes that your shop answers.', $out);
        $this->assertSame([
            'GET /v1/account', 'POST /v1/ownership/token', 'POST /v1/ownership/check', 'GET /v1/scenarios?limit=100', 'POST /v1/scenarios',
        ], $this->api->paths());
        $settings = $this->module->settings();
        $this->assertSame('sp_testkey1234', $settings->apiKey());
        $this->assertSame('Boutique', $settings->get(Settings::ORG_NAME));
        $this->assertSame('ping-1', $settings->get(Settings::PING_ID));
        $this->assertSame(['core' => '8.2.0', 'modules' => ['ps_checkout' => '1.0.0']], $settings->json(Settings::SNAPSHOT));
        $this->assertSame('https://shop.example/', $this->api->calls[1]['body']['url']);
        $this->assertSame('https://shop.example/', $this->api->calls[4]['body']['url']);
        $this->assertSame("<meta name=\"pathly-site-verification\" content=\"pv_abcdef123456\">\n", $this->module->hookDisplayHeader([]));
        $this->assertStringNotContainsString('sp_testkey1234', json_encode(\Context::getContext()->smarty->vars));
        $this->assertSame('PathlyPrestaShop/1.0.0 PrestaShop/8.2.0', $this->api->calls[0]['headers']['User-Agent']);
    }

    public function testSaveKeyAttachesAnExistingPing()
    {
        $this->api
            ->on('GET', '/v1/account', 200, [])
            ->on('GET', '/v1/scenarios', 200, ['items' => [['id' => 'ping-1', 'type' => 'http', 'url' => 'https://shop.example']]]);
        $out = $this->submit('save_key', ['pathly_api_key' => 'sp_testkey1234']);
        $this->assertStringContainsString('Pathly already checked that your shop answers: the module uses this check.', $out);
        $this->assertStringContainsString('[warning] Pathly could not yet confirm that this shop is yours: Pathly answered with an error:', $out);
        $this->assertSame('', $this->module->settings()->get(Settings::ORG_NAME) ?: '');
    }

    public function testSaveKeyWarnsWhenThePingCannotBeCreated()
    {
        $this->api
            ->on('GET', '/v1/account', 200, [])
            ->on('GET', '/v1/scenarios', 200, ['items' => []])
            ->on('POST', '/v1/scenarios', 403, ['error' => 'limit', 'code' => 'PLAN_LIMIT']);
        $out = $this->submit('save_key', ['pathly_api_key' => 'sp_testkey1234']);
        $this->assertStringContainsString('[warning] The availability check of your shop could not be created: Your Pathly plan has reached its limit.', $out);
    }

    /**
     * @dataProvider apiErrors
     */
    public function testApiErrorsAreExplained($status, $body, $expected)
    {
        $this->api->on('GET', '/v1/account', $status, $body);
        $out = $this->submit('save_key', ['pathly_api_key' => 'sp_testkey1234']);
        $this->assertStringContainsString($expected, $out);
        $this->assertFalse($this->module->settings()->isConfigured());
    }

    public function apiErrors()
    {
        return [
            'revoked' => [401, ['error' => 'x'], 'Pathly refused this API key'],
            'scope' => [403, ['error' => 'x'], 'This API key lacks a permission'],
            'busy' => [429, ['code' => 'assistant_busy'], 'Pathly is very busy'],
            'quota' => [403, ['code' => 'assistant_quota'], 'all of today'],
            'off' => [403, ['code' => 'assistant_off'], 'Automatic preparation is paused'],
            'blocked' => [400, ['code' => 'url_blocked'], 'cannot be checked from the internet'],
            'other' => [500, ['error' => 'Oups'], 'Pathly answered with an error: Oups'],
        ];
    }

    public function testNetworkErrorIsExplained()
    {
        $this->api->failNetwork('GET', '/v1/account');
        $this->assertStringContainsString('Pathly cannot be reached from your server', $this->submit('save_key', ['pathly_api_key' => 'sp_testkey1234']));
    }

    public function testDisconnect()
    {
        $this->connected();
        $this->assertStringContainsString('[ok] The API key is deleted', $this->submit('disconnect'));
        $this->assertFalse($this->module->settings()->isConfigured());
    }

    public function testLumiNeedsTheOwnerConfirmation()
    {
        $this->connected();
        $this->assertStringContainsString('[error] Confirm that you manage this shop.', $this->submit('lumi'));
        $this->assertSame([], $this->api->calls);
    }

    public function testLumiStartsAndTheSettingsPageFollowsIt()
    {
        $this->connected();
        $this->api
            ->on('POST', '/v1/flow-assistant/detect', 200, ['available' => true, 'siteKind' => 'prestashop'])
            ->on('POST', '/v1/flow-assistant/trials', 202, ['id' => 'trial-1'])
            ->on('GET', '/v1/flow-assistant/trials/trial-1', 200, ['item' => ['status' => 'exploring']]);
        $this->assertSame('[fetch configure.tpl]', $this->submit('lumi', ['pathly_confirm_owner' => '1']));
        $vars = \Context::getContext()->smarty->vars['pathly'];
        $this->assertSame(['state' => 'running', 'status' => 'exploring'], $vars['lumi']);
        $this->assertNull($vars['lumiError']);
    }

    /**
     * @dataProvider lumiReasons
     */
    public function testLumiUnavailableReasons($reason, $expected)
    {
        $this->connected();
        $this->api->on('POST', '/v1/flow-assistant/detect', 200, ['available' => false, 'reason' => $reason]);
        $this->assertStringContainsString($expected, $this->submit('lumi', ['pathly_confirm_owner' => '1']));
    }

    public function lumiReasons()
    {
        return [
            ['quota', 'all of today'],
            ['unreachable', 'Pathly cannot reach your shop'],
            ['url_blocked', 'local or private address'],
            ['off', 'Automatic preparation is paused'],
        ];
    }

    public function testLumiErrorOnTheSettingsPage()
    {
        $this->connected();
        $this->module->settings()->set(Settings::TRIAL_ID, 't1');
        $this->api->on('GET', '/v1/flow-assistant/trials/t1', 500, ['error' => 'boom']);
        $this->module->getContent();
        $this->assertSame('Pathly answered with an error: boom', \Context::getContext()->smarty->vars['pathly']['lumiError']);
    }

    public function testValidateCancelAndReplay()
    {
        $this->connected();
        $settings = $this->module->settings();
        $settings->set(Settings::TRIAL_ID, 't1');
        $this->api
            ->on('POST', '/v1/flow-assistant/trials/t1/save', 201, ['item' => ['id' => 'flow-1']])
            ->on('POST', '/v1/deploy-signal', 202, ['id' => 'ds-1']);
        $this->assertStringContainsString('[ok] Your checkout test is saved.', $this->submit('validate', ['pathly_index' => '1']));
        $vars = \Context::getContext()->smarty->vars['pathly'];
        $this->assertSame('https://pathlyhq.com/monitors/flow-1', $vars['flowUrl']);
        $this->assertNull($vars['lumi']);

        $this->assertStringContainsString('[ok] Thank you. Pathly replays your tests now.', $this->submit('deploy_signal'));
        $this->assertSame('update announced by hand', $settings->get(Settings::LAST_REPLAY_REASON));
        $signal = $this->api->calls[1];
        $this->assertSame('POST', $signal['method']);
        $this->assertSame([
            'url' => 'https://shop.example/', 'source' => 'prestashop', 'trigger' => 'manual', 'detail' => 'update announced by hand',
            'platformVersion' => '8.2.0', 'moduleVersion' => '1.0.0',
        ], $signal['body']);
        $this->assertStringStartsWith('ps-deploy-', $signal['headers']['Idempotency-Key']);
        $this->assertStringContainsString('[warning] Pathly already replayed your tests', $this->submit('deploy_signal'));

        $settings->set(Settings::TRIAL_ID, 't2');
        $this->submit('cancel_trial');
        $this->assertNull($settings->get(Settings::TRIAL_ID));
    }

    public function testBadgeOnAndOff()
    {
        $this->connected();
        $page = ['id' => 'sp1', 'public' => true, 'url' => 'https://pathlyhq.com/status/a', 'badgeUrl' => 'https://api.pathlyhq.com/public/status/a/badge.svg'];
        $this->api
            ->on('GET', '/v1/status-pages', 200, ['items' => []])
            ->on('POST', '/v1/status-pages', 201, $page)
            ->on('PATCH', '/v1/status-pages/sp1', 200, $page);
        $this->assertSame('', $this->module->hookDisplayFooter([]));
        $this->assertStringContainsString('[ok] The badge is shown', $this->submit('badge_on'));
        $this->assertTrue(\Context::getContext()->smarty->vars['pathly']['badgeEnabled']);
        $calls = count($this->api->calls);
        $this->assertSame('[display badge.tpl]', $this->module->hookDisplayFooter([]));
        $this->assertSame(['badgeUrl' => $page['badgeUrl'], 'statusUrl' => $page['url']], \Context::getContext()->smarty->vars['pathly_badge']);
        $this->assertCount($calls, $this->api->calls);
        $this->assertStringContainsString('[ok] The badge is hidden.', $this->submit('badge_off'));
        $this->assertSame('', $this->module->hookDisplayFooter([]));
    }

    public function testDashboardWidget()
    {
        $this->assertSame('[display dashboard.tpl]', $this->module->hookDashboardZoneOne([]));
        $this->assertSame(['configured' => false], \Context::getContext()->smarty->vars['pathly']);

        $this->connected();
        $settings = $this->module->settings();
        $settings->set(Settings::PING_ID, 'ping-1');
        $settings->set(Settings::LAST_REPLAY_AT, self::NOW - 60);
        $settings->set(Settings::LAST_REPLAY_REASON, 'ps_checkout 1 → 2');
        $this->api
            ->on('GET', '/v1/account', 200, ['plan' => ['name' => 'Solo']])
            ->on('GET', '/v1/scenarios/ping-1', 200, ['lastStatus' => 'fail'])
            ->on('GET', '/v1/runs', 200, ['items' => [['id' => 'r1', 'status' => 'fail', 'created_at' => '2026-11-02T10:00:00Z']]])
            ->on('GET', '/v1/runs/r1', 200, []);
        $this->module->hookDashboardZoneOne([]);
        $vars = \Context::getContext()->smarty->vars;
        $this->assertSame(date('Y-m-d H:i', strtotime('2026-11-02T10:00:00Z')), $vars['pathly']['lastFailure']['at']);
        $this->assertSame(date('Y-m-d H:i', self::NOW - 60), $vars['pathly']['lastReplay']['at']);
        $this->assertSame('index.php?controller=AdminModules&configure=pathly', $vars['pathly_settings_url']);
        $this->assertSame('1 problem on your shop', $vars['pathly']['summary']['headline']);

        $settings->set(Settings::DASHBOARD_CACHE, null);
        $this->api->on('GET', '/v1/runs/r1', 200, []);
        \Configuration::$values[Settings::DASHBOARD_CACHE] = json_encode([
            'configured' => true, 'fetchedAt' => self::NOW, 'lastFailure' => ['at' => 'not a date'],
        ]);
        $this->module->hookDashboardZoneOne([]);
        $this->assertSame('', \Context::getContext()->smarty->vars['pathly']['lastFailure']['at']);
    }

    public function testDashboardSummaryFromTheApi()
    {
        $this->connected();
        $settings = $this->module->settings();
        $settings->set(Settings::FLOW_ID, 'flow-1');
        $this->api
            ->on('GET', '/v1/account', 200, [])
            ->on('GET', '/v1/scenarios/flow-1', 200, ['lastStatus' => 'ok'])
            ->on('GET', '/v1/runs', 200, ['items' => []])
            ->on('GET', '/v1/overview', 200, [
                'problems' => [],
                'testsPassed' => 42,
                'proposals' => [
                    ['title' => 'Tester le formulaire de contact', 'url' => 'https://pathlyhq.com/proposals/p1'],
                    ['title' => 'Lien douteux', 'url' => 'https://evil.example/'],
                    ['title' => ''],
                    'broken',
                ],
            ]);
        $this->module->hookDashboardZoneOne([]);
        $vars = \Context::getContext()->smarty->vars;
        $summary = $vars['pathly']['summary'];
        $this->assertTrue($summary['ok']);
        $this->assertSame('All is well', $summary['headline']);
        $this->assertSame('42 tests passed in the last 7 days', $summary['passed']);
        $this->assertSame([
            ['title' => 'Tester le formulaire de contact', 'url' => 'https://pathlyhq.com/proposals/p1'],
            ['title' => 'Lien douteux', 'url' => 'https://pathlyhq.com'],
        ], $summary['proposals']);
        $this->assertSame('token-AdminModules', $vars['pathly_token']);
        $this->assertContains('GET /v1/overview?url=https%3A%2F%2Fshop.example%2F', $this->api->paths());
    }

    /**
     * @dataProvider summaries
     */
    public function testDashboardHeadlines($overview, $headline, $passed)
    {
        $this->connected();
        $this->api
            ->on('GET', '/v1/account', 200, [])
            ->on('GET', '/v1/overview', 200, $overview);
        $this->module->hookDashboardZoneOne([]);
        $summary = \Context::getContext()->smarty->vars['pathly']['summary'];
        $this->assertSame($headline, $summary['headline']);
        $this->assertSame($passed, $summary['passed']);
        $this->assertFalse($summary['ok']);
    }

    public function summaries()
    {
        return [
            'cart' => [['problems' => [['area' => 'cart', 'title' => 'Le bouton Commander ne répond plus']], 'testsPassed' => 1], '1 problem on your cart', '1 test passed in the last 7 days'],
            'unknown area' => [['problems' => [['area' => 'galaxy']]], '1 problem on your shop', ''],
            'no area' => [['problems' => [['title' => 'Panne']]], '1 problem on your shop', ''],
            'payment' => [['problems' => [['area' => 'payment']], 'testsPassed' => -3], '1 problem on the payment page', '0 tests passed in the last 7 days'],
            'several' => [['problems' => [['area' => 'login'], ['area' => 'contact'], 'x']], '2 problems on your shop', ''],
        ];
    }

    public function testDashboardSummaryWithoutTheOverviewRoute()
    {
        $this->connected();
        $settings = $this->module->settings();
        $settings->set(Settings::PING_ID, 'ping-1');
        $settings->set(Settings::FLOW_ID, 'flow-1');
        $this->api
            ->on('GET', '/v1/account', 200, [])
            ->on('GET', '/v1/scenarios/ping-1', 200, ['lastStatus' => 'ok'])
            ->on('GET', '/v1/scenarios/flow-1', 200, ['lastStatus' => 'error'])
            ->on('GET', '/v1/runs', 200, ['items' => []]);
        $this->module->hookDashboardZoneOne([]);
        $summary = \Context::getContext()->smarty->vars['pathly']['summary'];
        $this->assertSame('1 problem on your cart', $summary['headline']);
        $this->assertSame('', $summary['passed']);

        $settings->set(Settings::DASHBOARD_CACHE, null);
        $this->api->set('GET', '/v1/overview', 500, ['error' => 'down']);
        $this->module->hookDashboardZoneOne([]);
        $this->assertTrue(\Context::getContext()->smarty->vars['pathly']['unreachable']);
    }

    public function testVerificationTagInTheHead()
    {
        $this->assertSame('', $this->module->hookDisplayHeader([]));
        $settings = $this->module->settings();
        $settings->set(Settings::VERIFY_TOKEN, 'pv_abcdef123456');
        $settings->set(Settings::VERIFY_META, 'pathly-site-verification');
        $this->assertSame("<meta name=\"pathly-site-verification\" content=\"pv_abcdef123456\">\n", $this->module->hookDisplayHeader([]));
        // Changed in the database by something else: never printed.
        $settings->set(Settings::VERIFY_TOKEN, '"><script>alert(1)</script>');
        $this->assertSame('', $this->module->hookDisplayHeader([]));
        $settings->set(Settings::VERIFY_TOKEN, 'pv_abcdef123456');
        $settings->set(Settings::VERIFY_META, '"><b');
        $this->assertSame('', $this->module->hookDisplayHeader([]));
    }

    /**
     * @dataProvider proofs
     */
    public function testProofOfOwnershipMessages($token, $check, $expected)
    {
        $this->api
            ->on('GET', '/v1/account', 200, [])
            ->on('GET', '/v1/scenarios', 200, ['items' => [['id' => 'ping-1', 'type' => 'http', 'url' => 'https://shop.example']]])
            ->on('POST', '/v1/ownership/token', $token[0], $token[1])
            ->on('POST', '/v1/ownership/check', $check[0], $check[1]);
        $out = $this->submit('save_key', ['pathly_api_key' => 'sp_testkey1234']);
        $this->assertStringContainsString($expected, $out);
        $this->assertSame('[fetch configure.tpl]', substr($out, -strlen('[fetch configure.tpl]')));
    }

    public function proofs()
    {
        $token = [200, ['token' => 'pv_abcdef123456']];

        return [
            'already verified' => [[200, ['verified' => true]], [500, []], '[ok] Pathly confirmed that this shop is yours.'],
            'pending' => [$token, [200, ['verified' => false]], '[ok] A verification tag is now in your shop.'],
            'check fails' => [$token, [502, ['error' => 'x']], '[ok] A verification tag is now in your shop.'],
            'no token' => [[200, []], [200, ['verified' => true]], '[warning] Pathly could not yet confirm that this shop is yours. Connect the key again'],
            'invalid token' => [[200, ['token' => 'bad token!']], [200, ['verified' => true]], '[warning] Pathly could not yet confirm that this shop is yours. Connect the key again'],
            'key refused on check' => [$token, [401, ['error' => 'x']], '[warning] Pathly could not yet confirm that this shop is yours: Pathly refused this API key.'],
        ];
    }

    public function testSettingsPageShowsTheProof()
    {
        $this->connected();
        $settings = $this->module->settings();
        $settings->set(Settings::FLOW_ID, 'flow-1');
        $settings->set(Settings::VERIFY_TOKEN, 'pv_abcdef123456');
        $this->module->getContent();
        $vars = \Context::getContext()->smarty->vars['pathly'];
        $this->assertFalse($vars['verified']);
        $this->assertTrue($vars['verifyPending']);
        $settings->set(Settings::VERIFIED, '1');
        $this->module->getContent();
        $vars = \Context::getContext()->smarty->vars['pathly'];
        $this->assertTrue($vars['verified']);
        $this->assertFalse($vars['verifyPending']);
    }

    public function testModuleInstallSendsTheSignal()
    {
        $this->connected();
        $settings = $this->module->settings();
        $settings->setJson(Settings::SNAPSHOT, ['core' => '8.2.0', 'modules' => []]);
        $this->api->on('POST', '/v1/deploy-signal', 202, ['id' => 'ds-1']);
        $this->module->hookActionModuleInstallAfter([]);
        $this->module->hookActionModuleInstallAfter(['object' => 'not a module']);
        $this->module->hookActionModuleInstallAfter(['object' => $this->module]);
        $this->module->hookActionModuleInstallAfter(['object' => (object) ['version' => '1.0']]);
        $this->assertSame([], $this->api->calls);

        $this->module->hookActionModuleInstallAfter(['object' => (object) ['name' => 'ps_checkout', 'version' => '1.0.0']]);
        $this->assertSame(['POST /v1/deploy-signal'], $this->api->paths());
        $this->assertSame('module_install', $this->api->calls[0]['body']['trigger']);
        $this->assertSame('ps_checkout 1.0.0', $settings->get(Settings::LAST_REPLAY_REASON));
        $this->assertSame(['ps_checkout' => '1.0.0'], $settings->json(Settings::SNAPSHOT)['modules']);

        $settings->set(Settings::LAST_REPLAY_AT, 0);
        $this->module->hookActionModuleInstallAfter(['object' => (object) ['name' => 'ps_other']]);
        $this->assertSame('ps_other', $settings->get(Settings::LAST_REPLAY_REASON));
    }

    public function testTheThemeIsComparedLikeAModule()
    {
        \Context::getContext()->shop->theme = new \StubTheme('classic', '2.1.0');
        $module = new \TestablePathly($this->api, self::NOW);
        $this->assertSame(['ps_checkout' => '1.0.0', 'theme:classic' => '2.1.0'], $module->moduleVersions());
    }

    public function testUpgradeTo110RegistersTheNewHooks()
    {
        require_once __DIR__ . '/../../upgrade/upgrade-1.1.0.php';
        \Configuration::$values['PATHLY_DASHBOARD_CACHE'] = '{}';
        $this->assertTrue(upgrade_module_1_1_0($this->module));
        $this->assertSame(\Pathly::HOOKS, $this->module->registeredHooks);
        $this->assertArrayNotHasKey('PATHLY_DASHBOARD_CACHE', \Configuration::$values);
    }

    public function testBackOfficeHeaderComparesVersionsAndLoadsTheCss()
    {
        $this->assertSame('', $this->module->hookDisplayBackOfficeHeader([]));
        \Tools::$values = ['controller' => 'AdminDashboard'];
        $this->assertStringContainsString('views/css/admin.css?v=1.0.0', $this->module->hookDisplayBackOfficeHeader([]));
        \Tools::$values = ['configure' => 'pathly'];
        $this->assertStringContainsString('admin.css', $this->module->hookDisplayBackOfficeHeader([]));

        $this->connected();
        $settings = $this->module->settings();
        $settings->set(Settings::FLOW_ID, 'flow-1');
        $settings->setJson(Settings::SNAPSHOT, ['core' => '8.1.0', 'modules' => ['ps_checkout' => '1.0.0']]);
        $this->api->on('POST', '/v1/deploy-signal', 202, ['id' => 'ds-1', 'runs' => 2]);
        $this->module->hookDisplayBackOfficeHeader([]);
        $this->assertSame('PrestaShop 8.1.0 → 8.2.0', $settings->get(Settings::LAST_REPLAY_REASON));
    }

    public function testTheBackOfficeNeverBreaks()
    {
        $this->connected();
        $this->module->settings()->setJson(Settings::SNAPSHOT, ['core' => '8.1.0', 'modules' => []]);
        $this->module->failVersions = true;
        $this->assertSame('', $this->module->hookDisplayBackOfficeHeader([]));
    }

    public function testModuleUpgradeAfterReplaysAtOnce()
    {
        $this->connected();
        $settings = $this->module->settings();
        $settings->set(Settings::FLOW_ID, 'flow-1');
        $this->api->on('POST', '/v1/deploy-signal', 202, ['id' => 'ds-1', 'runs' => 2]);
        $this->module->hookActionModuleUpgradeAfter(['module_name' => 'ps_checkout', 'old_version' => '1.0.0', 'new_version' => '1.1.0']);
        $this->assertSame('ps_checkout 1.0.0 → 1.1.0', $settings->get(Settings::LAST_REPLAY_REASON));
        $this->assertSame(['POST /v1/deploy-signal'], $this->api->paths());
        $this->assertSame('module_upgrade', $this->api->calls[0]['body']['trigger']);
        $this->assertNotNull($settings->json(Settings::SNAPSHOT));
        $this->module->hookActionModuleUpgradeAfter([]);
        $this->assertCount(1, $this->api->calls);
    }

    public function testBeforeUpgradeComparesAtTheEndOfTheRequest()
    {
        $this->module->hookActionBeforeUpgradeModule(['moduleName' => 'ps_checkout']);
        $this->module->hookActionBeforeUpgradeModule(['moduleName' => 'ps_other']);
        $this->connected();
        $settings = $this->module->settings();
        $settings->set(Settings::FLOW_ID, 'flow-1');
        $settings->setJson(Settings::SNAPSHOT, ['core' => '8.2.0', 'modules' => ['ps_checkout' => '0.9.0']]);
        $settings->set(Settings::SNAPSHOT_CHECKED_AT, self::NOW);
        $this->api->on('POST', '/v1/deploy-signal', 202, ['id' => 'ds-1', 'runs' => 2]);
        $this->module->checkAfterUpgrade();
        $this->assertSame('ps_checkout 0.9.0 → 1.0.0', $settings->get(Settings::LAST_REPLAY_REASON));
    }

    public function testRealWiring()
    {
        $module = new \Pathly();
        $this->assertSame(['ps_checkout' => '1.0.0'], $module->moduleVersions());
        $this->assertInstanceOf(CurlTransport::class, self::invoke($module, 'transport'));
        $this->assertEqualsWithDelta(time(), self::invoke($module, 'now'), 5);
        $this->assertInstanceOf(\PrestaShop\Module\Pathly\Api\Client::class, self::invoke($module, 'client'));
    }

    private static function invoke($object, $method)
    {
        $reflection = new \ReflectionMethod($object, $method);
        if (PHP_VERSION_ID < 80100) {
            $reflection->setAccessible(true);
        }

        return $reflection->invoke($object);
    }

    public function testAdapters()
    {
        $store = new ConfigurationStore();
        $this->assertNull($store->get('PATHLY_X'));
        $store->set('PATHLY_X', 'v');
        $this->assertSame('v', $store->get('PATHLY_X'));
        $store->delete('PATHLY_X');
        $this->assertArrayNotHasKey('PATHLY_X', \Configuration::$values);

        $cipher = new PhpEncryptionCipher('secret');
        $this->assertSame('sp_abc', $cipher->decrypt($cipher->encrypt('sp_abc')));
        $this->assertNull($cipher->decrypt('tampered'));
        $this->assertNull($cipher->decrypt('enc:'));

        \Db::$rows = [['name' => 'a', 'version' => '1'], ['name' => 'b', 'version' => '2']];
        $this->assertSame(['a' => '1', 'b' => '2'], InstalledModules::versions());
        $this->assertStringContainsString('FROM `ps_module`', \Db::$lastQuery);
        \Db::$rows = false;
        $this->assertSame([], InstalledModules::versions());
    }
}
