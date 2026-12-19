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
 * Signal "I deployed" sent to Pathly: it replays the tests and compares.
 *
 * Sent after an update of PrestaShop or of a module, and by the button of the
 * settings page. It carries the address of the shop and the cause. Nothing else.
 */
class DeploySignal
{
    public const REASONS = ['update_prestashop', 'update_module', 'manual'];

    /** Seconds between two signals: a batch of updates sends only one. */
    public const MIN_INTERVAL = 600;

    public const SENT = 'sent';
    public const THROTTLED = 'throttled';
    public const UNAVAILABLE = 'unavailable';

    /** @var Client */
    private $client;

    /** @var Settings */
    private $settings;

    public function __construct(Client $client, Settings $settings)
    {
        $this->client = $client;
        $this->settings = $settings;
    }

    /**
     * Sends the signal. A route not deployed yet (404) is not an error for the
     * administrator: the result is UNAVAILABLE. Other API errors are thrown.
     *
     * @param string $shopUrl
     * @param string $reason one of REASONS
     * @param int $now
     *
     * @return string SENT, THROTTLED or UNAVAILABLE
     *
     * @throws ApiException
     */
    public function send($shopUrl, $reason, $now)
    {
        $site = Links::siteHost($shopUrl);
        if ($site === '' || !$this->settings->isConfigured()) {
            return self::UNAVAILABLE;
        }
        if ($now - (int) $this->settings->get(Settings::DEPLOY_TRY_AT) < self::MIN_INTERVAL) {
            return self::THROTTLED;
        }
        $reason = in_array($reason, self::REASONS, true) ? $reason : 'manual';
        $this->settings->set(Settings::DEPLOY_TRY_AT, $now);
        try {
            $this->client->signalDeployed($site, $shopUrl, $reason);
        } catch (ApiException $e) {
            if ($e->getStatus() === 404) {
                return self::UNAVAILABLE;
            }
            throw $e;
        }
        $this->settings->set(Settings::DEPLOY_AT, $now);
        $this->settings->set(Settings::DEPLOY_REASON, $reason);
        $this->settings->set(Settings::STATUS_CACHE, null);

        return self::SENT;
    }

    /**
     * The reason of an update seen by the comparison of versions.
     *
     * @param string $difference "PrestaShop 8.1.0 → 8.2.0", "ps_checkout 1.0 → 1.1"
     *
     * @return string
     */
    public static function reasonOf($difference)
    {
        return strpos((string) $difference, 'PrestaShop ') === 0 ? 'update_prestashop' : 'update_module';
    }
}
