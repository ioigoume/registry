<?php
/**
 * COmanage Registry LDAP Connector Schema Person Table
 *
 * Portions licensed to the University Corporation for Advanced Internet
 * Development, Inc. ("UCAID") under one or more contributor license agreements.
 * See the NOTICE file distributed with this work for additional information
 * regarding copyright ownership.
 *
 * UCAID licenses this file to you under the Apache License, Version 2.0
 * (the "License"); you may not use this file except in compliance with the
 * License. You may obtain a copy of the License at:
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry-plugins
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace LdapConnector\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class PersonSchemasTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    $this->setViewContains(['LdapSchemas']);
    $this->setEditContains(['LdapSchemas']);
    $this->setIndexContains(['LdapSchemas']);

    $this->setPermissions([
      'entity' => [
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit'   => ['platformAdmin', 'coAdmin'],
        'view'   => ['platformAdmin', 'coAdmin']
      ],
      'table' => [
        'add'   => ['platformAdmin', 'coAdmin'],
        'index' => ['platformAdmin', 'coAdmin']
      ]
    ]);
  }

  /**
   * Generates a display field for the given entity.
   *
   * This method retrieves a description from the provisioning target
   * if available and uses it as the display field.
   *
   * @param EntityInterface $entity The entity being processed.
   * @return string|null The generated display field, or null if unavailable.
   * @since v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Define the LDAP Schema attributes for Person
   *
   * @return array Array of supported attributes
   */
  public function getAttributes(): array {
    return [
      'person' => [
        'objectclass' => [
          'required' => true
        ],
        'attributes' => [
          'cn' => [
            'required' => true,
            'multiple' => false
          ],
          'sn' => [
            'required' => true,
            'multiple' => false
          ],
          'userPassword' => [
            'required' => false,
            'multiple' => true
          ],
          'pwdAccountLockedTime' => [
            'required' => false,
            'multiple' => true
          ]
        ]
      ]
    ];
  }

  /**
   * Hook to assemble the attributes for this specific schema.
   *
   * @param array $configuredAttributes Attributes configured for this target
   * @param array $provisioningData Full set of data passed to provision()
   * @return array Assembled attributes
   */
  public function assemblePluginAttributes(array $configuredAttributes, array $provisioningData): array {
    $attributes = [];

    if (empty($provisioningData['CoPerson']['id'])) {
      return $attributes;
    }

    // 1. Map `cn` and `sn` from the Primary Name
    if (!empty($provisioningData['PrimaryName'])) {
      $nameData = $provisioningData['PrimaryName'];

      // Ensure we are working with an Entity so we can access the virtual 'full_name'
      if (!($nameData instanceof \Cake\ORM\Entity)) {
        $NamesTable = \Cake\ORM\TableRegistry::getTableLocator()->get('Names');
        $nameEntity = $NamesTable->newEntity($nameData, ['accessibleFields' => ['*' => true]]);
      } else {
        $nameEntity = $nameData;
      }

      if (!empty($configuredAttributes['cn'])) {
        $attributes['cn'] = $nameEntity->full_name;
      }

      if (!empty($configuredAttributes['sn'])) {
        // The person schema DOES require sn to be populated.
        $attributes['sn'] = !empty($nameEntity->family) ? $nameEntity->family : '.';
      }
    } else {
      // Fallback if PrimaryName is missing but these are required
      if (!empty($configuredAttributes['cn'])) $attributes['cn'] = '.';
      if (!empty($configuredAttributes['sn'])) $attributes['sn'] = '.';
    }

    // 2. Map `userPassword` from cm_passwords
    if (!empty($configuredAttributes['userPassword']) && !empty($provisioningData['Password'])) {
      foreach ($provisioningData['Password'] as $up) {
        if (isset($up['password_type']) && $up['password_type'] === 'SH') {
          $attributes['userPassword'][] = '{SSHA}' . $up['password'];
        }
      }
    }

    return $attributes;
  }


  /**
   * Default validation rules.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @since comanage v5.2.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->boolean('export_user_password')
      ->allowEmptyString('export_user_password');
    $validator->boolean('export_pwd_account_locked_time')
      ->allowEmptyString('export_pwd_account_locked_time');

    return $validator;
  }
}
