<?php

namespace PrestaShop\Module\Pathly\Tests;

use PrestaShop\Module\Pathly\Api\ApiException;
use PrestaShop\Module\Pathly\Config\Settings;
use PrestaShop\Module\Pathly\Service\DeploySignal;
use PrestaShop\Module\Pathly\Tests\Support\TestCase;

class DeploySignalTest extends TestCase
{
    public const NOW = 1793600000;
    public const SHOP = 'https://shop.example/';
    public const ROUTE = '/v1/sites/shop.example/deployed';

    /** @var DeploySignal */
    private $signal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signal = new DeploySignal($this->client, $this->settings);
    }

    public function testSendsTheAddressTheSourceAndTheReasonOnly()
    {
        $this->connect();
        $this->settings->setJson(Settings::STATUS_CACHE, ['fetchedAt' => self::NOW]);
        $this->api->on('POST', self::ROUTE, 202, ['ok' => true]);
        $this->assertSame(DeploySignal::SENT, $this->signal->send(self::SHOP, 'update_module', self::NOW));
        $this->assertSame(
            ['url' => self::SHOP, 'source' => 'prestashop', 'reason' => 'update_module'],
            $this->api->calls[0]['body']
        );
        $this->assertSame('update_module', $this->settings->get(Settings::DEPLOY_REASON));
        $this->assertSame((string) self::NOW, $this->settings->get(Settings::DEPLOY_AT));
        $this->assertNull($this->settings->get(Settings::STATUS_CACHE));
    }

    public function testTwoSignalsAreTenMinutesApart()
    {
        $this->connect();
        $this->api->on('POST', self::ROUTE, 202, []);
        $this->assertSame(DeploySignal::SENT, $this->signal->send(self::SHOP, 'manual', self::NOW));
        $this->assertSame(DeploySignal::THROTTLED, $this->signal->send(self::SHOP, 'manual', self::NOW + DeploySignal::MIN_INTERVAL - 1));
        $this->assertCount(1, $this->api->calls);
        $this->assertSame(DeploySignal::SENT, $this->signal->send(self::SHOP, 'manual', self::NOW + DeploySignal::MIN_INTERVAL));
        $this->assertCount(2, $this->api->calls);
    }

    public function testAnUnknownReasonBecomesManual()
    {
        $this->connect();
        $this->api->on('POST', self::ROUTE, 202, []);
        $this->signal->send(self::SHOP, 'something else', self::NOW);
        $this->assertSame('manual', $this->api->calls[0]['body']['reason']);
    }

    public function testARouteNotDeployedYetIsNotAnError()
    {
        $this->connect();
        $this->api->on('POST', self::ROUTE, 404, ['error' => 'not found']);
        $this->assertSame(DeploySignal::UNAVAILABLE, $this->signal->send(self::SHOP, 'manual', self::NOW));
        $this->assertNull($this->settings->get(Settings::DEPLOY_AT));
        $this->assertSame((string) self::NOW, $this->settings->get(Settings::DEPLOY_TRY_AT));
        $this->assertSame(DeploySignal::THROTTLED, $this->signal->send(self::SHOP, 'manual', self::NOW + 1));
    }

    public function testOtherErrorsAreThrown()
    {
        $this->connect();
        $this->api->on('POST', self::ROUTE, 500, ['error' => 'boom']);
        $this->expectException(ApiException::class);
        $this->signal->send(self::SHOP, 'manual', self::NOW);
    }

    public function testNothingBeforeTheConnectionOrWithoutADomain()
    {
        $this->assertSame(DeploySignal::UNAVAILABLE, $this->signal->send(self::SHOP, 'manual', self::NOW));
        $this->connect();
        $this->assertSame(DeploySignal::UNAVAILABLE, $this->signal->send('not a url', 'manual', self::NOW));
        $this->assertSame([], $this->api->calls);
    }

    public function testTheReasonOfAnUpdate()
    {
        $this->assertSame('update_prestashop', DeploySignal::reasonOf('PrestaShop 8.1.0 → 8.2.0'));
        $this->assertSame('update_module', DeploySignal::reasonOf('ps_checkout 1.0.0 → 1.1.0'));
        $this->assertSame('update_module', DeploySignal::reasonOf(null));
    }
}
