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
 * Proof of ownership in one click: when the account is connected, the module
 * stores the token given by Pathly, prints it in a meta tag of the <head>
 * (hook displayHeader), then asks Pathly to read it.
 */
class OwnershipService
{
    public const DEFAULT_META = 'pathly-site-verification';

    /** Only these characters reach the HTML of the shop. */
    public const TOKEN_PATTERN = '/^[A-Za-z0-9_-]{8,128}$/';

    public const META_PATTERN = '/^[a-z][a-z0-9-]{2,63}$/';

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
     * @param string $shopUrl
     *
     * @return string verified, pending (the tag is in place, Pathly reads it later) or invalid
     */
    public function prove($shopUrl)
    {
        $answer = $this->client->ownershipToken($shopUrl);
        if (!empty($answer['verified'])) {
            $this->settings->set(Settings::VERIFIED, '1');

            return 'verified';
        }
        $token = isset($answer['token']) ? (string) $answer['token'] : '';
        $meta = isset($answer['metaName']) ? (string) $answer['metaName'] : self::DEFAULT_META;
        if (!preg_match(self::TOKEN_PATTERN, $token) || !preg_match(self::META_PATTERN, $meta)) {
            return 'invalid';
        }
        $this->settings->set(Settings::VERIFY_TOKEN, $token);
        $this->settings->set(Settings::VERIFY_META, $meta);
        $this->settings->set(Settings::VERIFIED, null);

        return $this->check($shopUrl);
    }

    /**
     * @param string $shopUrl
     *
     * @return string verified or pending
     */
    public function check($shopUrl)
    {
        try {
            $answer = $this->client->checkOwnership($shopUrl);
        } catch (ApiException $e) {
            if ($e->isAuthError()) {
                throw $e;
            }

            return 'pending';
        }
        if (empty($answer['verified'])) {
            return 'pending';
        }
        $this->settings->set(Settings::VERIFIED, '1');

        return 'verified';
    }

    /**
     * The tag printed in the <head> of every page of the shop. No call to Pathly here.
     * It stays after the proof: Pathly reads it again from time to time.
     *
     * @param Settings $settings
     *
     * @return string
     */
    public static function metaTag(Settings $settings)
    {
        $token = (string) $settings->get(Settings::VERIFY_TOKEN);
        $meta = (string) $settings->get(Settings::VERIFY_META);
        if (!preg_match(self::TOKEN_PATTERN, $token) || !preg_match(self::META_PATTERN, $meta)) {
            return '';
        }

        return '<meta name="' . htmlspecialchars($meta, ENT_QUOTES, 'UTF-8') . '" content="'
            . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">' . "\n";
    }
}
