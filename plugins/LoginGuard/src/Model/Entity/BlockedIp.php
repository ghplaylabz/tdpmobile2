<?php
declare(strict_types=1);

namespace LoginGuard\Model\Entity;

use Cake\ORM\Entity;
use LoginGuard\Model\Table\BlockedIpsTable;

/**
 * @property int $id
 * @property string $ip
 * @property string $type
 * @property string $source
 * @property string|null $app
 * @property string|null $reason
 * @property \Cake\I18n\DateTime|null $expires_at
 * @property \Cake\I18n\DateTime|null $released_at
 * @property string|null $released_by
 * @property string|null $release_note
 * @property \Cake\I18n\DateTime $created
 * @property \Cake\I18n\DateTime|null $modified
 */
class BlockedIp extends Entity
{
    /**
     * Only what an admin types on the add form can be mass-assigned.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = ['ip' => true, 'reason' => true];

    /**
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->released_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * @return bool
     */
    public function isPermanent(): bool
    {
        return $this->type === BlockedIpsTable::TYPE_PERMANENT;
    }

    /**
     * @return string active, released or expired
     */
    public function state(): string
    {
        if ($this->released_at !== null) {
            return 'released';
        }

        return $this->isActive() ? 'active' : 'expired';
    }
}
