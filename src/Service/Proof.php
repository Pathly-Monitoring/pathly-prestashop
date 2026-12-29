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
 * Proof of ownership in one click: a meta tag in the head of the home page.
 *
 * When the administrator saves an API key, Pathly gives a verification tag.
 * The module prints it: no file to upload, no DNS record to change. The tag
 * is asked only after a key was saved, and kept only if it is harmless.
 */
class Proof
{
    public const DEFAULT_NAME = 'pathly-verification';

    /** Seconds between two requests while the shop has no tag. */
    public const RETRY_SEC = 3600;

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
     * Keeps only a harmless tag: letters, digits, dash and underscore.
     *
     * @param mixed $answer answer of GET /v1/sites/{site}/ownership-proof
     *
     * @return array{name: string, content: string}|null
     */
    public static function sanitize($answer)
    {
        if (!is_array($answer)) {
            return null;
        }
        // Real answer of the API: `metaValue` (the token) and `metaTag` (the whole tag). `content` and `name` are old shapes.
        $content = $answer['metaValue'] ?? ($answer['content'] ?? null);
        if (!is_string($content)) {
            return null;
        }
        $name = self::DEFAULT_NAME;
        if (isset($answer['metaTag']) && is_string($answer['metaTag']) && preg_match('/name="([^"]*)"/', $answer['metaTag'], $found) === 1) {
            $name = $found[1];
        } elseif (isset($answer['name']) && is_string($answer['name'])) {
            $name = $answer['name'];
        }
        if (!preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $content) || !preg_match('/^[a-z0-9-]{3,64}$/D', $name)) {
            return null;
        }

        return ['name' => $name, 'content' => $content];
    }

    /**
     * Asks Pathly for the tag and keeps it. A route not deployed yet (404) or
     * an error leaves the tag as it was.
     *
     * @param string $shopUrl
     * @param int $now
     *
     * @return bool true when a tag is now printed
     */
    public function sync($shopUrl, $now)
    {
        $this->settings->set(Settings::PROOF_ATTEMPT_AT, $now);
        $site = Links::siteHost($shopUrl);
        if ($site === '') {
            return $this->tag() !== null;
        }
        try {
            $tag = self::sanitize($this->client->ownershipProof($site));
        } catch (ApiException $e) {
            return $this->tag() !== null;
        }
        if ($tag === null) {
            $this->settings->set(Settings::PROOF, null);

            return false;
        }
        $this->settings->setJson(Settings::PROOF, $tag);

        return true;
    }

    /**
     * Tries again, once an hour at most, while the shop is connected and has no tag.
     *
     * @param string $shopUrl
     * @param int $now
     *
     * @return bool true when a tag was obtained by this call
     */
    public function retry($shopUrl, $now)
    {
        if (!$this->settings->isConfigured() || $this->tag() !== null) {
            return false;
        }
        if ($now - (int) $this->settings->get(Settings::PROOF_ATTEMPT_AT) < self::RETRY_SEC) {
            return false;
        }

        return $this->sync($shopUrl, $now);
    }

    /**
     * The tag to print, only on a connected shop.
     *
     * @return array{name: string, content: string}|null
     */
    public function tag()
    {
        return $this->settings->isConfigured() ? self::sanitize($this->settings->json(Settings::PROOF)) : null;
    }
}
