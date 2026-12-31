<?php
declare(strict_types=1);

namespace LoginGuard\Test\TestCase\Service;

use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use LoginGuard\Model\Entity\BlockedIp;
use LoginGuard\Model\Table\BlockedIpsTable;
use LoginGuard\Service\IpBlocker;

class IpBlockerTest extends TestCase
{
    protected array $fixtures = ['plugin.LoginGuard.BlockedIps', 'plugin.LoginGuard.LoginLogs'];

    private const IP = '8.8.4.4';
    private const ADMIN = '00000000-0000-4000-8000-0000000000ad';

    private mixed $config;

    private DateTime $start;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = Configure::read('LoginGuard');
        Configure::write('LoginGuard', ['app' => 'test', 'block' => ['enforce' => true, 'auto' => true]]);
        IpBlocker::clearCache();
        $this->start = new DateTime('2030-01-10 12:00:00');
        DateTime::setTestNow($this->start);
    }

    protected function tearDown(): void
    {
        DateTime::setTestNow(null);
        DateTime::setTestNow(DateTime::now());
        Configure::write('LoginGuard', $this->config);
        IpBlocker::clearCache();
        parent::tearDown();
    }

    private function blocks(): BlockedIpsTable
    {
        /** @var \LoginGuard\Model\Table\BlockedIpsTable */
        return $this->fetchTable('LoginGuard.BlockedIps');
    }

    private function logFailures(int $times, bool $sameUser = false, array $values = [], string $ip = self::IP): void
    {
        $table = $this->fetchTable('LoginGuard.LoginLogs');
        for ($i = 1; $i <= $times; $i++) {
            $table->saveOrFail($table->newEntity($values + [
                'app' => 'test', 'action' => 'password', 'result' => 'failed', 'reason' => 'wrong_password',
                'user_table' => 'users', 'username' => $sameUser ? 'one@example.com' : "user$i@example.com", 'ip' => $ip,
            ]));
        }
    }

    private function at(string $modify): void
    {
        DateTime::setTestNow($this->start->modify($modify));
    }

    private function evaluate(string $ip = self::IP): ?BlockedIp
    {
        return (new IpBlocker())->evaluate($ip);
    }

    private function blockType(): ?string
    {
        return (new IpBlocker())->blockType(self::IP);
    }

    public function testUsernamesLimit(): void
    {
        $this->logFailures(4);
        $this->assertNull($this->evaluate());
        $this->logFailures(1, false, ['username' => 'fifth@example.com']);
        $block = $this->evaluate();
        $this->assertSame('temporary', $block?->type);
        $this->assertSame('2030-01-10 13:00:00', $block->expires_at->format('Y-m-d H:i:s'));
        $this->assertSame('temporary', $this->blockType());
    }

    public function testFailuresLimit(): void
    {
        $this->logFailures(19, true);
        $this->assertNull($this->evaluate());
        $this->logFailures(1, true, ['result' => 'blocked', 'reason' => 'rate_limited']);
        $this->assertSame('temporary', $this->evaluate()?->type);
    }

    public function testEveryKindOfCodeCounts(): void
    {
        foreach (['code_email', 'code_app', 'code_setup', 'code'] as $action) {
            $this->logFailures(5, true, ['action' => $action, 'reason' => 'wrong_code']);
        }
        $this->assertSame('20 failed sign-ins within 15 minutes', $this->evaluate()?->reason);
    }

    public function testRowsThatDoNotCount(): void
    {
        $this->logFailures(25, false, ['result' => 'blocked', 'reason' => 'blocked_ip']);
        $this->logFailures(25, false, ['action' => 'page_view', 'result' => 'viewed', 'reason' => null]);
        $this->logFailures(25, false, ['result' => 'success', 'reason' => null]);
        $this->logFailures(25, false, ['action' => 'code_email', 'reason' => 'code_expired']);
        $this->logFailures(25, false, ['app' => 'other']);
        $this->logFailures(25, false, [], '8.8.8.8');
        $this->assertNull($this->evaluate());
    }

    public function testFailuresOutsideTheWindowDoNotCount(): void
    {
        $this->logFailures(4);
        $this->at('+16 minutes');
        $this->logFailures(1, true);
        $this->assertNull($this->evaluate());
    }

    public function testTemporaryBlockExpiresByItself(): void
    {
        $this->logFailures(5);
        $this->evaluate();
        $this->assertSame('temporary', $this->blockType());
        $this->at('+59 minutes');
        $this->assertSame('temporary', $this->blockType());
        // Also when the list was cached while the block was still in force.
        $this->at('+60 minutes');
        $this->assertNull($this->blockType());
    }

    public function testFailuresBeforeTheBlockEndedDoNotCountAgain(): void
    {
        Configure::write('LoginGuard.block.temporary_minutes', 1);
        $this->logFailures(5);
        $this->assertNotNull($this->evaluate());
        $this->at('+2 minutes');
        $this->logFailures(1, true);
        $this->assertNull($this->evaluate());
    }

    public function testNoSecondBlockWhileOneIsActive(): void
    {
        $this->logFailures(5);
        $this->assertNotNull($this->evaluate());
        $this->assertNull($this->evaluate());
        $this->assertSame(1, $this->blocks()->find()->count());
    }

    public function testFourthBlockWithinADayIsPermanent(): void
    {
        foreach (['+0 hours', '+3 hours', '+6 hours'] as $time) {
            $this->at($time);
            $this->logFailures(5);
            $this->assertSame('temporary', $this->evaluate()?->type);
        }
        $this->at('+9 hours');
        $this->logFailures(5);
        $block = $this->evaluate();
        $this->assertSame('permanent', $block?->type);
        $this->assertNull($block->expires_at);
        $this->at('+90 days');
        $this->assertSame('permanent', $this->blockType());
    }

    public function testBlocksOlderThanADayDoNotEscalate(): void
    {
        foreach (['+0 hours', '+12 hours', '+20 hours', '+25 hours'] as $time) {
            $this->at($time);
            $this->logFailures(5);
            $this->assertSame('temporary', $this->evaluate()?->type, $time);
        }
    }

    public function testReleaseEndsTheBlockAndClearsTheCount(): void
    {
        foreach (['+0 hours', '+2 hours', '+4 hours', '+6 hours'] as $time) {
            $this->at($time);
            $this->logFailures(5);
            $block = $this->evaluate();
        }
        $this->assertSame('permanent', $block->type);
        $this->assertSame(1, $this->blocks()->release($block, self::ADMIN, 'Office IP'));
        IpBlocker::clearCache();
        $this->assertNull($this->blockType());

        $saved = $this->blocks()->get($block->id);
        $this->assertSame(['released', self::ADMIN, 'Office IP'], [$saved->state(), $saved->released_by, $saved->release_note]);

        $this->at('+7 hours');
        $this->logFailures(5);
        $this->assertSame('temporary', $this->evaluate()?->type);
    }

    public function testAllowlistedAndPrivateAddressesAreNeverBlocked(): void
    {
        Configure::write('LoginGuard.block.allowlist', ['8.8.4.0/24']);
        $this->logFailures(25);
        $this->assertNull($this->evaluate());
        $this->logFailures(25, false, [], '192.168.1.5');
        $this->assertNull($this->evaluate('192.168.1.5'));
        $this->assertNull($this->evaluate('not an ip'));
    }

    public function testSwitches(): void
    {
        Configure::write('LoginGuard.block.auto', false);
        $this->logFailures(25);
        $this->assertNull($this->evaluate());
        Configure::write('LoginGuard.block', ['auto' => true, 'enforce' => false]);
        $this->assertNotNull($this->evaluate());
        $this->assertNull($this->blockType());
    }

    public function testNothingIsWrittenWhileAnotherRequestHoldsTheLock(): void
    {
        $this->logFailures(5);
        $config = ['name' => 'lock_holder'] + $this->blocks()->getConnection()->config();
        $other = new Connection($config);
        $other->execute('SELECT GET_LOCK(?, 0)', ['login_guard:' . md5(self::IP)]);
        $this->assertNull($this->evaluate());
        $other->execute('SELECT RELEASE_LOCK(?)', ['login_guard:' . md5(self::IP)]);
        $this->assertNotNull($this->evaluate());
    }

    public function testAddFormValidation(): void
    {
        $table = $this->blocks();
        $this->assertEmpty($table->newEntity(['ip' => '203.0.113.0/24'])->getErrors());
        foreach (['', 'abc', '10.0.0.0/8', '0.0.0.0/0', ['x']] as $ip) {
            $this->assertNotEmpty($table->newEntity(['ip' => $ip])->getErrors());
        }
        $entity = $table->newEntity(['ip' => '203.0.113.7', 'type' => 'temporary', 'released_by' => self::ADMIN]);
        $this->assertNull($entity->type);
        $this->assertNull($entity->released_by);
    }
}
