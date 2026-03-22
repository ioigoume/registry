<?php
declare(strict_types=1);

namespace CoreSchema\Model\Entity;

use Cake\ORM\Entity;

class PersonSchema extends Entity {
  protected array $_accessible = [
    '*' => true,
    'id' => false,
  ];
}
