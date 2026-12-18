<?php

/*
 * Integration scenario, run inside the official PrestaShop container:
 *   php scenario.php configure     settings, proof of ownership, Ping, Flow, badge, dashboard, deploy signals
 *   php scenario.php after-request check of the deploy signal sent at the end of the previous request (PS 8)
 *   php scenario.php clean         after uninstall: no setting left
 *
 * The API is the simulator of mock-api.php: every request it received is in /work/requests.jsonl.
 */
$step = isset($argv[1]) ? $argv[1] : 'configure';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
require '/var/www/html/config/config.inc.php';

$failures = 0;
function check($ok, $label)
{
    global $failures;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
    if (!$ok) {
        ++$failures;
    }
}

function requests()
{
    $lines = is_file('/work/requests.jsonl') ? file('/work/requests.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

    return array_map(function ($line) {
        return json_decode($line, true);
    }, $lines);
}

function seen($method, $prefix, $from = 0)
{
    foreach (array_slice(requests(), $from) as $r) {
        if ($r['method'] === $method && strpos($r['target'], $prefix) === 0) {
            return $r;
        }
    }

    return null;
}

function submit(Module $module, $action, array $values = [])
{
    $_POST = array_merge([
        'submitPathly' => '1',
        'pathly_token' => Tools::getAdminTokenLite('AdminModules'),
        'pathly_action' => $action,
    ], $values);

    return $module->getContent();
}

$context = Context::getContext();
$context->employee = new Employee(1);
$context->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
$fr = $context->language->iso_code === 'fr';
/**
 * The expected text in the language of the shop (PATHLY_IT_LANG of run.sh).
 */
function t($french, $english)
{
    global $fr;

    return $fr ? $french : $english;
}
$major = (int) explode('.', _PS_VERSION_)[0];
$major = $major === 1 ? (int) explode('.', _PS_VERSION_)[1] : $major;
echo 'PrestaShop ' . _PS_VERSION_ . ', PHP ' . PHP_VERSION . ", step $step\n";

if ($step === 'configure') {
    $module = Module::getInstanceByName('pathly');
    check($module instanceof Pathly && Module::isInstalled('pathly'), 'module installed');
    foreach (Pathly::HOOKS as $hook) {
        check($module->isRegisteredInHook($hook), "hook $hook registered");
    }
    $page = $module->getContent();
    check(strpos($page, 'utm_source=prestashop') !== false, 'settings page shows the signup link');
    check(strpos($page, t('Essayer gratuitement 14 jours', 'Try free for 14 days')) !== false && strpos($page, t('7, 19 ou 49 € HT', '7, 19 or 49 € excl. VAT')) !== false, 'settings page in the language of the shop, with the prices');
    check(strpos($page, 'Lumi') === false, 'the public name is Pathly only');
    check(requests() === [], 'nothing sent to Pathly before configuration');

    $out = submit($module, 'save_key', ['pathly_api_key' => 'sp_integration_test_key', 'pathly_token' => 'forged']);
    check(strpos($out, 'expir') !== false && requests() === [], 'forged token refused, nothing sent');

    $out = submit($module, 'save_key', ['pathly_api_key' => 'sp_wrong_key_123456']);
    check(strpos($out, 'sp_wrong_key_123456') === false, 'refused key never displayed');
    check(Configuration::get('PATHLY_API_KEY') === false, 'refused key not stored');

    $out = submit($module, 'save_key', ['pathly_api_key' => 'sp_integration_test_key']);
    check(strpos($out, 'sp_integration_test_key') === false, 'saved key never displayed');
    $stored = (string) Configuration::get('PATHLY_API_KEY');
    check($stored !== '' && strpos($stored, 'sp_integration_test_key') === false, 'key stored encrypted');
    $create = seen('POST', '/v1/scenarios');
    check($create !== null && $create['body']['type'] === 'http', 'Ping created through POST /v1/scenarios');
    check($create !== null && $create['body']['url'] === $context->shop->getBaseURL(true), 'Ping on the shop URL');
    check($create !== null && strpos($create['userAgent'], 'PathlyPrestaShop/') === 0 && strpos($create['userAgent'], 'PrestaShop/' . _PS_VERSION_) !== false, 'only module and PrestaShop versions in the user agent');
    check(Configuration::get('PATHLY_PING_ID') === 'ping-1', 'Ping id stored');
    $token = seen('POST', '/v1/ownership/token');
    check($token !== null && $token['body']['url'] === $context->shop->getBaseURL(true), 'ownership token asked for the shop URL at connection');
    check(seen('POST', '/v1/ownership/check') !== null && Configuration::get('PATHLY_VERIFIED') === '1', 'ownership checked in the same click');
    $home = (string) @file_get_contents('http://localhost/');
    $meta = '<meta name="pathly-site-verification" content="pv_integration_123">';
    check(strpos($home, $meta) !== false && strpos($home, $meta) < strpos($home, '</head>'), 'verification meta tag in the <head> of the real home page');

    $before = count(requests());
    submit($module, 'save_key', ['pathly_api_key' => 'sp_integration_test_key']);
    check(seen('POST', '/v1/scenarios', $before) === null, 'second connection attaches the Ping, no duplicate');

    submit($module, 'lumi', ['pathly_confirm_owner' => '1']);
    check(seen('POST', '/v1/flow-assistant/trials') !== null, 'Lumi trial started');
    $page = submit($module, 'nothing');
    check(strpos($page, 'pathly_index') !== false, 'Lumi proposals shown');
    submit($module, 'validate', ['pathly_index' => '0']);
    check(Configuration::get('PATHLY_FLOW_ID') === 'flow-1', 'Flow validated in one click');

    $widget = $module->hookDashboardZoneOne([]);
    check(strpos($widget, 'pathly-dashboard') !== false && strpos($widget, 'storage.example/shot.jpg') !== false, 'dashboard widget with the last failure screenshot');
    check(strpos($widget, t('1 problème sur votre panier', '1 problem on your cart')) !== false, 'widget headline: 1 problem on the cart');
    check(strpos($widget, t('12 tests réussis ces 7 derniers jours', '12 tests passed in the last 7 days')) !== false, 'widget: number of tests passed');
    check(strpos($widget, 'Tester le formulaire de contact') !== false, 'widget: proposals of Pathly');
    check(strpos($widget, t('Je viens de mettre à jour ma boutique', 'I just updated my shop')) !== false && strpos($widget, Tools::getAdminTokenLite('AdminModules')) !== false, 'widget: manual button with the admin token');
    check(strpos((string) Hook::exec('dashboardZoneOne', [], (int) $module->id), 'pathly-dashboard') !== false, 'widget rendered through the dashboardZoneOne hook');

    check($module->hookDisplayFooter([]) === '', 'badge off by default');
    submit($module, 'badge_on');
    check(strpos($module->hookDisplayFooter([]), 'badge.svg') !== false, 'badge shown once turned on');
    $home = (string) @file_get_contents('http://localhost/');
    check(strpos($home, 'api.pathlyhq.com/public/status/boutique-test/badge.svg') !== false, 'badge in the footer of the real home page');

    // Update of a module, signalled by the version comparison (every version).
    Configuration::updateValue('PATHLY_LAST_REPLAY_AT', 0);
    Configuration::updateValue('PATHLY_SNAPSHOT_CHECKED_AT', 0);
    Db::getInstance()->update('module', ['version' => '0.1.' . time()], "name = 'ps_emailsubscription'");
    $before = count(requests());
    Hook::exec('displayBackOfficeHeader', [], (int) $module->id);
    $signal = seen('POST', '/v1/deploy-signal', $before);
    check($signal !== null && $signal['body']['trigger'] === 'module_upgrade' && strpos($signal['body']['detail'], 'ps_emailsubscription') === 0, 'version comparison sends the deploy signal');
    check($signal !== null && $signal['idempotencyKey'] !== null && $signal['body']['platformVersion'] === _PS_VERSION_, 'deploy signal with idempotency key and PrestaShop version');

    // Manual button "Je viens de mettre à jour ma boutique".
    Configuration::updateValue('PATHLY_LAST_REPLAY_AT', 0);
    $before = count(requests());
    $out = submit($module, 'deploy_signal');
    $signal = seen('POST', '/v1/deploy-signal', $before);
    check($signal !== null && $signal['body']['trigger'] === 'manual' && strpos($out, t('Pathly relance vos tests', 'Pathly replays your tests')) !== false, 'manual button sends the deploy signal');
    $before = count(requests());
    $out = submit($module, 'deploy_signal', ['pathly_token' => 'forged']);
    check(seen('POST', '/v1/deploy-signal', $before) === null, 'manual button refused without the admin token');

    // Install of a module (actionModuleInstallAfter, every version).
    Configuration::updateValue('PATHLY_LAST_REPLAY_AT', 0);
    $before = count(requests());
    Hook::exec('actionModuleInstallAfter', ['object' => Module::getInstanceByName('ps_banner')], (int) $module->id);
    $signal = seen('POST', '/v1/deploy-signal', $before);
    check($signal !== null && $signal['body']['trigger'] === 'module_install' && strpos($signal['body']['detail'], 'ps_banner') === 0, 'actionModuleInstallAfter sends the deploy signal');

    if ($major >= 9) {
        Configuration::updateValue('PATHLY_LAST_REPLAY_AT', 0);
        $before = count(requests());
        Hook::exec('actionModuleUpgradeAfter', ['module_name' => 'ps_banner', 'old_version' => '2.1.0', 'new_version' => '2.1.1'], (int) $module->id);
        check(seen('POST', '/v1/deploy-signal', $before) !== null, 'actionModuleUpgradeAfter sends the deploy signal');
        check(Configuration::get('PATHLY_LAST_REPLAY_REASON') === 'ps_banner 2.1.0 → 2.1.1', 'reason of the replay kept');
    }
    if ($major === 8 || $major >= 9) {
        // actionBeforeUpgradeModule: the replay starts at the end of this request.
        Configuration::updateValue('PATHLY_LAST_REPLAY_AT', 0);
        Hook::exec('actionBeforeUpgradeModule', ['moduleName' => 'ps_banner', 'source' => null], (int) $module->id);
        Db::getInstance()->update('module', ['version' => '0.2.' . time()], "name = 'ps_emailsubscription'");
        file_put_contents('/work/mark', (string) count(requests()));
    }
}

if ($step === 'after-request' && !is_file('/work/mark')) {
    echo "  skip (no actionBeforeUpgradeModule hook in this version)\n";
} elseif ($step === 'after-request') {
    $from = (int) file_get_contents('/work/mark');
    check(seen('POST', '/v1/deploy-signal', $from) !== null, 'actionBeforeUpgradeModule sends the deploy signal after the upgrade');
}

if ($step === 'clean') {
    $left = Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "configuration` WHERE name LIKE 'PATHLY\\_%'");
    check((int) $left === 0, 'uninstall deleted every PATHLY_ setting');
    check(!Module::isInstalled('pathly'), 'module uninstalled');
    check(strpos((string) @file_get_contents('http://localhost/'), 'pathly-site-verification') === false, 'no verification tag left after uninstall');
    $leaks = array_filter(requests(), function ($r) {
        return strpos(json_encode($r['body']), '@') !== false;
    });
    check(count(requests()) > 0 && $leaks === [], 'no e-mail address in any of the ' . count(requests()) . ' requests');
}

echo $failures === 0 ? "PASS\n" : "$failures FAILURE(S)\n";
exit($failures === 0 ? 0 : 1);
