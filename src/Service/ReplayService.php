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

namespace PrestaShop\Module\Pathly\Service;

use PrestaShop\Module\Pathly\Api\ApiException;
use PrestaShop\Module\Pathly\Api\Client;
use PrestaShop\Module\Pathly\Config\Settings;

if (!defined('_PS_VERSION_')) {
    exit; // @codeCoverageIgnore
}

/**
 * "I updated my shop": sends POST /v1/deploy-signal after an update of
 * PrestaShop, of a module or of the theme, and Pathly replays the tests.
 *
 * Three signals: the native hooks when the PrestaShop version has one, a
 * comparison of the installed versions, made at most every 5 minutes from the
 * back office, and the manual button. The list of modules stays in the shop:
 * only the name of the updated module or theme goes to Pathly.
 */
class ReplayService
{
    /** Seconds between two comparisons of the installed versions. */
    public const CHECK_EVERY = 300;

    /** Seconds between two replays: a batch of updates triggers only one. */
    public const REPLAY_EVERY = 600;

    /** Key of the theme in the list of versions, next to the modules. */
    public const THEME_PREFIX = 'theme:';

    /** @var Client */
    private $client;

    /** @var Settings */
    private $settings;

    /** @var array<string, string> url, platformVersion, moduleVersion */
    private $shop;

    /**
     * @param Client $client
     * @param Settings $settings
     * @param array<string, string> $shop url, platformVersion, moduleVersion
     */
    public function __construct(Client $client, Settings $settings, array $shop = [])
    {
        $this->client = $client;
        $this->settings = $settings;
        $this->shop = $shop;
    }

    /**
     * Compares the installed versions with the last snapshot.
     *
     * @param string $coreVersion
     * @param callable $modules returns array<string, string> name => version
     * @param int $now
     * @param bool $force skip the 5-minute pause (right after an update)
     *
     * @return string|null the reason of the replay, null when nothing changed
     */
    public function check($coreVersion, callable $modules, $now, $force = false)
    {
        if (!$this->settings->isConfigured()) {
            return null;
        }
        $checkedAt = (int) $this->settings->get(Settings::SNAPSHOT_CHECKED_AT);
        if (!$force && $now - $checkedAt < self::CHECK_EVERY) {
            return null;
        }
        $this->settings->set(Settings::SNAPSHOT_CHECKED_AT, $now);
        $current = ['core' => (string) $coreVersion, 'modules' => call_user_func($modules)];
        $previous = $this->settings->json(Settings::SNAPSHOT);
        $this->settings->setJson(Settings::SNAPSHOT, $current);
        if ($previous === null) {
            return null;
        }
        $reason = self::difference($previous, $current);
        if ($reason !== null) {
            $this->replay($reason, $now, self::triggerOf($reason));
        }

        return $reason;
    }

    /**
     * Stores the current versions without replaying (right after configuration).
     *
     * @param string $coreVersion
     * @param array<string, string> $modules
     * @param int $now
     *
     * @return void
     */
    public function baseline($coreVersion, array $modules, $now)
    {
        $this->settings->setJson(Settings::SNAPSHOT, ['core' => (string) $coreVersion, 'modules' => $modules]);
        $this->settings->set(Settings::SNAPSHOT_CHECKED_AT, $now);
    }

    /**
     * Sends the deploy signal. Pathly then replays every test of the shop.
     *
     * @param string $reason shown in the dashboard and sent as detail
     * @param int $now
     * @param string $trigger manual, module_install, module_upgrade, theme_update, core_update
     *
     * @return bool true when Pathly accepted the signal
     */
    public function replay($reason, $now, $trigger = 'module_upgrade')
    {
        if (!$this->settings->isConfigured()) {
            return false;
        }
        $last = (int) $this->settings->get(Settings::LAST_REPLAY_AT);
        if ($now - $last < self::REPLAY_EVERY) {
            return false;
        }
        $input = [
            'url' => isset($this->shop['url']) ? $this->shop['url'] : '',
            'source' => 'prestashop',
            'trigger' => (string) $trigger,
            'detail' => (string) $reason,
            'platformVersion' => isset($this->shop['platformVersion']) ? $this->shop['platformVersion'] : '',
            'moduleVersion' => isset($this->shop['moduleVersion']) ? $this->shop['moduleVersion'] : '',
        ];
        try {
            // One key per 10-minute window: a retry of the same request is not counted twice.
            $this->client->deploySignal($input, 'ps-deploy-' . md5($input['url'] . '|' . intdiv((int) $now, self::REPLAY_EVERY)));
        } catch (ApiException $e) {
            return false;
        }
        $this->settings->set(Settings::LAST_REPLAY_AT, $now);
        $this->settings->set(Settings::LAST_REPLAY_REASON, $reason);
        $this->settings->set(Settings::DASHBOARD_CACHE, null);

        return true;
    }

    /**
     * @param string $reason as returned by difference()
     *
     * @return string
     */
    public static function triggerOf($reason)
    {
        if (strpos($reason, 'PrestaShop ') === 0) {
            return 'core_update';
        }

        return strpos($reason, 'Theme ') === 0 ? 'theme_update' : 'module_upgrade';
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return string|null "PrestaShop 8.1.0 → 8.2.0", "ps_checkout 1.0 → 1.1", "ps_checkout", "Theme classic 2.0 → 2.1"
     */
    public static function difference(array $before, array $after)
    {
        $oldCore = isset($before['core']) ? (string) $before['core'] : '';
        if ($oldCore !== $after['core']) {
            return 'PrestaShop ' . $oldCore . ' → ' . $after['core'];
        }
        $old = isset($before['modules']) && is_array($before['modules']) ? $before['modules'] : [];
        // A snapshot taken by version 1.0.0 has no theme: its first one is not an update.
        $hadTheme = self::hasTheme($old);
        foreach ($after['modules'] as $name => $version) {
            if (!isset($old[$name])) {
                if (!$hadTheme && strpos((string) $name, self::THEME_PREFIX) === 0) {
                    continue;
                }

                return self::label($name) . ' ' . $version;
            }
            if ((string) $old[$name] !== (string) $version) {
                return self::label($name) . ' ' . $old[$name] . ' → ' . $version;
            }
        }
        $removed = array_diff_key($old, $after['modules']);

        return $removed === [] ? null : self::label(key($removed)) . ' ×';
    }

    /**
     * @param array<string, mixed> $versions
     *
     * @return bool
     */
    private static function hasTheme(array $versions)
    {
        foreach (array_keys($versions) as $name) {
            if (strpos((string) $name, self::THEME_PREFIX) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param int|string|null $name
     *
     * @return string
     */
    private static function label($name)
    {
        $name = (string) $name;

        return strpos($name, self::THEME_PREFIX) === 0 ? 'Theme ' . substr($name, strlen(self::THEME_PREFIX)) : $name;
    }
}
