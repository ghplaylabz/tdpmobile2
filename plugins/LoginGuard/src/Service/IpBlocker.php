<?php
declare(strict_types=1);

namespace LoginGuard\Service;

use Cake\Cache\Cache;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use LoginGuard\LoginGuardPlugin;
use LoginGuard\Model\Entity\BlockedIp;
use LoginGuard\Model\Table\BlockedIpsTable;
use LoginGuard\Model\Table\LoginLogsTable;
use LoginGuard\Util\IpRange;
use Throwable;

/**
 * Decides which IPs are blocked. An IP that fails to sign in too often is blocked for a while; when that
 * keeps happening within a day the block becomes permanent, until an admin releases it.
 *
 * Nothing here throws: if a table can't be read, nobody is blocked.
 */
class IpBlocker
{
    use LocatorAwareTrait;

    public const CACHE_KEY = 'login_guard_blocked_ips';
    public const CACHE_SECONDS = 60;

    /**
     * The type of the block in force for an IP. The list is cached for CACHE_SECONDS, so a block or
     * release made by another app or server takes effect within that time.
     *
     * @param string $ip Client IP
     * @return string|null BlockedIpsTable::TYPE_*, null when not blocked or not enforced in this app
     */
    public function blockType(string $ip): ?string
    {
        if ($ip === '' || !LoginGuardPlugin::config('block.enforce')) {
            return null;
        }
        $type = null;
        $now = DateTime::now()->getTimestamp();
        foreach ($this->activeBlocks() as $block) {
            if (($block['until'] !== null && $block['until'] <= $now) || !IpRange::contains($ip, [$block['ip']])) {
                continue;
            }
            if ($block['type'] === BlockedIpsTable::TYPE_PERMANENT) {
                return $block['type'];
            }
            $type = $block['type'];
        }

        return $type;
    }

    /**
     * Blocks an IP when its recent failures reach a limit. Call after logging a failure.
     *
     * @param string $ip Client IP
     * @return \LoginGuard\Model\Entity\BlockedIp|null The new block
     */
    public function evaluate(string $ip): ?BlockedIp
    {
        if (!LoginGuardPlugin::config('block.auto') || !$this->mayBlock($ip)) {
            return null;
        }
        try {
            $reason = $this->reasonToBlock($ip);

            return $reason === null ? null : $this->block($ip, $reason);
        } catch (Throwable $e) {
            error_log('LoginGuard: could not evaluate an IP: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * @return void
     */
    public static function clearCache(): void
    {
        Cache::delete(self::CACHE_KEY);
    }

    /**
     * @param string $ip Client IP
     * @return bool False for invalid, private / reserved and allowlisted addresses
     */
    private function mayBlock(string $ip): bool
    {
        $flags = LoginGuardPlugin::config('block.skip_private_ips')
            ? FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            : 0;

        return filter_var($ip, FILTER_VALIDATE_IP, $flags) !== false
            && !IpRange::contains($ip, (array)LoginGuardPlugin::config('block.allowlist'));
    }

    /**
     * @param string $ip Client IP
     * @return string|null Null while under both limits
     */
    private function reasonToBlock(string $ip): ?string
    {
        $minutes = (int)LoginGuardPlugin::config('block.window_minutes');
        $after = DateTime::now()->subMinutes($minutes);

        // Failures from before the last block ended were already dealt with.
        $last = $this->blockedIps()->find()->where(['ip' => $ip])->orderByDesc('id')->first();
        if ($last instanceof BlockedIp) {
            $ended = $last->released_at ?? $last->expires_at;
            if ($ended !== null && $ended->greaterThan($after)) {
                $after = $ended;
            }
        }

        $count = $this->loginLogs()->countFailures((string)LoginGuardPlugin::config('app'), $ip, $after);
        if ($count['usernames'] >= (int)LoginGuardPlugin::config('block.max_usernames')) {
            return sprintf('Failed sign-ins on %d usernames within %d minutes', $count['usernames'], $minutes);
        }
        if ($count['failures'] >= (int)LoginGuardPlugin::config('block.max_failures')) {
            return sprintf('%d failed sign-ins within %d minutes', $count['failures'], $minutes);
        }

        return null;
    }

    /**
     * Writes the block, once: parallel requests that reach the limit together must not create several
     * temporary blocks, which would add up to a permanent one.
     *
     * @param string $ip Client IP
     * @param string $reason Reason shown to admins
     * @return \LoginGuard\Model\Entity\BlockedIp|null Null when another request just did it
     */
    private function block(string $ip, string $reason): ?BlockedIp
    {
        $table = $this->blockedIps();
        $connection = $table->getConnection();
        $lock = 'login_guard:' . md5($ip);
        if ((int)$connection->execute('SELECT GET_LOCK(?, 0)', [$lock])->fetchColumn(0) !== 1) {
            return null;
        }
        try {
            if ($table->activeFor($ip) !== []) {
                return null;
            }
            $now = DateTime::now();
            $earlier = $table->countTemporary(
                $ip,
                $now->subHours((int)LoginGuardPlugin::config('block.permanent_window_hours')),
            );
            $permanent = $earlier >= (int)LoginGuardPlugin::config('block.permanent_after');
            if ($permanent) {
                $reason .= sprintf(' (after %d temporary blocks)', $earlier);
            }
            /** @var \LoginGuard\Model\Entity\BlockedIp $block */
            $block = $table->newEmptyEntity();
            $block->patch([
                'ip' => $ip,
                'type' => $permanent ? BlockedIpsTable::TYPE_PERMANENT : BlockedIpsTable::TYPE_TEMPORARY,
                'source' => BlockedIpsTable::SOURCE_AUTO,
                'app' => LoginGuardPlugin::config('app'),
                'reason' => $reason,
                'expires_at' => $permanent
                    ? null
                    : $now->addMinutes((int)LoginGuardPlugin::config('block.temporary_minutes')),
            ], ['guard' => false]);
            $table->saveOrFail($block);
            self::clearCache();

            return $block;
        } finally {
            $connection->execute('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /**
     * @return list<array{ip: string, type: string, until: int|null}>
     */
    private function activeBlocks(): array
    {
        $now = DateTime::now()->getTimestamp();
        $cached = Cache::read(self::CACHE_KEY);
        $isUsable = is_array($cached) && isset($cached['at'], $cached['blocks']);
        if ($isUsable && $cached['at'] > $now - self::CACHE_SECONDS) {
            return $cached['blocks'];
        }
        try {
            $blocks = [];
            foreach ($this->blockedIps()->find('active')->all() as $block) {
                $blocks[] = [
                    'ip' => (string)$block->ip,
                    'type' => (string)$block->type,
                    'until' => $block->expires_at?->getTimestamp(),
                ];
            }
        } catch (Throwable $e) {
            error_log('LoginGuard: could not read blocked_ips: ' . $e->getMessage());

            return [];
        }
        Cache::write(self::CACHE_KEY, ['at' => $now, 'blocks' => $blocks]);

        return $blocks;
    }

    /**
     * @return \LoginGuard\Model\Table\BlockedIpsTable
     */
    private function blockedIps(): BlockedIpsTable
    {
        /** @var \LoginGuard\Model\Table\BlockedIpsTable */
        return $this->fetchTable('LoginGuard.BlockedIps');
    }

    /**
     * @return \LoginGuard\Model\Table\LoginLogsTable
     */
    private function loginLogs(): LoginLogsTable
    {
        /** @var \LoginGuard\Model\Table\LoginLogsTable */
        return $this->fetchTable('LoginGuard.LoginLogs');
    }
}
