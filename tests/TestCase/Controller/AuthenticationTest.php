<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\TwoFactor;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use LoginGuard\Service\IpBlocker;

/**
 * Guards the AuthComponent behaviour kept in the CakePHP 5 upgrade
 * (Authentication plugin, Session authenticator on `Auth.User`).
 */
class AuthenticationTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Agents',
        'app.AgentUsers',
        'app.AgentSessions',
        'app.Logins',
        'app.Logs',
        'app.UsersIpaddress',
        'plugin.LoginGuard.BlockedIps',
        'plugin.LoginGuard.LoginLogs',
    ];

    private const AGENT_ID = '00000000-0000-4000-8000-000000000002';
    private const USER_ID = '00000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        IpBlocker::clearCache();
    }

    protected function tearDown(): void
    {
        IpBlocker::clearCache();
        Configure::write('LoginGuard.block', ['enforce' => true, 'auto' => false]);
        parent::tearDown();
    }

    /**
     * Agent + agent user rows. Raw inserts: saving through the ORM runs LoggableBehavior,
     * which needs getallheaders() (web SAPI only).
     */
    private function insertAgentUser(): void
    {
        $connection = $this->getTableLocator()->get('Agents')->getConnection();
        $connection->insert('agents', [
            'id' => self::AGENT_ID, 'first_name' => 'Test', 'last_name' => 'Agent', 'email' => 'agent@example.com',
            'company_name' => 'Test Co', 'image' => '', 'country' => 'Singapore', 'gender' => 'male', 'enable_api' => 0,
        ], ['id' => 'binaryuuid']);
        $connection->insert('agent_users', [
            'id' => self::USER_ID, 'agent_id' => self::AGENT_ID, 'name' => 'Test User', 'email' => 'agent@example.com', 'password' => 'x',
        ], ['id' => 'binaryuuid', 'agent_id' => 'binaryuuid']);
    }

    /**
     * Same session layout AuthComponent wrote in 3.x.
     */
    private function signedInSession(): void
    {
        $this->session(['Auth' => ['User' => [
            'id' => self::USER_ID,
            'agent_id' => self::AGENT_ID,
            'email' => 'agent@example.com',
            'name' => 'Test User',
            'role' => 'master',
            'credits' => '0.00',
            'agent' => ['mobile_otp' => false, 'low_credit_limit' => '0.00', 'first_name' => 'Test', 'last_name' => 'Agent'],
        ]]]);
    }

    private function blockIp(string $ip, string $type = 'permanent'): void
    {
        $this->getTableLocator()->get('Agents')->getConnection()->insert('blocked_ips', [
            'ip' => $ip, 'type' => $type, 'source' => 'manual', 'created' => date('Y-m-d H:i:s'),
            'expires_at' => $type === 'temporary' ? date('Y-m-d H:i:s', time() + 3600) : null,
        ]);
        IpBlocker::clearCache();
    }

    /**
     * @return list<string> "action result reason username" of every login_logs row
     */
    private function loginLog(): array
    {
        $rows = $this->getTableLocator()->get('LoginGuard.LoginLogs')->find()->orderByAsc('id')->all()->toList();

        return array_map(fn($row) => trim(sprintf('%s %s %s %s', $row->action, $row->result, $row->reason, $row->username)), $rows);
    }

    /**
     * @return list<array<string, mixed>> values_after of the logs rows of one type
     */
    private function logsOfType(string $type): array
    {
        $rows = $this->getTableLocator()->get('Logs')->find()->where(['type' => $type])->enableHydration(false)->all()->toList();

        return array_map(fn($row) => (array)json_decode((string)$row['values_after'], true), $rows);
    }

    public function testProtectedPageRedirectsToLogin(): void
    {
        $this->get('/orders');
        $this->assertRedirectContains('/agent-users/login?redirect=%2Forders');
    }

    public function testLoginPageIsPublic(): void
    {
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '198.51.100.7'], 'headers' => ['User-Agent' => 'TestBrowser/1.0']]);
        $this->get('/agent-users/login');
        $this->assertResponseOk();

        $row = $this->getTableLocator()->get('LoginGuard.LoginLogs')->find()->firstOrFail();
        $this->assertSame(['page_view viewed'], $this->loginLog());
        $this->assertSame('tdpmobile2', $row->app);
        $this->assertSame('agent_users', $row->user_table);
        $this->assertSame('198.51.100.7', $row->ip);
        $this->assertSame('TestBrowser/1.0', $row->user_agent);
    }

    public function testSignupIsPublic(): void
    {
        $this->get('/signup');
        $this->assertResponseOk();
    }

    public function testLoggedInSessionLayoutIsAccepted(): void
    {
        $this->insertAgentUser();
        $this->signedInSession();
        $this->get('/agent-users/change-password');
        $this->assertResponseOk();
    }

    public function testLoginWithWrongPasswordShowsError(): void
    {
        $this->enableCsrfToken();
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '198.51.100.7']]);
        $this->post('/agent-users/login', ['email' => 'nobody@example.com', 'password' => 'x']);
        $this->assertResponseOk();
        $this->assertResponseContains('Wrong login information.');
        $this->assertSession(null, 'Auth.User');

        $logged = $this->logsOfType('login_failed');
        $this->assertCount(1, $logged);
        $this->assertSame('nobody@example.com', $logged[0]['email']);
        $this->assertSame('unknown_or_inactive_user', $logged[0]['reason']);
        $this->assertSame('198.51.100.7', $logged[0]['ip']);
        $this->assertSame(['password failed unknown_or_inactive_user nobody@example.com'], $this->loginLog());
    }

    public function testLoginFromBlockedIpIsRefused(): void
    {
        $this->insertAgentUser();
        $this->blockIp('203.0.113.0/24');
        $this->enableCsrfToken();
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '203.0.113.9']]);
        $this->post('/agent-users/login', ['email' => 'agent@example.com', 'password' => 'x']);

        $this->assertRedirectContains('/agent-users/login');
        $this->assertFlashMessage('Sign-in is not available from your network. Please contact your administrator.');
        $this->assertSession(null, 'Auth.User');
        $logged = $this->logsOfType('login_failed');
        $this->assertCount(1, $logged);
        $this->assertSame('blocked_ip', $logged[0]['reason']);
        $this->assertSame(['password blocked blocked_ip agent@example.com'], $this->loginLog());
    }

    public function testLoginFromOtherIpIsNotBlocked(): void
    {
        $this->blockIp('203.0.113.0/24');
        $this->enableCsrfToken();
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '198.51.100.7']]);
        $this->post('/agent-users/login', ['email' => 'nobody@example.com', 'password' => 'x']);

        $this->assertResponseContains('Wrong login information.');
        $this->assertSame('unknown_or_inactive_user', $this->logsOfType('login_failed')[0]['reason']);
    }

    public function testSignedInSessionFromBlockedIpIsLoggedOut(): void
    {
        $this->insertAgentUser();
        $this->blockIp('203.0.113.9');
        $this->signedInSession();
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '203.0.113.9']]);
        $this->get('/agent-users/change-password');

        $this->assertRedirectContains('/agent-users/login');
        $this->assertSession(null, 'Auth.User');
    }

    public function testForgotPasswordFromBlockedIpIsRefused(): void
    {
        $this->blockIp('203.0.113.9');
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '203.0.113.9']]);
        $this->get('/agent-users/forgot-password');

        $this->assertRedirectContains('/agent-users/login');
    }

    public function testTemporaryBlockRefusesLoginButKeepsSignedInSession(): void
    {
        $this->insertAgentUser();
        $this->blockIp('203.0.113.9', 'temporary');
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '203.0.113.9']]);
        $this->enableCsrfToken();
        $this->post('/agent-users/login', ['email' => 'agent@example.com', 'password' => 'x']);
        $this->assertFlashMessage('Too many failed sign-ins from your network. Please try again later.');

        $this->signedInSession();
        $this->get('/agent-users/change-password');
        $this->assertResponseOk();
    }

    public function testSignInCodeFromBlockedIpIsRefused(): void
    {
        $this->blockIp('203.0.113.9', 'temporary');
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '203.0.113.9']]);
        $this->session(['login' => 'agent@example.com', 'agent_id' => self::USER_ID]);
        $this->enableCsrfToken();
        $this->post('/agent-users/otp', ['otp' => '123456']);

        $this->assertRedirectContains('/agent-users/login');
        $this->assertSame(['code blocked blocked_ip agent@example.com'], $this->loginLog());
    }

    public function testLogTellsEmailedCodesFromAuthenticatorCodes(): void
    {
        $this->insertAgentUser();
        $users = $this->getTableLocator()->get('AgentUsers');
        $values = ['status' => 'active', 'two_factor_method' => 'email_otp', 'otp' => '123456', 'otp_created' => date('Y-m-d H:i:s')];
        $users->updateAll($values, ['id' => self::USER_ID]);
        $this->session(['agent_id' => self::USER_ID]);
        $this->enableCsrfToken();
        $this->post('/agent-users/otp', ['otp' => '000000']);

        $users->updateAll(['two_factor_method' => 'authenticator'], ['id' => self::USER_ID]);
        $this->session(['agent_id' => self::USER_ID, 'TwoFactor' => ['setup_pending' => time()]]);
        $this->post('/agent-users/two-factor/setup', ['code' => '000000']);

        TwoFactor::enable($users->get(self::USER_ID), TwoFactor::newSecret(), 1);
        $this->session(['agent_id' => self::USER_ID, 'TwoFactor' => []]);
        $this->post('/agent-users/otp', ['otp' => '000000']);
        // "Try another way": an authenticator user entering an emailed code.
        $this->session(['agent_id' => self::USER_ID, 'TwoFactor' => ['email_fallback' => time()]]);
        $this->post('/agent-users/otp', ['otp' => '000000']);

        $this->assertSame([
            'code_email failed wrong_code agent@example.com',
            'code_setup failed wrong_code agent@example.com',
            'code_app failed wrong_code agent@example.com',
            'code_email failed wrong_code agent@example.com',
        ], $this->loginLog());
    }

    public function testFailuresOnManyUsernamesBlockTheIp(): void
    {
        Configure::write('LoginGuard.block.auto', true);
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '8.8.4.4']]);
        for ($i = 1; $i <= 6; $i++) {
            $this->enableCsrfToken();
            $this->post('/agent-users/login', ['email' => "user$i@example.com", 'password' => 'x']);
        }

        $this->assertRedirectContains('/agent-users/login');
        $log = $this->loginLog();
        $this->assertSame('password failed unknown_or_inactive_user user5@example.com', $log[4]);
        $this->assertSame('password blocked blocked_ip user6@example.com', $log[5]);
        $block = $this->getTableLocator()->get('LoginGuard.BlockedIps')->find()->firstOrFail();
        $this->assertSame(['8.8.4.4', 'temporary', 'auto', 'tdpmobile2'], [$block->ip, $block->type, $block->source, $block->app]);
    }

    public function testRateLimitedAttemptIsLogged(): void
    {
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '198.51.100.7']]);
        for ($i = 1; $i <= 6; $i++) {
            $this->enableCsrfToken();
            $this->post('/agent-users/login', ['email' => 'nobody@example.com', 'password' => 'x']);
        }
        $this->assertSame('password blocked rate_limited nobody@example.com', $this->loginLog()[5]);
    }

    /**
     * A broken log or block table must never stop people from using the login page.
     */
    public function testLoginWorksWithoutTheGuardTables(): void
    {
        $logs = $this->getTableLocator()->get('LoginGuard.LoginLogs')->setTable('missing_login_logs');
        $blocks = $this->getTableLocator()->get('LoginGuard.BlockedIps')->setTable('missing_blocked_ips');
        $errorLog = (string)ini_set('error_log', TMP . 'login_guard_test.log');
        try {
            $this->configRequest(['environment' => ['REMOTE_ADDR' => '198.51.100.7']]);
            $this->enableCsrfToken();
            $this->post('/agent-users/login', ['email' => 'nobody@example.com', 'password' => 'x']);
            $this->assertResponseOk();
            $this->assertResponseContains('Wrong login information.');
            $reported = (string)file_get_contents(TMP . 'login_guard_test.log');
            $this->assertStringContainsString('could not write login_logs', $reported);
            $this->assertStringContainsString('could not read blocked_ips', $reported);
        } finally {
            ini_set('error_log', $errorLog);
            @unlink(TMP . 'login_guard_test.log');
            $logs->setTable('login_logs');
            $blocks->setTable('blocked_ips');
        }
    }
}
