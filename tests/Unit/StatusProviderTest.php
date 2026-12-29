<?php

namespace PrestaShop\Module\Pathly\Tests;

use PrestaShop\Module\Pathly\Config\Settings;
use PrestaShop\Module\Pathly\Service\StatusProvider;
use PrestaShop\Module\Pathly\Tests\Support\TestCase;

class StatusProviderTest extends TestCase
{
    public const NOW = 1793600000;
    public const SHOP = 'https://shop.example/';
    public const STATUS = '/v1/sites/shop.example/status';
    public const PROPOSALS = '/v1/sites/shop.example/proposals';

    /** @var StatusProvider */
    private $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = new StatusProvider($this->client, $this->settings);
        $this->connect();
    }

    public function testReadsTheStateAndTheProposals()
    {
        $this->api
            ->on('GET', self::STATUS, 200, ['status' => 'ok'])
            ->on('GET', self::PROPOSALS, 200, ['items' => [
                ['title' => 'Checkout', 'kind' => 'cart'],
                ['name' => 'Login'],
                ['id' => 'no title'],
                'junk',
            ]]);
        $data = $this->provider->get(self::SHOP, self::NOW);
        $this->assertTrue($data['available']);
        $this->assertSame('ok', $data['state']);
        $this->assertSame([], $data['issues']);
        $this->assertSame([['title' => 'Checkout', 'kind' => 'cart'], ['title' => 'Login', 'kind' => '']], $data['proposals']);
    }

    public function testReadsWhatFails()
    {
        $this->api
            ->on('GET', self::STATUS, 200, ['status' => 'failing', 'issues' => [
                'Cart is empty', ['title' => 'Payment page is blank'], ['message' => 'Slow'], ['name' => 'Login'], 42, 'Six', 'Seven',
            ]])
            ->on('GET', self::PROPOSALS, 200, ['items' => []]);
        $data = $this->provider->get(self::SHOP, self::NOW);
        $this->assertSame('fail', $data['state']);
        $this->assertSame(['Cart is empty', 'Payment page is blank', 'Slow', 'Login', 'Six'], $data['issues']);
    }

    public function testAcceptsProblemsAndCutsLongTexts()
    {
        $this->api
            ->on('GET', self::STATUS, 200, ['status' => 'degraded', 'problems' => [str_repeat('é', 300)]])
            ->on('GET', self::PROPOSALS, 200, ['items' => [['title' => str_repeat('a', 300)]]]);
        $data = $this->provider->get(self::SHOP, self::NOW);
        $this->assertSame('warn', $data['state']);
        $this->assertSame(StatusProvider::MAX_TEXT, mb_strlen($data['issues'][0], 'UTF-8'));
        $this->assertSame(StatusProvider::MAX_TEXT, strlen($data['proposals'][0]['title']));
    }

    public function testIssuesThatAreNotAListAreIgnored()
    {
        $this->api
            ->on('GET', self::STATUS, 200, ['status' => 'ok', 'issues' => 'oops'])
            ->on('GET', self::PROPOSALS, 200, []);
        $this->assertSame([], $this->provider->get(self::SHOP, self::NOW)['issues']);
    }

    public function testKeptFiveMinutes()
    {
        $this->api
            ->on('GET', self::STATUS, 200, ['status' => 'ok'])
            ->on('GET', self::PROPOSALS, 200, ['items' => [['title' => 'Checkout']]]);
        $first = $this->provider->get(self::SHOP, self::NOW);
        $this->assertCount(2, $this->api->calls);
        $this->assertSame($first, $this->provider->get(self::SHOP, self::NOW + StatusProvider::CACHE_SEC - 1));
        $this->assertCount(2, $this->api->calls);
        $this->provider->get(self::SHOP, self::NOW + StatusProvider::CACHE_SEC);
        $this->assertCount(4, $this->api->calls);
    }

    public function testRoutesNotDeployedYetAreNotAvailableAndKept()
    {
        $data = $this->provider->get(self::SHOP, self::NOW);
        $this->assertFalse($data['available']);
        $this->assertSame('unknown', $data['state']);
        $this->assertSame([], $data['proposals']);
        $this->provider->get(self::SHOP, self::NOW + 1);
        $this->assertCount(2, $this->api->calls);
    }

    public function testAnErrorIsNotKept()
    {
        $this->api
            ->on('GET', self::STATUS, 500, ['error' => 'boom'])
            ->on('GET', self::PROPOSALS, 500, ['error' => 'boom']);
        $this->assertFalse($this->provider->get(self::SHOP, self::NOW)['available']);
        $this->assertNull($this->settings->get(Settings::STATUS_CACHE));
        $this->provider->get(self::SHOP, self::NOW + 1);
        $this->assertCount(4, $this->api->calls);
    }

    public function testAProposalsErrorAloneIsNotKeptEither()
    {
        $this->api
            ->on('GET', self::STATUS, 200, ['status' => 'ok'])
            ->on('GET', self::PROPOSALS, 500, ['error' => 'boom']);
        $data = $this->provider->get(self::SHOP, self::NOW);
        $this->assertTrue($data['available']);
        $this->assertNull($this->settings->get(Settings::STATUS_CACHE));
    }

    public function testAnAnswerWithoutStatusAndAKeptAnswerThatIsBrokenAreTolerated()
    {
        $this->settings->setJson(Settings::STATUS_CACHE, ['state' => 'ok']);
        $this->api
            ->on('GET', self::STATUS, 200, ['issues' => []])
            ->on('GET', self::PROPOSALS, 200, ['items' => [
                ['title' => '   ', 'name' => 'Login'],
                ['title' => 5, 'label' => 'Payment'],
            ]]);
        $data = $this->provider->get(self::SHOP, self::NOW);
        $this->assertCount(2, $this->api->calls);
        $this->assertTrue($data['available']);
        $this->assertSame('unknown', $data['state']);
        $this->assertSame(['Login', 'Payment'], array_column($data['proposals'], 'title'));
    }

    public function testNothingWithoutAKeyOrADomain()
    {
        $this->settings->forgetAccount();
        $this->assertFalse($this->provider->get(self::SHOP, self::NOW)['available']);
        $this->connect();
        $this->assertFalse($this->provider->get('not a url', self::NOW)['available']);
        $this->assertSame([], $this->api->calls);
    }

    /**
     * @dataProvider states
     */
    public function testStates($status, $expected)
    {
        $this->assertSame($expected, StatusProvider::stateOf($status));
    }

    public function states()
    {
        return [
            ['ok', 'ok'], ['HEALTHY', 'ok'], ['degraded', 'warn'], ['warning', 'warn'],
            ['fail', 'fail'], ['down', 'fail'], ['weird', 'unknown'], [null, 'unknown'], [3, 'unknown'],
        ];
    }
}
