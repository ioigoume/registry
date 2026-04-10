<?php
/**
 * COmanage Registry LDAP Connector Schema Attribute Entity
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry-plugins
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace LdapConnector\Model\Entity;

use Cake\ORM\Entity;

class LdapSchemaAttribute extends Entity
{
    use \App\Lib\Traits\EntityMetaTrait;

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*'  => true,
        'id' => false,
    ];
}
