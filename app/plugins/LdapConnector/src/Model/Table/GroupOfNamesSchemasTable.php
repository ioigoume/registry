<?php
/**
 * COmanage Registry LDAP Connector Schema Group Of Names Table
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
use Cake\Validation\Validator;

class GroupOfNamesSchemasTable extends Table {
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
   * Sets behaviors, associations, primary link, default contains (including filtered attributes),
   * and permissions for Group Of Names schema.
   *
   * @param array $config Table configuration options passed to the constructor.
   * @return void
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');
    $this->hasMany('LdapConnector.LdapSchemaAttributes', [
      'foreignKey'   => 'ldap_schema_id',
      'bindingKey'   => 'ldap_schema_id',
      'propertyName' => 'ldap_schema_attributes',
      'conditions'   => ['LdapSchemaAttributes.objectclass' => 'groupOfNames'],
      'dependent'    => false,
    ]);

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    // Dynamically load only the attributes relevant to this schema's objectclass
    $this->setViewContains($this->ldapSchemaAttributesContain());
    $this->setEditContains($this->ldapSchemaAttributesContain());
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
   * @since  COmanage Registry v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Define the LDAP Schema attributes for groupOfNames.
   *
   * @return array Array of supported attributes
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function getAttributes(): array {
    return [
      'groupOfNames' => [
        'objectclass' => [
          'required' => false
        ],
        'attributes' => [
          'cn' => [
            'required' => true,
            'multiple' => false
          ],
          'member' => [
            'required' => true,
            'multiple' => true
          ],
          'owner' => [
            'required' => false,
            'multiple' => true
          ],
          'description' => [
            'required' => false,
            'multiple' => false
          ]
        ]
      ]
    ];
  }

  /**
   * Hook to assemble the attributes for this specific schema.
   *
   * This method is expected to be called with provisioning data that includes a group context.
   * It performs best-effort mapping:
   * - cn: from group name
   * - member: from group member DNs (if the provisioning pipeline provides them)
   * - owner: from group owner DNs (if the provisioning pipeline provides them)
   * - description: from group description
   *
   * @param array $configuredAttributes Attributes configured for this target.
   * @param array $provisioningData Full set of data passed to provision().
   * @return array Assembled attributes
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(array $configuredAttributes, array $provisioningData): array {
    $attributes = [];

    // This schema is for group objects; if we don't have a group context, do nothing.
    if (empty($provisioningData['CoGroup']['id'])) {
      return $attributes;
    }

    // cn
    if (!empty($configuredAttributes['cn'])) {
      if (!empty($provisioningData['CoGroup']['name'])) {
        $attributes['cn'] = $provisioningData['CoGroup']['name'];
      } elseif (!empty($provisioningData['CoGroup']['description'])) {
        $attributes['cn'] = $provisioningData['CoGroup']['description'];
      } else {
        $attributes['cn'] = '.';
      }
    }

    // description
    if (!empty($configuredAttributes['description']) && !empty($provisioningData['CoGroup']['description'])) {
      $attributes['description'] = $provisioningData['CoGroup']['description'];
    }

    // member (DNs of group members; depends on what the provisioning pipeline provides)
    if (!empty($configuredAttributes['member'])) {
      if (!empty($provisioningData['CoGroupMemberDn']) && is_array($provisioningData['CoGroupMemberDn'])) {
        foreach ($provisioningData['CoGroupMemberDn'] as $dn) {
          if ($dn !== null && $dn !== '') {
            $attributes['member'][] = (string)$dn;
          }
        }
      } elseif (!empty($provisioningData['GroupOfNames']['member']) && is_array($provisioningData['GroupOfNames']['member'])) {
        foreach ($provisioningData['GroupOfNames']['member'] as $dn) {
          if ($dn !== null && $dn !== '') {
            $attributes['member'][] = (string)$dn;
          }
        }
      }

      // groupOfNames requires at least one member; use a placeholder if none resolved
      if (empty($attributes['member'])) {
        $attributes['member'] = [''];
      }
    }

    // owner (DNs of group owners; optional)
    if (!empty($configuredAttributes['owner'])) {
      if (!empty($provisioningData['CoGroupOwnerDn']) && is_array($provisioningData['CoGroupOwnerDn'])) {
        foreach ($provisioningData['CoGroupOwnerDn'] as $dn) {
          if ($dn !== null && $dn !== '') {
            $attributes['owner'][] = (string)$dn;
          }
        }
      } elseif (!empty($provisioningData['GroupOfNames']['owner']) && is_array($provisioningData['GroupOfNames']['owner'])) {
        foreach ($provisioningData['GroupOfNames']['owner'] as $dn) {
          if ($dn !== null && $dn !== '') {
            $attributes['owner'][] = (string)$dn;
          }
        }
      }
    }

    // Normalize multi-valued attributes
    foreach (['member', 'owner'] as $attr) {
      if (!empty($attributes[$attr]) && is_array($attributes[$attr])) {
        $attributes[$attr] = array_values(array_unique(array_filter(
          $attributes[$attr],
          static fn($x) => $x !== null
        )));
        if (empty($attributes[$attr])) {
          unset($attributes[$attr]);
        }
      }
    }

    return $attributes;
  }

  /**
   * Default validation rules.
   *
   * Enforces single instantiation per ldap_schema_id in a changelog-safe way.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator {
    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->add('ldap_schema_id', 'uniquePerSchemaRevisionParent', [
      'rule' => [
        'validateUnique',
        ['scope' => ['ldap_schema_id', 'revision', 'group_of_names_schema_id']]
      ],
      'provider' => 'table',
      'message' => 'Duplicate Group Of Names Schema definition for this LDAP Schema'
    ]);

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * Ensures that there are no duplicate Group Of Names Schema definitions for a given LDAP Schema,
   * revision, and parent schema.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id', 'revision', 'group_of_names_schema_id'],
        'Duplicate Group Of Names Schema definition for this LDAP Schema'
      ),
      'uniqueGroupOfNamesSchemPerSchemaRevisionParent',
      ['errorField' => 'ldap_schema_id']
    );

    return $rules;
  }

  /**
   * The LDAP objectclass this schema model manages.
   *
   * @return string Objectclass name managed by this schema.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function ldapObjectClass(): string {
    return 'groupOfNames';
  }
}
