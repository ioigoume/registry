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

use Cake\ORM\Table;

class PersonSchemaTable extends Table {

  public function initialize(array $config): void {
    parent::initialize($config);

    // This model does not have a corresponding database table
    $this->setTable(false);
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
}
