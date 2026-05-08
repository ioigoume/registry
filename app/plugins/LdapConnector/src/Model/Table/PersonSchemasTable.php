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

use App\Lib\Enum\StatusEnum;
use App\Model\Entity\Person;
use App\Model\Entity\ProvisioningTarget;
use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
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
  use \LdapConnector\Lib\Traits\LdapObjectClassSchemaTrait;
  use \LdapConnector\Lib\Traits\LdapSchemaProvisioningConfigTrait;

  /**
   * Perform Cake model initialization.
   *
   * Sets behaviors, associations, primary link, default contains (including filtered attributes),
   * and permissions for Person schema.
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
      'foreignKey'  => 'ldap_schema_id',
      'bindingKey'  => 'ldap_schema_id',
      'propertyName'=> 'ldap_schema_attributes',
      'conditions'  => ['LdapSchemaAttributes.objectclass' => 'person'],
      'dependent'   => false,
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
   * @since v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Define the LDAP Schema attributes for Person.
   *
   * @return array Array of supported attributes
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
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
   * Hook to assemble LDAP attributes for the "person" objectclass (People only).
   *
   * Mapping:
   * - cn: derived from the Person's primary name (prefer full_name; fallback "." if blank/missing)
   * - sn: derived from the Person's primary name family (fallback "." if blank/missing)
   * - userPassword: exports only salted SHA1 hashes (password_type = "SH") as "{SSHA}{$hash}"
   * - pwdAccountLockedTime: set to "000001010000Z" when Person status is Expired or Suspended;
   *   on modify/rename, cleared with an empty array when not applicable
   *
   * Example (modify):
   * <code>
   * [
   *   'objectClass'          => ['person'],
   *   'cn'                   => 'Robert Andrews',
   *   'sn'                   => 'Andrews',
   *   'userPassword'         => ['{SSHA}...'],
   *   'pwdAccountLockedTime' => [],
   * ]
   * </code>
   *
   * Notes:
   * - When this schema contributes any attributes, it also ensures 'objectClass' includes
   *   this schema's objectclass (eg 'person').
   *
   * @param ProvisioningTarget $provisioningTarget Provisioning target being processed.
   * @param string $className Provisioned model name (eg: People, Groups).
   * @param object $data Provisioned entity.
   * @param string|null $op Provisioning operation: 'add', 'modify', or 'rename' (may be null).
   * @return array<string,mixed> LDAP attributes for this schema.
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

    if ($className !== 'People' || !($data instanceof Person)) {
      return $ret;
    }

    $isModifyLike = ($op === 'modify' || $op === 'rename');

    $cfg = $this->resolveSchemaAttributeConfigForProvisioningTarget(
      $provisioningTarget,
      'LdapConnector.PersonSchemas',
      $this->ldapObjectClass()
    );

    $cfgByAttr = $cfg['cfgByAttr'];

    $enabled = fn(?array $a): bool => $this->ldapSchemaAttributeEnabled($a);

    $cnEnabled   = $enabled($cfgByAttr['cn'] ?? null);
    $snEnabled   = $enabled($cfgByAttr['sn'] ?? null);
    $pwEnabled   = $enabled($cfgByAttr['userPassword'] ?? null);
    $lockEnabled = $enabled($cfgByAttr['pwdAccountLockedTime'] ?? null);

    if (!$cnEnabled && !$snEnabled && !$pwEnabled && !$lockEnabled) {
      return $ret;
    }

    $primaryName = $data->primary_name ?? null;

    if ($cnEnabled) {
      $cn = '';

      if (is_object($primaryName)) {
        if (isset($primaryName->full_name) && (string)$primaryName->full_name !== '') {
          $cn = (string)$primaryName->full_name;
        } else {
          $given = !empty($primaryName->given) ? (string)$primaryName->given : '';
          $family = !empty($primaryName->family) ? (string)$primaryName->family : '';
          $cn = trim($given . ' ' . $family);
        }
      }

      $ret['cn'] = ($cn !== '' ? $cn : '.');
    }

    if ($snEnabled) {
      $sn = '';

      if (is_object($primaryName) && isset($primaryName->family)) {
        $sn = (string)$primaryName->family;
      }

      $ret['sn'] = ($sn !== '' ? $sn : '.');
    }

    if ($pwEnabled) {
      if ($isModifyLike) {
        $ret['userPassword'] = [];
      }

      $values = [];

      foreach (($data->passwords ?? []) as $p) {
        if (!is_object($p)) {
          continue;
        }

        $ptype = (string)($p->password_type ?? '');
        $pval  = (string)($p->password ?? '');

        if ($ptype === 'SH' && $pval !== '') {
          $values[] = '{SSHA}' . $pval;
        }
      }

      $values = array_values(array_unique(array_filter($values, static fn($v) => $v !== '')));

      if (!empty($values)) {
        $ret['userPassword'] = $values;
      } elseif (!$isModifyLike) {
        unset($ret['userPassword']);
      }
    }

    if ($lockEnabled) {
      $status = (string)($data->status ?? '');

      $isLocked = (
        $status === StatusEnum::Expired
        || $status === StatusEnum::Suspended
      );

      if ($isLocked) {
        $ret['pwdAccountLockedTime'] = '000001010000Z';
      } elseif ($isModifyLike) {
        $ret['pwdAccountLockedTime'] = [];
      }
    }

    $this->ensureSchemaObjectClass($ret);

    return $ret;
  }

  /**
   * Default validation rules.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->add('ldap_schema_id', 'uniquePerSchemaRevisionParent', [
      'rule' => [
        'validateUnique',
        ['scope' => ['ldap_schema_id', 'revision', 'person_schema_id']]
      ],
      'provider' => 'table',
      'message' => 'Duplicate Person Schema definition for this LDAP Schema'
    ]);

    return $validator;
  }


  /**
   * Build application integrity rules.
   *
   * Ensures that there are no duplicate Person Schema definitions for a given LDAP Schema,
   * revision, and parent schema.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id', 'revision', 'person_schema_id'],
        'Duplicate Person Schema definition for this LDAP Schema'
      ),
      'uniquePersonSchemaPerSchemaRevisionParent',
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
  public function ldapObjectClass(): string
  {
    return 'person';
  }
}
