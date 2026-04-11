<?php
/**
 * COmanage Registry LDAP Connector Schema Organizational Person Table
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
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

class OrganizationalPersonSchemasTable extends Table
{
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
  use \LdapConnector\Lib\Traits\LdapObjectClassSchemaTrait;

  /**
   * Perform Cake model initialization.
   *
   * @param array $config Table configuration options passed to the constructor.
   * @return void
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function initialize(array $config): void
  {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');

    // Allow the schema edit view to post LdapSchemaAttributes[*] and have a clear association path.
    // (Even if you persist exports via controller trait, this keeps the model consistent.)
    $this->hasMany('LdapConnector.LdapSchemaAttributes', [
      'foreignKey'   => 'ldap_schema_id',
      'bindingKey'   => 'ldap_schema_id',
      'propertyName' => 'ldap_schema_attributes',
      'conditions'   => ['LdapSchemaAttributes.objectclass' => 'organizationalPerson'],
      'dependent'    => false,
    ]);

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    // Dynamically load only the attributes relevant to this schema's objectclass
    $this->setViewContains($this->ldapSchemaAttributesContain());
    $this->setEditContains($this->ldapSchemaAttributesContain());
    $this->setIndexContains(['LdapSchemas']);

    $this->setAutoViewVars([
      'telephoneNumbersTypes' => [
        'type' => 'type',
        'attribute' => 'TelephoneNumbers.type'
      ],
      'addressesTypes' => [
        'type' => 'type',
        'attribute' => 'Addresses.type'
      ]
    ]);

    $this->setPermissions([
      'entity' => [
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit'   => ['platformAdmin', 'coAdmin'],
        'view'   => ['platformAdmin', 'coAdmin'],
      ],
      'table' => [
        'add'   => ['platformAdmin', 'coAdmin'],
        'index' => ['platformAdmin', 'coAdmin'],
      ],
    ]);
  }

  /**
   * Generates a display field for the given entity.
   *
   * @param EntityInterface $entity The entity being processed.
   * @return string|null The generated display field, or null if unavailable.
   * @since v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string
  {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Define the LDAP Schema attributes for OrganizationalPerson.
   *
   * @return array
   * @since  COmanage Registry v5.3.0
   */
  public function getAttributes(): array
  {
    // Resolve database-backed default type IDs, if we have a CO context.
    // Many Registry tables rely on $this->curCoId (populated by CoIdEventListener).
    $coId = !empty($this->curCoId) ? (int)$this->curCoId : null;

    $officeTelTypeId = null;
    $faxTelTypeId = null;
    $officeAddrTypeId = null;

    if (!empty($coId)) {
      $Types = TableRegistry::getTableLocator()->get('Types');

      $officeTelTypeId  = $Types->getTypeId($coId, 'TelephoneNumbers.type', 'office');
      $faxTelTypeId     = $Types->getTypeId($coId, 'TelephoneNumbers.type', 'fax');
      $officeAddrTypeId = $Types->getTypeId($coId, 'Addresses.type', 'office');
    }

    return [
      'organizationalPerson' => [
        'objectclass' => [
          'required' => true,
        ],
        'attributes' => [
          'title' => [
            'required' => false,
            'multiple' => true,
          ],
          'ou' => [
            'required' => false,
            'multiple' => true,
          ],
          'telephoneNumber' => [
            'required'         => false,
            'multiple'         => true,
            'default_type_id'  => $officeTelTypeId,
          ],
          'facsimileTelephoneNumber' => [
            'required'         => false,
            'multiple'         => true,
            'default_type_id'  => $faxTelTypeId,
          ],
          'street' => [
            'required'  => false,
            'grouping'  => 'address',
          ],
          'l' => [
            'required'  => false,
            'grouping'  => 'address',
          ],
          'st' => [
            'required'  => false,
            'grouping'  => 'address',
          ],
          'postalCode' => [
            'required'  => false,
            'grouping'  => 'address',
          ],
        ],
        'groupings' => [
          'address' => [
            'label'            => 'Address',
            'multiple'         => true,
            'default_type_id'  => $officeAddrTypeId,
          ],
        ],
      ],
    ];
  }

  /**
   * Hook to assemble the attributes for this specific schema.
   *
   * Notes:
   * - Default types are resolved via Types->getTypeId() (database-backed), not enums.
   * - This implementation is intentionally conservative: it only maps what is clearly
   *   represented in provisioning data without inventing new joins.
   *
   * @param array $configuredAttributes Attributes configured for this target.
   * @param array $provisioningData Full set of data passed to provision().
   * @return array Assembled attributes
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(array $configuredAttributes, array $provisioningData): array
  {
    $attributes = [];

    if (empty($provisioningData['CoPerson']['id'])) {
      return $attributes;
    }

    $coId = null;
    if (!empty($provisioningData['CoPerson']['co_id'])) {
      $coId = (int)$provisioningData['CoPerson']['co_id'];
    }

    $Types = TableRegistry::getTableLocator()->get('Types');

    // Helper: resolve a Type "value" (like 'office', 'fax') to a type_id for an attribute
    $typeId = function (string $attribute, string $value) use ($Types, $coId): ?int {
      if (empty($coId)) {
        return null;
      }
      return $Types->getTypeId(coId: $coId, attribute: $attribute, value: $value);
    };

    // title and ou are most naturally sourced from PersonRoles, if present
    if (!empty($provisioningData['PersonRole']) && is_array($provisioningData['PersonRole'])) {
      foreach ($provisioningData['PersonRole'] as $pr) {
        if (!empty($configuredAttributes['title']) && !empty($pr['title'])) {
          $attributes['title'][] = $pr['title'];
        }
        if (!empty($configuredAttributes['ou']) && !empty($pr['ou'])) {
          $attributes['ou'][] = $pr['ou'];
        }
      }
    }

    // telephoneNumber / facsimileTelephoneNumber from TelephoneNumbers
    if (!empty($provisioningData['TelephoneNumber']) && is_array($provisioningData['TelephoneNumber'])) {
      $officeTypeId = $typeId('TelephoneNumbers.type', 'office');
      $faxTypeId    = $typeId('TelephoneNumbers.type', 'fax');

      foreach ($provisioningData['TelephoneNumber'] as $tn) {
        if (empty($tn['number'])) {
          continue;
        }

        // If we can resolve the type_id, only map matching types; otherwise map all numbers (best-effort).
        $tnTypeId = isset($tn['type_id']) ? (int)$tn['type_id'] : null;

        if (!empty($configuredAttributes['telephoneNumber'])) {
          if ($officeTypeId === null || $tnTypeId === null || $tnTypeId === $officeTypeId) {
            $attributes['telephoneNumber'][] = $tn['number'];
          }
        }

        if (!empty($configuredAttributes['facsimileTelephoneNumber'])) {
          if ($faxTypeId !== null && $tnTypeId !== null) {
            if ($tnTypeId === $faxTypeId) {
              $attributes['facsimileTelephoneNumber'][] = $tn['number'];
            }
          }
        }
      }
    }

    // address grouping from Addresses
    if (!empty($provisioningData['Address']) && is_array($provisioningData['Address'])) {
      $officeAddrTypeId = $typeId('Addresses.type', 'office');

      foreach ($provisioningData['Address'] as $addr) {
        // Filter to office addresses if we can determine type_id
        $addrTypeId = isset($addr['type_id']) ? (int)$addr['type_id'] : null;

        if ($officeAddrTypeId !== null && $addrTypeId !== null && $addrTypeId !== $officeAddrTypeId) {
          continue;
        }

        if (!empty($configuredAttributes['street']) && !empty($addr['street'])) {
          $attributes['street'][] = $addr['street'];
        }
        if (!empty($configuredAttributes['l']) && !empty($addr['locality'])) {
          $attributes['l'][] = $addr['locality'];
        }
        if (!empty($configuredAttributes['st']) && !empty($addr['state'])) {
          $attributes['st'][] = $addr['state'];
        }
        if (!empty($configuredAttributes['postalCode']) && !empty($addr['postal_code'])) {
          $attributes['postalCode'][] = $addr['postal_code'];
        }
      }
    }

    // Normalize: drop empty arrays
    foreach ($attributes as $k => $v) {
      if (is_array($v)) {
        $v = array_values(array_filter($v, static fn($x) => $x !== null && $x !== ''));
        if (empty($v)) {
          unset($attributes[$k]);
        } else {
          $attributes[$k] = $v;
        }
      }
    }

    return $attributes;
  }

  /**
   * Default validation rules.
   *
   * Enforces single instantiation per ldap_schema_id in a changelog-safe way
   * (must include revision + parent FK in the uniqueness definition, as with PersonSchemas).
   *
   * @param Validator $validator Validator instance.
   * @return Validator
   * @since  COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->add('ldap_schema_id', 'uniquePerSchemaRevisionParent', [
      'rule' => [
        'validateUnique',
        ['scope' => ['ldap_schema_id', 'revision', 'organizational_person_schema_id']]
      ],
      'provider' => 'table',
      'message' => 'Duplicate Organizational Person Schema definition for this LDAP Schema',
    ]);

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * @param RulesChecker $rules Rules checker.
   * @return RulesChecker
   * @since  COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id', 'revision', 'organizational_person_schema_id'],
        'Duplicate Organizational Person Schema definition for this LDAP Schema'
      ),
      'uniqueOrgPersonSchemaPerSchemaRevisionParent',
      ['errorField' => 'ldap_schema_id']
    );

    return $rules;
  }

  /**
   * The LDAP objectclass this schema model manages.
   *
   * @return string
   * @since  COmanage Registry v5.3.0
   */
  public function ldapObjectClass(): string
  {
    return 'organizationalPerson';
  }
}
