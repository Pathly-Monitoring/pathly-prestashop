<?php

namespace PrestaShop\Module\Pathly\Tests;

use PrestaShop\Module\Pathly\Config\Settings;
use PrestaShop\Module\Pathly\Service\Proof;
use PrestaShop\Module\Pathly\Tests\Support\TestCase;

class ProofTest extends TestCase
{
    public const TOKEN = 'abcDEF0123456789_-xyz';
    public const NOW = 1793600000;
    public const SHOP = 'https://shop.example/';
    public const ROUTE = '/v1/sites/shop.example/ownership-proof';

    /** @var Proof */
    private $proof;

    protected function setUp(): void
    {
        parent::setUp();
        $this->proof = new Proof($this->client, $this->settings);
    }

    public function testSyncKeepsTheTagUnderTheDefaultName()
    {
        $this->connect();
        $this->api->on('GET', self::ROUTE, 200, ['content' => self::TOKEN]);
        $this->assertTrue($this->proof->sync(self::SHOP, self::NOW));
        $this->assertSame(['name' => 'pathly-verification', 'content' => self::TOKEN], $this->proof->tag());
        $this->assertSame((string) self::NOW, $this->settings->get(Settings::PROOF_ATTEMPT_AT));
        $this->assertSame(['GET ' . self::ROUTE], $this->api->paths());
    }

    public function testARouteNotDeployedYetLeavesNoTag()
    {
        $this->connect();
        $this->api->on('GET', self::ROUTE, 404, ['error' => 'not found']);
        $this->assertFalse($this->proof->sync(self::SHOP, self::NOW));
        $this->assertNull($this->proof->tag());
    }

    public function testAnErrorKeepsTheTagAlreadyKept()
    {
        $this->connect();
        $this->settings->setJson(Settings::PROOF, ['name' => 'pathly-verification', 'content' => self::TOKEN]);
        $this->api->on('GET', self::ROUTE, 500, ['error' => 'boom']);
        $this->assertTrue($this->proof->sync(self::SHOP, self::NOW));
        $this->assertSame(self::TOKEN, $this->proof->tag()['content']);
    }

    public function testHarmfulAnswerRemovesTheTag()
    {
        $this->connect();
        $this->settings->setJson(Settings::PROOF, ['name' => 'pathly-verification', 'content' => self::TOKEN]);
        $this->api->on('GET', self::ROUTE, 200, ['content' => 'abcdefghijklmnop"><script>']);
        $this->assertFalse($this->proof->sync(self::SHOP, self::NOW));
        $this->assertNull($this->settings->get(Settings::PROOF));
        $this->assertNull($this->proof->tag());
    }

    public function testNothingWithoutADomain()
    {
        $this->connect();
        $this->assertFalse($this->proof->sync('not a url', self::NOW));
        $this->assertSame([], $this->api->calls);
    }

    /**
     * @dataProvider harmful
     */
    public function testHarmfulAnswersAreDropped($answer)
    {
        $this->assertNull(Proof::sanitize($answer));
    }

    public function harmful()
    {
        return [
            'not an array' => ['x'],
            'no content' => [['name' => 'pathly-verification']],
            'content is not a string' => [['content' => 12]],
            'quote in the token' => [['content' => 'abcdefghijklmnop"><script>']],
            'token too short' => [['content' => 'short']],
            'token too long' => [['content' => str_repeat('a', 129)]],
            'new line after the token' => [['content' => self::TOKEN . "\n"]],
            'bad name' => [['name' => 'Bad Name"', 'content' => self::TOKEN]],
        ];
    }

    public function testTheNameGivenByPathlyIsUsedWhenItIsValid()
    {
        $this->assertSame(
            ['name' => 'pathly-verif', 'content' => self::TOKEN],
            Proof::sanitize(['name' => 'pathly-verif', 'content' => self::TOKEN])
        );
        $this->assertSame(
            ['name' => 'pathly-verification', 'content' => str_repeat('a', 128)],
            Proof::sanitize(['content' => str_repeat('a', 128)])
        );
        $this->assertSame('pathly-verification', Proof::sanitize(['name' => 42, 'content' => self::TOKEN])['name']);
    }

    public function testNoTagBeforeTheConnection()
    {
        $this->settings->setJson(Settings::PROOF, ['name' => 'pathly-verification', 'content' => self::TOKEN]);
        $this->assertNull($this->proof->tag());
        $this->assertFalse($this->proof->retry(self::SHOP, self::NOW));
        $this->assertSame([], $this->api->calls);
    }

    public function testRetryOnceAnHourWhileThereIsNoTag()
    {
        $this->connect();
        $this->settings->set(Settings::PROOF_ATTEMPT_AT, self::NOW - 10);
        $this->assertFalse($this->proof->retry(self::SHOP, self::NOW));
        $this->assertSame([], $this->api->calls);

        $this->api->on('GET', self::ROUTE, 200, ['content' => self::TOKEN]);
        $this->assertTrue($this->proof->retry(self::SHOP, self::NOW + Proof::RETRY_SEC));
        $this->assertCount(1, $this->api->calls);
        $this->assertFalse($this->proof->retry(self::SHOP, self::NOW + 2 * Proof::RETRY_SEC));
        $this->assertCount(1, $this->api->calls);
    }

    public function testTheRealAnswerOfTheApiGivesTheTag()
    {
        $answer = [
            'site' => 'shop.example',
            'verified' => false,
            'metaTag' => '<meta name="pathly-verification" content="mockTokenAbcDef0123456789">',
            'metaValue' => 'mockTokenAbcDef0123456789',
            'instructions' => [],
        ];
        $this->assertSame(['name' => 'pathly-verification', 'content' => 'mockTokenAbcDef0123456789'], Proof::sanitize($answer));
        $answer['metaTag'] = '<meta name="pathly-check" content="mockTokenAbcDef0123456789">';
        $this->assertSame('pathly-check', Proof::sanitize($answer)['name']);
    }
}
