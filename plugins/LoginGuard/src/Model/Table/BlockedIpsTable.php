<?php
declare(strict_types=1);

namespace LoginGuard\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use LoginGuard\LoginGuardPlugin;
use LoginGuard\Model\Entity\BlockedIp;
use LoginGuard\Util\IpRange;

/**
 * One row per block. Rows are never deleted: ended blocks are the IP's history.
 */
class BlockedIpsTable extends Table
{
    public const TYPE_TEMPORARY = 'temporary';
    public const TYPE_PERMANENT = 'permanent';

    public const SOURCE_AUTO = 'auto';
    public const SOURCE_MANUAL = 'manual';

    /**
     * @param array<string, mixed> $config Table config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('blocked_ips');
        $this->setPrimaryKey('id');
        $this->setDisplayField('ip');
        $this->setEntityClass(BlockedIp::class);
        $this->addBehavior('Timestamp');
    }

    /**
     * @return string
     */
    public static function defaultConnectionName(): string
    {
        return (string)LoginGuardPlugin::config('block.datasource');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('ip', 'create')
            ->notEmptyString('ip')
            ->add('ip', 'range', [
                'rule' => fn($value): bool => is_string($value) && IpRange::normalize($value) !== null,
                'message' => __('Enter an IP address or a range such as 203.0.113.0/24.'),
                'last' => true,
            ])
            ->add('ip', 'width', [
                'rule' => fn($value): bool => is_string($value) && IpRange::isNarrowEnough($value),
                'message' => __('This range is too wide. The widest allowed is /16 (IPv4) or /32 (IPv6).'),
            ])
            ->scalar('reason')
            ->maxLength('reason', 255)
            ->allowEmptyString('reason');
    }

    /**
     * Blocks in force now.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findActive(SelectQuery $query): SelectQuery
    {
        return $query->where([
            $this->aliasField('released_at') . ' IS' => null,
            'OR' => [
                $this->aliasField('expires_at') . ' IS' => null,
                $this->aliasField('expires_at') . ' >' => DateTime::now(),
            ],
        ]);
    }

    /**
     * Blocks that expired or were released.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findEnded(SelectQuery $query): SelectQuery
    {
        return $query->where(['OR' => [
            $this->aliasField('released_at') . ' IS NOT' => null,
            $this->aliasField('expires_at') . ' <=' => DateTime::now(),
        ]]);
    }

    /**
     * Active blocks that cover an address, including ranges.
     *
     * @param string $ip IP address
     * @return list<\LoginGuard\Model\Entity\BlockedIp>
     */
    public function activeFor(string $ip): array
    {
        return array_values(array_filter(
            $this->find('active')->all()->toList(),
            fn(BlockedIp $block): bool => IpRange::contains($ip, [$block->ip]),
        ));
    }

    /**
     * Temporary blocks of an IP since a moment. An admin's release clears the slate: blocks up to the
     * latest release don't count.
     *
     * @param string $ip IP address
     * @param \Cake\I18n\DateTime $since Start of the period
     * @return int
     */
    public function countTemporary(string $ip, DateTime $since): int
    {
        $lastReleased = $this->find()
            ->select(['id'])
            ->where(['ip' => $ip, 'released_at IS NOT' => null])
            ->orderByDesc('id')
            ->first();

        return $this->find()
            ->where([
                'ip' => $ip,
                'type' => self::TYPE_TEMPORARY,
                'created >=' => $since,
                'id >' => $lastReleased->id ?? 0,
            ])
            ->count();
    }

    /**
     * Ends every active block on the same address or range as this one.
     *
     * @param \LoginGuard\Model\Entity\BlockedIp $block Block
     * @param string $adminId Who released it
     * @param string $note Why it is safe
     * @return int Blocks ended
     */
    public function release(BlockedIp $block, string $adminId, string $note): int
    {
        $ended = 0;
        foreach ($this->find('active')->where([$this->aliasField('ip') => $block->ip])->all() as $active) {
            $active->patch([
                'released_at' => DateTime::now(),
                'released_by' => $adminId,
                'release_note' => mb_substr($note, 0, 255),
            ], ['guard' => false]);
            $this->saveOrFail($active);
            $ended++;
        }

        return $ended;
    }
}
