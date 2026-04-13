<?php
/**
 * COmanage Registry LDAP Connector Schema POSIX Group Table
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

class PosixGroupSchemasTable extends Table {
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
   * and permissions for POSIX Group schema.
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
      'conditions'   => ['LdapSchemaAttributes.objectclass' => 'posixGroup'],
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
   * Define the LDAP Schema attributes for POSIX Group.
   *
   * @return array Array of supported attributes
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function getAttributes(): array {
    return [
      'posixGroup' => [
        'objectclass' => [
          'required' => false
        ],
        'attributes' => [
          'cn' => [
            'required' => true,
            'multiple' => false
          ],
          'gidNumber' => [
            'required' => true,
            'multiple' => false
          ],
          'memberUid' => [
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
   * This method is expected to be called with provisioning data that includes a group context.
   * It performs best-effort mapping:
   * - cn: from group name (if present)
   * - gidNumber: from a computed/available gid number field (if present)
   * - memberUid: from available member UID values (if present)
   *
   * If expected structures are not present, this returns an empty array.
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
        // Fallback if name is unavailable
        $attributes['cn'] = $provisioningData['CoGroup']['description'];
      } else {
        $attributes['cn'] = '.';
      }
    }

    // gidNumber (best-effort; depends on what the provisioning pipeline provides)
    if (!empty($configuredAttributes['gidNumber'])) {
      if (isset($provisioningData['PosixGroup']['gidNumber'])) {
        $attributes['gidNumber'] = (string)$provisioningData['PosixGroup']['gidNumber'];
      } elseif (isset($provisioningData['CoGroup']['gidNumber'])) {
        $attributes['gidNumber'] = (string)$provisioningData['CoGroup']['gidNumber'];
      }
    }

    // memberUid (best-effort; depends on what the provisioning pipeline provides)
    if (!empty($configuredAttributes['memberUid'])) {
      if (!empty($provisioningData['PosixGroup']['memberUid']) && is_array($provisioningData['PosixGroup']['memberUid'])) {
        foreach ($provisioningData['PosixGroup']['memberUid'] as $uid) {
          if ($uid !== null && $uid !== '') {
            $attributes['memberUid'][] = (string)$uid;
          }
        }
      } elseif (!empty($provisioningData['CoGroupMemberUid']) && is_array($provisioningData['CoGroupMemberUid'])) {
        // Optional alternate shape if upstream provides a precomputed list
        foreach ($provisioningData['CoGroupMemberUid'] as $uid) {
          if ($uid !== null && $uid !== '') {
            $attributes['memberUid'][] = (string)$uid;
          }
        }
      }
    }

    // Normalize: de-duplicate and drop empties for multi-valued attributes
    if (!empty($attributes['memberUid']) && is_array($attributes['memberUid'])) {
      $attributes['memberUid'] = array_values(array_unique(array_filter(
        $attributes['memberUid'],
        static fn($x) => $x !== null && $x !== ''
      )));
      if (empty($attributes['memberUid'])) {
        unset($attributes['memberUid']);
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
        ['scope' => ['ldap_schema_id', 'revision', 'posix_group_schema_id']]
      ],
      'provider' => 'table',
      'message' => 'Duplicate POSIX Group Schema definition for this LDAP Schema'
    ]);

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * Ensures that there are no duplicate POSIX Group Schema definitions for a given LDAP Schema,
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
        ['ldap_schema_id', 'revision', 'posix_group_schema_id'],
        'Duplicate POSIX Group Schema definition for this LDAP Schema'
      ),
      'uniquePosixGroupSchemaPerSchemaRevisionParent',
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
    return 'posixGroup';
  }
}
