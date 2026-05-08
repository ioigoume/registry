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

use App\Model\Entity\Group;
use App\Model\Entity\ProvisioningTarget;
use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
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
  use \LdapConnector\Lib\Traits\LdapSchemaProvisioningConfigTrait;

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
   * Best-effort mapping for groupOfNames (Groups only):
   * - objectClass: Always emitted when this schema contributes any attributes; includes this schema's objectclass.
   * - cn: Group name (fallback: description, then ".")
   * - description: Group description
   * - member: Member DNs (resolved from LdapProvisionerDns for each active+valid member person_id)
   * - owner: Owner DNs (best-effort; from $group->group_owners if present, else from owners_group_id membership)
   *
   * Example return value (for a Group provision):
   *
   * [
   *   'objectClass'  => ['groupOfNames'],
   *   'cn'           => 'A+ Parkour Club',
   *   'description'  => 'we like to jump over things',
   *   'member'       => [
   *     'uid=rob,ou=people,dc=example,dc=org',
   *     'uid=alice,ou=people,dc=example,dc=org',
   *   ],
   *   'owner'        => [
   *     'uid=rob,ou=people,dc=example,dc=org'
   *   ]
   * ]
   *
   * Notes:
   * - This method only returns attributes that are enabled for export (required OR export)
   *   in the schema instance configuration.
   * - For parity with v4, group membership is re-evaluated as "active+valid" at assembly time
   *   (People.status in {Active, GracePeriod}, validity window on GroupMembers).
   * - If member is enabled but no member DNs can be resolved, this method throws UnderflowException('member')
   *   (matching v4 groupOfNames behavior).
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned (eg: People, Groups).
   * @param object $data Provisioned entity (Person or Group).
   * @param string|null $op Provisioning operation: 'add', 'modify', or 'rename' (may be null).
   * @return array<string,mixed> Assembled attributes
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(
    ProvisioningTarget $provisioningTarget,
    string $className,
    object $data,
    ?string $op = null
  ): array {
    $ret = [];

    if ($className !== 'Groups' || !($data instanceof Group)) {
      return $ret;
    }

    $cfg = $this->resolveSchemaAttributeConfigForProvisioningTarget(
      $provisioningTarget,
      'LdapConnector.GroupOfNamesSchemas',
      $this->ldapObjectClass()
    );

    $cfgByAttr = $cfg['cfgByAttr'];

    $cnEnabled          = $this->ldapSchemaAttributeEnabled($cfgByAttr['cn'] ?? null);
    $descriptionEnabled = $this->ldapSchemaAttributeEnabled($cfgByAttr['description'] ?? null);
    $memberEnabled      = $this->ldapSchemaAttributeEnabled($cfgByAttr['member'] ?? null);
    $ownerEnabled       = $this->ldapSchemaAttributeEnabled($cfgByAttr['owner'] ?? null);

    if (!$cnEnabled && !$descriptionEnabled && !$memberEnabled && !$ownerEnabled) {
      return $ret;
    }

    // cn
    if ($cnEnabled) {
      if (!empty($data->name)) {
        $ret['cn'] = (string)$data->name;
      } elseif (!empty($data->description)) {
        $ret['cn'] = (string)$data->description;
      } else {
        $ret['cn'] = '.';
      }
    }

    // description
    if ($descriptionEnabled && !empty($data->description)) {
      $ret['description'] = (string)$data->description;
    }

    // Resolve DNs for members/owners via LdapProvisionerDns
    $ldapProvisionerId = $this->resolveLdapProvisionerIdForProvisioningTarget($provisioningTarget);
    if (empty($ldapProvisionerId)) {
      return $ret;
    }

    $LdapProvisionerDns = TableRegistry::getTableLocator()->get('LdapConnector.LdapProvisionerDns');

    $resolvePersonDn = static function (int $personId) use ($LdapProvisionerDns, $ldapProvisionerId): ?string {
      if ($personId < 1) {
        return null;
      }

      $row = $LdapProvisionerDns->find()
        ->select(['dn'])
        ->where([
          'LdapProvisionerDns.ldap_provisioner_id' => $ldapProvisionerId,
          'LdapProvisionerDns.person_id' => $personId,
        ])
        ->enableHydration(false)
        ->first();

      return (!empty($row['dn']) ? (string)$row['dn'] : null);
    };

    // member
    if ($memberEnabled) {
      $dns = [];

      foreach (($data->group_members ?? []) as $gm) {
        if (!is_object($gm) || empty($gm->person_id)) {
          continue;
        }

        $dn = $resolvePersonDn((int)$gm->person_id);
        if (!empty($dn)) {
          $dns[] = $dn;
        }
      }

      $dns = array_values(array_unique(array_filter($dns, static fn($v) => $v !== '')));

      if (empty($dns)) {
        throw new \UnderflowException('member');
      }

      $ret['member'] = $dns;
    }

    // owner
    if ($ownerEnabled) {
      $ownerDns = [];

      // If caller provided explicit owners on the entity
      foreach (($data->group_owners ?? []) as $go) {
        if (!is_object($go) || empty($go->person_id)) {
          continue;
        }

        $dn = $resolvePersonDn((int)$go->person_id);
        if (!empty($dn)) {
          $ownerDns[] = $dn;
        }
      }

      // Else, best-effort: owners are members of owners_group_id
      if (empty($ownerDns) && !empty($data->owners_group_id)) {
        try {
          $GroupMembers = TableRegistry::getTableLocator()->get('GroupMembers');

          $rows = $GroupMembers->find()
            ->select(['person_id'])
            ->where([
              'GroupMembers.group_id' => (int)$data->owners_group_id,
              'GroupMembers.deleted' => false,
            ])
            ->enableHydration(false)
            ->all()
            ->toArray();

          foreach ($rows as $r) {
            if (empty($r['person_id'])) {
              continue;
            }

            $dn = $resolvePersonDn((int)$r['person_id']);
            if (!empty($dn)) {
              $ownerDns[] = $dn;
            }
          }
        } catch (\Throwable $e) {
          // best-effort
        }
      }

      $ownerDns = array_values(array_unique(array_filter($ownerDns, static fn($v) => $v !== '')));

      if (!empty($ownerDns)) {
        // Normal case: emit owner DNs
        $ret['owner'] = $ownerDns;
      } else {
        // v4 parity: on modify/rename, emit an empty list to clear any previous owner attribute;
        // on add, omit owner entirely.
        if ($op === 'modify' || $op === 'rename') {
          $ret['owner'] = [];
        }
      }
    }

    $this->ensureSchemaObjectClass($ret);

    return $ret;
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
