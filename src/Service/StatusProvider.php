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
 * State of the shop and proposals of Pathly, kept 5 minutes to spare the API.
 *
 * A route not deployed yet (404) gives "not available": the page says so, it
 * is not an error. Every text is cut and escaped by the template.
 */
class StatusProvider
{
    public const CACHE_SEC = 300;
    public const MAX_ITEMS = 5;
    public const MAX_TEXT = 160;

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
     * @param int $now
     *
     * @return array{available: bool, state: string, issues: string[], proposals: array<int, array{title: string, kind: string}>, fetchedAt: int}
     */
    public function get($shopUrl, $now)
    {
        $data = ['available' => false, 'state' => 'unknown', 'issues' => [], 'proposals' => [], 'fetchedAt' => (int) $now];
        $site = Links::siteHost($shopUrl);
        if ($site === '' || !$this->settings->isConfigured()) {
            return $data;
        }
        $cached = $this->settings->json(Settings::STATUS_CACHE);
        if ($cached !== null && isset($cached['fetchedAt'], $cached['state']) && $now - (int) $cached['fetchedAt'] < self::CACHE_SEC) {
            /** @var array{available: bool, state: string, issues: string[], proposals: array<int, array{title: string, kind: string}>, fetchedAt: int} $fromCache */
            $fromCache = array_merge($data, $cached);

            return $fromCache;
        }
        $cacheable = true;
        try {
            $raw = $this->client->siteStatus($site);
            $data['available'] = true;
            $data['state'] = self::stateOf(isset($raw['status']) ? $raw['status'] : null);
            $data['issues'] = self::issues($raw);
        } catch (ApiException $e) {
            $cacheable = $e->getStatus() === 404;
        }
        try {
            $data['proposals'] = self::proposals($this->client->listProposals($site));
        } catch (ApiException $e) {
            $cacheable = $cacheable && $e->getStatus() === 404;
        }
        if ($cacheable) {
            $this->settings->setJson(Settings::STATUS_CACHE, $data);
        }

        return $data;
    }

    /**
     * @param mixed $status
     *
     * @return string ok, warn, fail or unknown
     */
    public static function stateOf($status)
    {
        $status = is_string($status) ? strtolower($status) : '';
        if (in_array($status, ['ok', 'healthy', 'up', 'pass', 'passed'], true)) {
            return 'ok';
        }
        if (in_array($status, ['degraded', 'warn', 'warning', 'slow'], true)) {
            return 'warn';
        }
        if (in_array($status, ['fail', 'failing', 'failed', 'error', 'down'], true)) {
            return 'fail';
        }

        return 'unknown';
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return string[]
     */
    private static function issues(array $raw)
    {
        $list = [];
        foreach (['issues', 'problems'] as $key) {
            if (isset($raw[$key]) && is_array($raw[$key])) {
                $list = $raw[$key];
                break;
            }
        }
        $issues = [];
        foreach ($list as $item) {
            $text = self::text($item, ['title', 'message', 'name']);
            if ($text !== '' && count($issues) < self::MAX_ITEMS) {
                $issues[] = $text;
            }
        }

        return $issues;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     *
     * @return array<int, array{title: string, kind: string}>
     */
    private static function proposals(array $items)
    {
        $proposals = [];
        foreach ($items as $item) {
            $title = self::text($item, ['title', 'name', 'label']);
            if ($title !== '' && count($proposals) < self::MAX_ITEMS) {
                $proposals[] = ['title' => $title, 'kind' => self::text($item, ['kind', 'type'])];
            }
        }

        return $proposals;
    }

    /**
     * First non-empty text among the keys (or the string itself), cut.
     *
     * @param mixed $item
     * @param string[] $keys
     *
     * @return string
     */
    private static function text($item, array $keys)
    {
        if (is_string($item)) {
            return mb_substr(trim($item), 0, self::MAX_TEXT, 'UTF-8');
        }
        if (is_array($item)) {
            foreach ($keys as $key) {
                if (isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') {
                    return mb_substr(trim($item[$key]), 0, self::MAX_TEXT, 'UTF-8');
                }
            }
        }

        return '';
    }
}
