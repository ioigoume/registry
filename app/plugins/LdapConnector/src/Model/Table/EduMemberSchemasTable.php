<?php
/**
 * COmanage Registry LDAP Connector Schema eduMember Table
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

use App\Model\Entity\ProvisioningTarget;
use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

class EduMemberSchemasTable extends Table {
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
   * and permissions for eduMember schema.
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
      'conditions'   => ['LdapSchemaAttributes.objectclass' => 'eduMember'],
      'dependent'    => false,
    ]);

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    // Dynamically load only the attributes relevant to this schema's objectclass
    $this->setViewContains($this->ldapSchemaAttributesContain());
    $this->setEditContains($this->ldapSchemaAttributesContain());
    $this->setIndexContains(['LdapSchemas']);

    // For attribute-level type selection (eg hasMember identifier type)
    $this->setAutoViewVars([
      'identifierTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ]
    ]);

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
   * Define the LDAP Schema attributes for eduMember.
   *
   * Notes:
   * - "extendedtype" is not supported in v5.
   * - For hasMember, we provide a database-backed default identifier Type via default_type_id.
   *
   * @return array Array of supported attributes
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function getAttributes(): array {
    // Default identifier type is UID; resolve to Types.id if we have CO context.
    $coId = !empty($this->curCoId) ? (int)$this->curCoId : null;
    $uidTypeId = null;

    if (!empty($coId)) {
      $Types = TableRegistry::getTableLocator()->get('Types');
      // Type "value" is stored lower-case (eg "uid") in Registry defaults
      $uidTypeId = $Types->getTypeId($coId, 'Identifiers.type', 'uid');
    }

    return [
      'eduMember' => [
        'objectclass' => [
          'required' => false
        ],
        'attributes' => [
          'isMemberOf' => [
            'required'    => false,
            'multiple'    => true,
            'description' => __d('ldap_connector', 'field.LdapConnector.eduMember.isMemberOf')
          ],
          'hasMember' => [
            'required'         => false,
            'multiple'         => true,
            'default_type_id'  => $uidTypeId,
            'description'      => __d('ldap_connector', 'field.LdapConnector.eduMember.hasMember')
          ]
        ]
      ]
    ];
  }


  /**
   * Hook to assemble the attributes for this specific schema.
   *
   * Example return values:
   *
   * - For a Person provision (className = "People"):
   *   [
   *     'objectClass' => ['eduMember'],
   *     'isMemberOf'  => ['CO:members:active', 'CO:members:all']
   *   ]
   *
   * - For a Group provision (className = "Groups"):
   *   [
   *     'objectClass' => ['eduMember'],
   *     'hasMember'   => ['alice', 'bob', 'carol']
   *   ]
   *
   * - If no attributes are enabled/exported for this schema instance, or the current
   *   entity does not match the supported model for an attribute:
   *   []
   *
   * Notes:
   * - When this schema contributes any attributes, it also ensures 'objectClass' includes
   *   this schema's objectclass (eg 'eduMember').
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned (eg: People, Groups).
   * @param object $data Provisioned entity (Person or Group).
   * @param string|null $op Provisioning operation: 'add', 'modify', or 'rename' (may be null).
   * @return array<string,mixed> Assembled attributes
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(
    ProvisioningTarget $provisioningTarget,
    string $className,
    object $data,
    ?string $op = null
  ): array {
    $ret = [];

    // Standardized config resolution (ProvisioningTarget -> LdapProvisioner -> LdapSchema -> LdapSchemaAttributes)
    $cfg = $this->resolveSchemaAttributeConfigForProvisioningTarget(
      $provisioningTarget,
      'LdapConnector.EduMemberSchemas',
      $this->ldapObjectClass()
    );

    $cfgByAttr = $cfg['cfgByAttr'];

    // Short-circuit if nothing for this objectclass is enabled for export
    $isMemberOfEnabled = $this->ldapSchemaAttributeEnabled($cfgByAttr['isMemberOf'] ?? null);
    $hasMemberEnabled  = $this->ldapSchemaAttributeEnabled($cfgByAttr['hasMember'] ?? null);

    if (!$isMemberOfEnabled && !$hasMemberEnabled) {
      return $ret;
    }

    // eduMember:isMemberOf (People) — export group names
    if ($isMemberOfEnabled && $className === 'People' && $data instanceof Person) {
      $names = [];

      foreach (($data->group_members ?? []) as $gm) {
        $groupName = null;

        if (is_object($gm)) {
          // Prefer contained Group
          if (!empty($gm->group) && is_object($gm->group) && !empty($gm->group->name)) {
            $groupName = (string)$gm->group->name;
          } elseif (!empty($gm->group_id)) {
            // Fallback: lookup Group name
            try {
              $Groups = TableRegistry::getTableLocator()->get('Groups');
              $g = $Groups->get((int)$gm->group_id);
              if (!empty($g->name)) {
                $groupName = (string)$g->name;
              }
            } catch (\Throwable $e) {
              // best-effort
            }
          }
        }

        if ($groupName !== null && $groupName !== '') {
          $names[] = $groupName;
        }
      }

      $names = array_values(array_unique($names));

      if (!empty($names)) {
        $ret['isMemberOf'] = $names;
      }
    }

    // eduMember:hasMember (Groups) — member identifiers of configured type_id
    if ($hasMemberEnabled && $className === 'Groups' && $data instanceof Group) {
      $typeId = $cfgByAttr['hasMember']['type_id'] ?? null;
      $typeId = ($typeId !== null && $typeId !== '') ? (int)$typeId : null;

      $values = [];

      if (!empty($typeId)) {
        $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

        foreach (($data->group_members ?? []) as $gm) {
          $personId = null;

          if (is_object($gm)) {
            $personId = $gm->person_id ?? null;
          }

          if (empty($personId)) {
            continue;
          }

          $idRows = $Identifiers->find()
            ->select(['identifier'])
            ->where([
              'Identifiers.person_id' => (int)$personId,
              'Identifiers.type_id'   => $typeId,
              'Identifiers.status'    => SuspendableStatusEnum::Active,
            ])
            ->enableHydration(false)
            ->all()
            ->toArray();

          foreach ($idRows as $r) {
            if (!empty($r['identifier'])) {
              $values[] = (string)$r['identifier'];
            }
          }
        }
      }

      $values = array_values(array_unique(array_filter($values, static fn($v) => $v !== '')));

      if (!empty($values)) {
        $ret['hasMember'] = $values;
      } elseif ($op === 'modify' || $op === 'rename') {
        // v4 parity: on modify/rename, emit an empty list to clear any previous values
        $ret['hasMember'] = [];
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
        ['scope' => ['ldap_schema_id', 'revision', 'edu_member_schema_id']]
      ],
      'provider' => 'table',
      'message' => 'Duplicate eduMember Schema definition for this LDAP Schema'
    ]);

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id', 'revision', 'edu_member_schema_id'],
        'Duplicate eduMember Schema definition for this LDAP Schema'
      ),
      'uniqueEduMemberSchemaPerSchemaRevisionParent',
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
    return 'eduMember';
  }
}
