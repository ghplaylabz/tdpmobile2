<?php
declare(strict_types=1);

namespace LoginGuard\Test\TestCase\Controller\Component;

use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use LoginGuard\Controller\Component\LoginGuardComponent;

class LoginGuardComponentTest extends TestCase
{
    protected array $fixtures = ['plugin.LoginGuard.LoginLogs'];

    private mixed $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = Configure::read('LoginGuard');
        Configure::write('LoginGuard', ['app' => 'test', 'user_table' => 'users']);
    }

    protected function tearDown(): void
    {
        Configure::write('LoginGuard', $this->config);
        parent::tearDown();
    }

    private function component(string $userAgent = 'Browser'): LoginGuardComponent
    {
        $request = new ServerRequest(['environment' => ['REMOTE_ADDR' => '2001:0DB8::0001', 'HTTP_USER_AGENT' => $userAgent]]);

        return new LoginGuardComponent(new ComponentRegistry(new Controller($request)));
    }

    private function rows(): array
    {
        return $this->fetchTable('LoginGuard.LoginLogs')->find()->orderByAsc('id')->all()->toList();
    }

    public function testVisitorInputIsMadeSafeToStore(): void
    {
        $guard = $this->component(str_repeat('é', 300));
        $guard->password(LoginGuardComponent::FAILED, str_repeat('a', 500), 'wrong_password');
        $guard->password(LoginGuardComponent::FAILED, "bad\xff\xfebytes");
        $guard->password(LoginGuardComponent::FAILED, ['array' => 'x']);
        $guard->password(LoginGuardComponent::FAILED, '');
        $guard->login('😀@example.com');

        $rows = $this->rows();
        $this->assertCount(5, $rows);
        $this->assertSame(190, mb_strlen($rows[0]->username));
        $this->assertSame(255, mb_strlen($rows[0]->user_agent));
        $this->assertSame('2001:db8::1', $rows[0]->ip);
        $this->assertSame('bad??bytes', $rows[1]->username);
        $this->assertNull($rows[2]->username);
        $this->assertNull($rows[3]->username);
        $this->assertSame('😀@example.com', $rows[4]->username);
    }

    public function testSwitches(): void
    {
        Configure::write('LoginGuard.log', ['page_views' => false]);
        $this->component()->pageView();
        Configure::write('LoginGuard.log', ['enabled' => false]);
        $this->component()->login('a@example.com');
        $this->assertCount(0, $this->rows());
    }

    public function testIpResolver(): void
    {
        Configure::write('LoginGuard.ip_resolver', fn(ServerRequest $request): string => '203.0.113.5');
        $this->component()->pageView();
        $this->assertSame('203.0.113.5', $this->rows()[0]->ip);
    }
}
