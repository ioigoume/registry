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
   * Hook to assemble the attributes for this specific schema.
   *
   * Implements the "person" objectclass attribute mapping:
   * - cn: derived from the Person's primary name (prefer virtual full_name; fallback "." if missing/blank)
   * - sn: derived from the Person's primary name family; fallback "." if missing/blank
   * - userPassword: emits only SSHA passwords (password_type = "SH") as "{SSHA}{$hash}"
   * - pwdAccountLockedTime: when Person status is Expired or Suspended, emits "000001010000Z"
   *
   * TODO:
   * - v4 distinguished add vs modify and could emit empty arrays on modify to remove attributes
   *   (eg clearing pwdAccountLockedTime). The v5 schema plugin signature does not provide the
   *   operation context, so this method only emits attributes when it has values to set.
   * - This method only returns attributes that are enabled for export (required OR export)
   *   in the schema instance configuration.
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned (eg: People, Groups).
   * @param object $data Provisioned entity (Person or Group).
   * @return array<string,mixed> Assembled attributes
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(
    ProvisioningTarget $provisioningTarget,
    string $className,
    object $data
  ): array {
    $ret = [];

    // Person schema only applies to People provisions
    if ($className !== 'People' || !($data instanceof \App\Model\Entity\Person)) {
      return $ret;
    }

    // Resolve per-schema attribute export config (required OR export)
    $cfg = $this->resolveSchemaAttributeConfigForProvisioningTarget(
      $provisioningTarget,
      'LdapConnector.PersonSchemas',
      $this->ldapObjectClass()
    );

    $cfgByAttr = $cfg['cfgByAttr'];

    $cnEnabled  = $this->ldapSchemaAttributeEnabled($cfgByAttr['cn'] ?? null);
    $snEnabled  = $this->ldapSchemaAttributeEnabled($cfgByAttr['sn'] ?? null);
    $pwEnabled  = $this->ldapSchemaAttributeEnabled($cfgByAttr['userPassword'] ?? null);
    $lockEnabled = $this->ldapSchemaAttributeEnabled($cfgByAttr['pwdAccountLockedTime'] ?? null);

    if (!$cnEnabled && !$snEnabled && !$pwEnabled && !$lockEnabled) {
      return $ret;
    }

    // 1) cn/sn from Primary Name (v4 used PrimaryName; sn must not be blank)
    $primaryName = $data->primary_name ?? null;

    if (($cnEnabled || $snEnabled) && is_object($primaryName)) {
      if ($cnEnabled) {
        // Prefer virtual full_name if available
        $cn = null;

        if (isset($primaryName->full_name) && (string)$primaryName->full_name !== '') {
          $cn = (string)$primaryName->full_name;
        } else {
          // Fallback: best-effort "given family"
          $given = !empty($primaryName->given) ? (string)$primaryName->given : '';
          $family = !empty($primaryName->family) ? (string)$primaryName->family : '';
          $cn = trim($given . ' ' . $family);
        }

        $ret['cn'] = ($cn !== '' ? $cn : '.');
      }

      if ($snEnabled) {
        $sn = !empty($primaryName->family) ? (string)$primaryName->family : '.';
        $ret['sn'] = ($sn !== '' ? $sn : '.');
      }
    } else {
      // Fallback if PrimaryName is missing (keep required attrs valid)
      if ($cnEnabled) {
        $ret['cn'] = '.';
      }
      if ($snEnabled) {
        $ret['sn'] = '.';
      }
    }

    // 2) userPassword from Password records (v4 emitted only SSHA; skip others)
    if ($pwEnabled) {
      $values = [];

      foreach (($data->passwords ?? []) as $p) {
        if (!is_object($p)) {
          continue;
        }

        $ptype = (string)($p->password_type ?? '');
        $pval  = (string)($p->password ?? '');

        // Legacy parity: only Salted SHA1
        if ($ptype === 'SH' && $pval !== '') {
          $values[] = '{SSHA}' . $pval;
        }
      }

      $values = array_values(array_unique($values));

      if (!empty($values)) {
        $ret['userPassword'] = $values;
      }
    }

    // 3) pwdAccountLockedTime (legacy: set sentinel for Expired or Suspended)
    if ($lockEnabled) {
      $status = (string)($data->status ?? '');

      if ($status === \App\Lib\Enum\StatusEnum::Expired || $status === \App\Lib\Enum\StatusEnum::Suspended) {
        $ret['pwdAccountLockedTime'] = '000001010000Z';
      }
      // NOTE: v4 would emit [] on modify to remove; v5 plugin signature does not
      // indicate modify vs add, so we only emit when it should be present.
    }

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
