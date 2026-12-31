<?php
declare(strict_types=1);

namespace LoginGuard\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string $app
 * @property string $action
 * @property string $result
 * @property string|null $reason
 * @property string $user_table
 * @property string|null $username As typed by the visitor: always escape it
 * @property string $ip
 * @property string|null $user_agent As sent by the visitor: always escape it
 * @property \Cake\I18n\DateTime $created
 */
class LoginLog extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = ['*' => true, 'id' => false];
}
