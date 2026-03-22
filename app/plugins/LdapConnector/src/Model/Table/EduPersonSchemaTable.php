<?php
/**
 * COmanage Registry LDAP Connector EduPerson Schema Table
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
use Cake\Validation\Validator;

class EduPersonSchemaTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setPrimaryLink(['ldap_schema_id']);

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
   * Define the LDAP Schema attributes for EduPerson
   *
   * @return array Array of supported attributes
   */
  public function getAttributes(): array {
    return [
      'eduPerson' => [
        'objectclass' => [
          'required' => false
        ],
        'attributes' => [
          'eduPersonAffiliation' => [
            'required'  => false,
            'multiple'  => true
          ],
          'eduPersonEntitlement' => [
            'required'  => false,
            'multiple'  => true
          ],
          'eduPersonNickname' => [
            'required'    => false,
            'multiple'    => true,
            'typekey'     => 'en.name.type',
            'defaulttype' => 'Preferred'
          ],
          'eduPersonOrcid' => [
            'required'  => false,
            'multiple'  => true,
            'alloworgvalue' => true
          ],
          'eduPersonPrincipalName' => [
            'required'  => false,
            'multiple'  => false,
            'alloworgvalue' => true,
            'extendedtype' => 'identifier_types',
            'defaulttype' => 'ePPN'
          ],
          'eduPersonPrincipalNamePrior' => [
            'required'  => false,
            'multiple'  => true,
            'extendedtype' => 'identifier_types',
            'defaulttype' => 'ePPN'
          ],
          'eduPersonScopedAffiliation' => [
            'required'  => false,
            'multiple'  => true,
            'requirescope' => true
          ],
          'eduPersonUniqueId' => [
            'required'  => false,
            'multiple'  => false,
            'extendedtype' => 'identifier_types',
            'defaulttype' => 'Enterprise',
            'requirescope' => true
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

    // We only process if dealing with a Person object
    if (empty($provisioningData['CoPerson']['id'])) {
      return $attributes;
    }

    // Usually derived from provisioner configuration (e.g. $provisioningTarget->ldap_provisioner->scope_suffix)
    // Here we assume it is passed somehow, or we extract it safely if mapped in the target
    // We'll use a placeholder variable to represent the appended scope when required.
    $scopeSuffix = ''; // e.g. '@example.org'
    if (!empty($configuredAttributes['eduPersonScopedAffiliation']['scope_suffix'])) {
      $scopeSuffix = '@' . ltrim($configuredAttributes['eduPersonScopedAffiliation']['scope_suffix'], '@');
    }

    // eduPersonAffiliation and eduPersonScopedAffiliation (from CoPersonRole)
    if (!empty($provisioningData['CoPersonRole'])) {
      foreach ($provisioningData['CoPersonRole'] as $r) {
        if (!empty($r['affiliation'])) {
          if (!empty($configuredAttributes['eduPersonAffiliation'])) {
            $attributes['eduPersonAffiliation'][] = $r['affiliation'];
          }
          if (!empty($configuredAttributes['eduPersonScopedAffiliation']) && $scopeSuffix !== '') {
            $attributes['eduPersonScopedAffiliation'][] = $r['affiliation'] . $scopeSuffix;
          }
        }
      }
    }

    // eduPersonEntitlement (Normally derived via CO Services based on Group Memberships)
    // The exact entitlement URL mapping usually comes from a component service mapping,
    // but here we just safely extract it if provided in the provisioning data structure.
    if (!empty($configuredAttributes['eduPersonEntitlement']) && !empty($provisioningData['Entitlement'])) {
      foreach ($provisioningData['Entitlement'] as $ent) {
        $attributes['eduPersonEntitlement'][] = $ent['entitlement']; // or mapped service URL
      }
    }

    // eduPersonNickname (from Name)
    if (!empty($configuredAttributes['eduPersonNickname']) && !empty($provisioningData['Name'])) {
      $targetType = $configuredAttributes['eduPersonNickname']['type'] ?? null;
      $NamesTable = \Cake\ORM\TableRegistry::getTableLocator()->get('Names');

      foreach ($provisioningData['Name'] as $n) {
        if (empty($targetType) || $targetType == $n['type']) {
          $nameEntity = ($n instanceof \Cake\ORM\Entity)
            ? $n
            : $NamesTable->newEntity($n, ['accessibleFields' => ['*' => true]]);

          $attributes['eduPersonNickname'][] = $nameEntity->full_name;
        }
      }
    }

    // Identifiers (Orcid, PrincipalName, PrincipalNamePrior, UniqueId)
    $idMappings = [
      'eduPersonOrcid'              => ['target' => 'eduPersonOrcid', 'append_scope' => false],
      'eduPersonPrincipalName'      => ['target' => 'eduPersonPrincipalName', 'append_scope' => false],
      'eduPersonPrincipalNamePrior' => ['target' => 'eduPersonPrincipalNamePrior', 'append_scope' => false],
      'eduPersonUniqueId'           => ['target' => 'eduPersonUniqueId', 'append_scope' => true]
    ];

    if (!empty($provisioningData['Identifier'])) {
      foreach ($idMappings as $attrName => $config) {
        if (!empty($configuredAttributes[$attrName])) {

          $targetType = $configuredAttributes[$attrName]['type'] ?? null;

          foreach ($provisioningData['Identifier'] as $m) {
            // Note: eduPersonOrcid typically forces type = 'orcid' but we rely on $targetType
            if (empty($targetType) || $targetType == $m['type']) {
              $val = $m['identifier'];

              if ($config['append_scope'] && $scopeSuffix !== '') {
                $val .= $scopeSuffix;
              }

              $attributes[$config['target']][] = $val;

              // eduPersonPrincipalName and eduPersonUniqueId are Single Value, so break
              if ($attrName === 'eduPersonPrincipalName' || $attrName === 'eduPersonUniqueId') {
                break;
              }
            }
          }
        }
      }
    }

    // Handle single-value attributes flattening
    if (isset($attributes['eduPersonPrincipalName']) && is_array($attributes['eduPersonPrincipalName'])) {
      $attributes['eduPersonPrincipalName'] = $attributes['eduPersonPrincipalName'][0];
    }
    if (isset($attributes['eduPersonUniqueId']) && is_array($attributes['eduPersonUniqueId'])) {
      $attributes['eduPersonUniqueId'] = $attributes['eduPersonUniqueId'][0];
    }

    return $attributes;
  }

  public function validationDefault(Validator $validator): Validator {
    $validator->integer('ldap_schema_id')->requirePresence('ldap_schema_id', 'create');

    return $validator;
  }
}
