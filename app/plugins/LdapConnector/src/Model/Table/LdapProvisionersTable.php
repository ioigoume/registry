<?php
/**
 * COmanage Registry LDAP Provisioners Table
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

use App\Lib\Enum\ProvisioningEligibilityEnum;
use App\Lib\Enum\ProvisioningStatusEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use App\Lib\Util\StringUtilities;
use App\Model\Entity\ProvisioningTarget;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use Cake\Validation\Validator;
use CoreServer\Lib\Enum\LdapCommonCodesEnum;

class LdapProvisionersTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\ProvisionerTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;


  /**
   * Initialization method for the table.
   *
   * Sets up behaviors, table type, associations, supported models for provisioning,
   * and permissions for this table.
   *
   * @param array $config The configuration options passed to the method.
   * @return void
   * @since COmanage Registry v5.3.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);
    $this->setPrimaryLink(['provisioning_target_id']);
    $this->setRequiresCO(true);
    $this->setAllowLookupPrimaryLink(['resync']);

    // Associations
    // Define associations
    $this->belongsTo('ProvisioningTargets');
    $this->belongsTo('Servers');
    $this->belongsTo('DnIdentifierTypes')
      ->setClassName('Types')
      ->setForeignKey('dn_identifier_type_id')
      ->setProperty('dn_identifier_type');

    $this->setDisplayField('server_id');

    // We now link to the new Pluggable Model manager for schemas
    $this->hasMany('LdapConnector.LdapSchemas')
      ->setDependent(true)
      ->setForeignKey('ldap_provisioner_id')
      ->setCascadeCallbacks(true);
    $this->hasMany('LdapConnector.LdapProvisionerDns')
      ->setDependent(true)
      ->setForeignKey('ldap_provisioner_id')
      ->setCascadeCallbacks(true);

    $this->setAutoViewVars([
      'servers' => [
        'type' => 'plugin',
        'model' => 'CoreServer.LdapServers'
      ],
      'dnIdentifierTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ]
    ]);

    $this->setViewContains(['ProvisioningTargets', 'Servers']);
    $this->setEditContains(['ProvisioningTargets', 'Servers']);
    $this->setIndexContains(['ProvisioningTargets', 'Servers']);

    $this->setPermissions([
      // Actions that operate over an entity (ie: require an $id)
      'entity' => [
        'delete' =>   false, // Delete the pluggable object instead
        'edit' =>     ['platformAdmin', 'coAdmin'],
        'resync' =>   ['platformAdmin', 'coAdmin'],
        'view' =>     ['platformAdmin', 'coAdmin']
      ],
      // Actions that operate over a table (ie: do not require an $id)
      'table' => [
        'add' =>      ['platformAdmin', 'coAdmin'],
        'index' =>    ['platformAdmin', 'coAdmin']
      ]
    ]);

    // Declare supported models for provisioning
    $this->setProvisionableModels(['People', 'Groups']);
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
    if (empty($entity->provisioning_target) || empty($entity->provisioning_target->description)) {
      return null;
    }

    return (string)$entity->provisioning_target->description;
  }


  /**
   * After saving a new LdapProvisioner, auto-create one LdapSchema row
   * per available ldap_schema plugin so they are ready to be enabled.
   *
   * @param EventInterface $event Event
   * @param EntityInterface $entity Entity (ie: Co)
   * @param ArrayObject $options Save options
   * @return bool                     True on success
   * @since COmanage Registry v5.3.0
   */
  public function localAfterSave(\Cake\Event\EventInterface $event, \Cake\Datasource\EntityInterface $entity, \ArrayObject $options): bool {
    // Only run on create, not on update
    if (!$entity->isNew()) {
      return true;
    }

    $LdapSchemas = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemas');
    $Plugins = TableRegistry::getTableLocator()->get('Plugins');

    // These schemas are always active — they are RFC-required objectclasses
    $alwaysActive = ['PersonSchemas', 'OrganizationalPersonSchemas', 'InetOrgPersonSchemas'];

    // Get all active ldap_schema plugin models
    $availableSchemas = $Plugins->getActivePluginModels('ldap_schema');

    foreach ($availableSchemas as $pluginName) {
      $modelName = StringUtilities::pluginModel($pluginName);
      $humanReadable = Inflector::humanize(Inflector::underscore($modelName));

      $status = in_array($modelName, $alwaysActive, true)
        ? SuspendableStatusEnum::Active
        : SuspendableStatusEnum::Suspended;

      $schemaEntity = $LdapSchemas->newEntity([
        'ldap_provisioner_id' => $entity->id,
        'plugin'              => $pluginName,
        'status'              => $status,
        'description'         => $humanReadable . ' for Provisioner #' . $entity->id,
      ]);

      $LdapSchemas->save($schemaEntity, ['validate' => false, 'checkRules' => false]);
    }

    return true;
  }


  /**
   * Default validation rules for the table.
   *
   * Defines required fields and their validation types for the table records.
   *
   * @param Validator $validator The validator object.
   * @return Validator
   * @since COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->add('provisioning_target_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('provisioning_target_id');

    $validator->add('server_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('server_id');

    $this->registerStringValidation($validator, $schema, 'dn_attribute_name', true);
    $validator->add('dn_identifier_type_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('dn_identifier_type_id');

//    $validator->add('cluster_id', [
//      'content' => ['rule' => 'isInteger']
//    ]);
//    $validator->allowEmptyString('cluster_id');
//
//    $this->registerStringValidation($validator, $schema, 'unconf_attr_mode', true);
//
//    $this->registerStringValidation($validator, $schema, 'scope_suffix', false);
//
//    $validator->boolean('attr_opts')->allowEmptyString('attr_opts');

    return $validator;
  }

  /**
   * Handles provisioning logic for the target.
   *
   * First pass implementation:
   * - computes and persists DN mappings in ldap_provisioner_dns
   * - returns computed DN as the provisioning "identifier"
   * - does not yet push changes to LDAP (attribute assembly + add/modify strategy comes later)
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned (eg: People, Groups).
   * @param object $data Object data related to the provisioning request.
   * @param string|ProvisioningEligibilityEnum $eligibility Eligibility value for provisioning.
   * @return array Array containing provisioning result keys: status, comment, and identifier.
   * @since COmanage Registry v5.3.0
   */
  public function provision(
    ProvisioningTarget $provisioningTarget,
    string $className,
    object $data,
                       $eligibility
  ): array {
    // Normalize eligibility
    $eligibilityValue = (string)$eligibility;

    // Short-circuit: ineligible records are not provisioned
    if ($eligibilityValue === ProvisioningEligibilityEnum::Ineligible) {
      return [
        'status'     => ProvisioningStatusEnum::NotProvisioned,
        'comment'    => __d('ldap_connector', 'Record is not eligible for provisioning'),
        'identifier' => null,
      ];
    }

    // We keep the LDAP connection step for later; for now the DN mapping is our integration test.
    // (You can uncomment this later when you start pushing entries to LDAP.)
    //
    // $serverId = $provisioningTarget->ldap_provisioner->server_id;
    // $cxn = $this->LdapServers->getLdapConnection($serverId);
    // if (!$cxn) {
    //   throw new \RuntimeException(__d('ldap_connector', 'Failed to obtain LDAP connection for server {0}', [$serverId]));
    // }

    $ldapProvisionerId = $provisioningTarget->ldap_provisioner->id ?? null;
    if (empty($ldapProvisionerId)) {
      return [
        'status'     => ProvisioningStatusEnum::Unknown,
        'comment'    => __d('ldap_connector', 'Missing ldap_provisioner configuration on provisioning target'),
        'identifier' => null,
      ];
    }

    $serverId = (int)($provisioningTarget->ldap_provisioner->server_id ?? 0);
    if ($serverId < 1) {
      return [
        'status'     => ProvisioningStatusEnum::Unknown,
        'comment'    => __d('ldap_connector', 'Missing server_id for LDAP provisioner'),
        'identifier' => null,
      ];
    }

    $CoreLdapServers = TableRegistry::getTableLocator()->get('CoreServer.LdapServers');

    $ldapServer = $CoreLdapServers->find()
      ->where(['server_id' => $serverId])
      ->first();

    if (!$ldapServer) {
      return [
        'status'     => ProvisioningStatusEnum::Unknown,
        'comment'    => __d('ldap_connector', 'LDAP server configuration not found for server_id {0}', [$serverId]),
        'identifier' => null,
      ];
    }

    $peopleBaseDn = (string)($ldapServer->basedn ?? '');
    $groupBaseDn  = (string)($ldapServer->group_basedn ?? '');

    $LdapProvisionerDns = TableRegistry::getTableLocator()->get('LdapConnector.LdapProvisionerDns');

    // Deleted: for first pass, just report "not provisioned" (LDAP delete will come later).
    if ($eligibilityValue === ProvisioningEligibilityEnum::Deleted || $eligibilityValue === 'Deleted') {
      return [
        'status'     => ProvisioningStatusEnum::NotProvisioned,
        'comment'    => __d('ldap_connector', 'Record removed from LDAP'),
        'identifier' => null,
      ];
    }

    // Eligible provisioning: compute/store DN and return it.
    if ($className === 'People') {
      if ($peopleBaseDn === '') {
        return [
          'status'     => ProvisioningStatusEnum::Unknown,
          'comment'    => __d('ldap_connector', 'Missing LDAP server basedn for server_id {0}', [$serverId]),
          'identifier' => null,
        ];
      }

      /** @var \App\Model\Entity\Person $person */
      $person = $data;

      $dnInfo = $LdapProvisionerDns->obtainPersonDn(
        provisioningTarget: $provisioningTarget,
        person: $person,
        baseDn: $peopleBaseDn,
        assign: true
      );

      return [
        'status'     => !empty($dnInfo['newdn']) ? ProvisioningStatusEnum::Provisioned : ProvisioningStatusEnum::NotProvisioned,
        'comment'    => !empty($dnInfo['newdnerr']) ? (string)$dnInfo['newdnerr'] : (string)($dnInfo['newdn'] ?? ''),
        'identifier' => $dnInfo['newdn'] ?? null,
      ];
    }

    if ($className === 'Groups') {
      if ($groupBaseDn === '') {
        return [
          'status'     => ProvisioningStatusEnum::Unknown,
          'comment'    => __d('ldap_connector', 'Missing LDAP server group_basedn for server_id {0}', [$serverId]),
          'identifier' => null,
        ];
      }

      /** @var \App\Model\Entity\Group $group */
      $group = $data;

      $dnInfo = $LdapProvisionerDns->obtainGroupDn(
        provisioningTarget: $provisioningTarget,
        group: $group,
        groupBaseDn: $groupBaseDn,
        assign: true
      );

      return [
        'status'     => !empty($dnInfo['newdn']) ? ProvisioningStatusEnum::Provisioned : ProvisioningStatusEnum::NotProvisioned,
        'comment'    => !empty($dnInfo['newdnerr']) ? (string)$dnInfo['newdnerr'] : (string)($dnInfo['newdn'] ?? ''),
        'identifier' => $dnInfo['newdn'] ?? null,
      ];
    }

    return [
      'status'     => ProvisioningStatusEnum::Unknown,
      'comment'    => __d('ldap_connector', 'Unsupported provisioning class: {0}', [$className]),
      'identifier' => null,
    ];
  }

  /**
   * Queries the backend system to determine live provisioning status.
   *
   * Verifies if the record exists in the backend and retrieves its current provisioning status.
   *
   * @param ProvisioningTarget $cfg The provisioning target entity to check.
   * @param int|null $groupId Optional group ID for the query.
   * @param int|null $personId Optional person ID for the query.
   * @return array Array with provisioning status keys: status, comment, and optional timestamp.
   * @since COmanage Registry v5.3.0
   */
  public function status(
    ProvisioningTarget $cfg,
    ?int $groupId,
    ?int $personId
  ): array {
    $serverId = (int)$cfg->ldap_provisioner->server_id;

    $dn = $this->fetchProvisionedDn($cfg, $groupId, $personId);

    // No DN on file means not provisioned
    if (empty($dn)) {
      return [
        'status'    => ProvisioningStatusEnum::NotProvisioned,
        'timestamp' => null,
        'comment'   => ""
      ];
    }

    $CoreLdapServers = TableRegistry::getTableLocator()->get('CoreServer.LdapServers');

    $cxn = $CoreLdapServers->getLdapConnection($serverId);
    if (!$cxn) {
      return [
        'status'    => ProvisioningStatusEnum::Unknown,
        'timestamp' => null,
        'comment'   => __d('ldap_connector', 'Failed to obtain LDAP connection for server {0}', [$serverId])
      ];
    }

    try {
      $ldapRecord = $CoreLdapServers->queryLdap(
        $cxn,
        $dn,
        "(objectclass=*)",
        ['modifytimestamp']
      );
    } catch (\RuntimeException $e) {
      // LDAP_NO_SUCH_OBJECT (32) means not provisioned
      if ($e->getCode() === LdapCommonCodesEnum::LDAP_NO_SUCH_OBJECT) {
        return [
          'status'    => ProvisioningStatusEnum::NotProvisioned,
          'timestamp' => null,
          'comment'   => $dn
        ];
      }

      // Any other LDAP/runtime error -> unknown
      return [
        'status'    => ProvisioningStatusEnum::Unknown,
        'timestamp' => null,
        'comment'   => $e->getMessage()
      ];
    } catch (\Throwable $e) {
      // Unexpected error -> unknown
      return [
        'status'    => ProvisioningStatusEnum::Unknown,
        'timestamp' => null,
        'comment'   => $e->getMessage()
      ];
    }

    // Entry not found (empty result set) -> not provisioned
    if (empty($ldapRecord['count']) || (int)$ldapRecord['count'] < 1) {
      return [
        'status'    => ProvisioningStatusEnum::NotProvisioned,
        'timestamp' => null,
        'comment'   => $dn
      ];
    }

    // Provisioned: entry exists in LDAP
    $ret = [
      'status'    => ProvisioningStatusEnum::Provisioned,
      'timestamp' => null,
      'comment'   => $dn
    ];

    if (!empty($ldapRecord[0]['modifytimestamp'][0])) {
      $ret['timestamp'] = strtotime($ldapRecord[0]['modifytimestamp'][0]);
    }

    return $ret;
  }

  /**
   * Fetch the currently provisioned DN for a person or group for this LDAP provisioner.
   *
   * @param ProvisioningTarget $provisioningTarget Provisioning target (contains ldap_provisioner).
   * @param int|null $groupId Group ID (if checking group provisioning status).
   * @param int|null $personId Person ID (if checking person provisioning status).
   * @return string|null DN if on file, else null.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function fetchProvisionedDn(
    ProvisioningTarget $provisioningTarget,
    ?int $groupId,
    ?int $personId
  ): ?string {
    if (empty($personId) && empty($groupId)) {
      return null;
    }

    if (empty($provisioningTarget->ldap_provisioner) || empty($provisioningTarget->ldap_provisioner->id)) {
      return null;
    }

    $ldapProvisionerId = (int)$provisioningTarget->ldap_provisioner->id;

    $LdapProvisionerDns = TableRegistry::getTableLocator()->get('LdapConnector.LdapProvisionerDns');

    $where = [
      'LdapProvisionerDns.ldap_provisioner_id' => $ldapProvisionerId,
    ];

    if (!empty($personId)) {
      $where['LdapProvisionerDns.person_id'] = $personId;
    } else {
      $where['LdapProvisionerDns.group_id'] = (int)$groupId;
    }

    $dnRecord = $LdapProvisionerDns->find()
      ->select(['dn'])
      ->where($where)
      ->enableHydration(false)
      ->first();

    return !empty($dnRecord['dn']) ? (string)$dnRecord['dn'] : null;
  }

}
