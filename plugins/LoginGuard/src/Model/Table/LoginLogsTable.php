<?php
declare(strict_types=1);

namespace LoginGuard\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\Table;
use LoginGuard\LoginGuardPlugin;
use LoginGuard\Model\Entity\LoginLog;

/**
 * One row per login page visit and sign-in step, on the logging database.
 */
class LoginLogsTable extends Table
{
    public const ACTIONS = [
        'page_view' => 'Login page',
        'password' => 'Password',
        'code_email' => 'Email OTP',
        'code_app' => 'Authenticator code',
        'code_setup' => 'Authenticator set-up code',
        'code' => 'Sign-in code (type unknown)',
        'login' => 'Signed in',
    ];

    /**
     * Actions whose failures count towards a block.
     */
    public const GUESSABLE_ACTIONS = ['password', 'code_email', 'code_app', 'code_setup', 'code'];

    /**
     * `blocked`: refused before the password or code was checked.
     */
    public const RESULTS = [
        'viewed' => 'Viewed',
        'success' => 'Success',
        'failed' => 'Failed',
        'blocked' => 'Blocked',
    ];

    /**
     * Failed steps that say nothing about guessing, so they don't count towards a block.
     */
    public const HARMLESS_REASONS = ['code_expired', 'session_expired'];

    /**
     * @param array<string, mixed> $config Table config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('login_logs');
        $this->setPrimaryKey('id');
        $this->setDisplayField('username');
        $this->setEntityClass(LoginLog::class);
        $this->addBehavior('Timestamp');
    }

    /**
     * @return string
     */
    public static function defaultConnectionName(): string
    {
        return (string)LoginGuardPlugin::config('log.datasource');
    }

    /**
     * Failed and rate-limited sign-in steps of an IP in one app. Page visits and attempts made while
     * the IP was already blocked are left out.
     *
     * @param string $app App name
     * @param string $ip Client IP
     * @param \Cake\I18n\DateTime $after Only rows created after this moment
     * @return array{failures: int, usernames: int}
     */
    public function countFailures(string $app, string $ip, DateTime $after): array
    {
        $query = $this->find();
        $row = $query
            ->select([
                'failures' => $query->func()->count('*'),
                'usernames' => $query->func()->count($query->expr('DISTINCT username')),
            ])
            ->where([
                'ip' => $ip,
                'created >' => $after,
                'app' => $app,
                'action IN' => self::GUESSABLE_ACTIONS,
                'OR' => [
                    ['result' => 'failed', 'reason IS' => null],
                    ['result' => 'failed', 'reason NOT IN' => self::HARMLESS_REASONS],
                    ['reason' => 'rate_limited'],
                ],
            ])
            ->disableHydration()
            ->firstOrFail();

        return ['failures' => (int)$row['failures'], 'usernames' => (int)$row['usernames']];
    }
}
