<?php
declare(strict_types=1);

namespace LdapConnector\Model\Entity;

use Cake\ORM\Entity;

class LdapSchema extends Entity {
  protected array $_accessible = [
    '*' => true,
    'id' => false,
  ];
}
