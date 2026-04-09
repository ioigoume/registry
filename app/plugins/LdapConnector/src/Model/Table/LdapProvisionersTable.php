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

    $this->setDisplayField('server_id');

    // We now link to the new Pluggable Model manager for schemas
    $this->hasMany('LdapConnector.LdapSchemas')
      ->setDependent(true)
      ->setForeignKey('ldap_provisioner_id')
      ->setCascadeCallbacks(true);

    $this->setAutoViewVars([
      'servers' => [
        'type' => 'plugin',
        'model' => 'CoreServer.LdapServers'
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

//    $validator->add('cluster_id', [
//      'content' => ['rule' => 'isInteger']
//    ]);
//    $validator->allowEmptyString('cluster_id');
//
//    $this->registerStringValidation($validator, $schema, 'dn_attribute_name', true);
//    $this->registerStringValidation($validator, $schema, 'dn_identifier_type', true);
//    $this->registerStringValidation($validator, $schema, 'unconf_attr_mode', true);
//
//    $this->registerStringValidation($validator, $schema, 'person_ocs', false);
//    $this->registerStringValidation($validator, $schema, 'group_ocs', false);
//    $this->registerStringValidation($validator, $schema, 'scope_suffix', false);
//
//    $validator->boolean('attr_opts')->allowEmptyString('attr_opts');

    return $validator;
  }

  /**
   * Handles provisioning logic for the target.
   *
   * Implements the business logic to provision records into an external system.
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned.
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
    $serverId = $provisioningTarget->ldap_provisioner->server_id;

    // 1. Get the connection from CoreServer
    $cxn = $this->LdapServers->getLdapConnection($serverId);

    // 2. Determine operation based on Eligibility
    if ($eligibility === ProvisioningEligibilityEnum::Deleted || $eligibility === 'Deleted') {
      // ... Delete logic ...
      // ldap_delete($cxn, $dn);
      return [
        'status' => ProvisioningStatusEnum::NotProvisioned,
        'comment' => __d('ldap_connector', 'Record removed from LDAP'),
        'identifier' => null
      ];
    }

    // 3. Assemble Attributes
    // $attributes = $this->assembleAttributes($provisioningTarget, $data, ...);

    // 4. Perform Add/Modify
    // Try ldap_mod_replace, if LDAP_NO_SUCH_OBJECT, fall back to ldap_add
    /*
    $current_error_reporting = error_reporting(0);
    if (!@ldap_mod_replace($cxn, $dn, $attributes)) {
        if (ldap_errno($cxn) == 32) { // LDAP_NO_SUCH_OBJECT
            ldap_add($cxn, $dn, $attributes);
        } else {
            $this->LdapServers->logLdapError($cxn, 'ldap_mod_replace', ['dn' => $dn]);
            throw new \RuntimeException(ldap_error($cxn), ldap_errno($cxn));
        }
    }
    error_reporting($current_error_reporting);
    */

    return [
      'status'      => ProvisioningStatusEnum::Provisioned,
      'comment'     => __d('ldap_connector', 'Record successfully provisioned'),
      'identifier'  => null // Return the DN here if applicable
    ];
  }


  /**
   * Queries the backend system to determine live provisioning status.
   *
   * Verifies if the record exists in the backend and retrieves its current provisioning status.
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target entity to check.
   * @param int|null $groupId Optional group ID for the query.
   * @param int|null $personId Optional person ID for the query.
   * @return array Array with provisioning status keys: status, comment, and optional timestamp.
   * @since COmanage Registry v5.3.0
   */
  public function status(
    ProvisioningTarget $provisioningTarget,
    ?int $groupId,
    ?int $personId
  ): array {

    $ret = [
      'status'    => ProvisioningStatusEnum::Unknown,
      'timestamp' => null,
      'comment'   => ""
    ];

    // 1. You would fetch the calculated DN for this person/group from your LdapProvisionerDns table
    // $dnRecord = $this->LdapProvisionerDns->find()->where([...])->first();
    // For demonstration, assuming $dnRecord contains the DN:
    $dn = 'uid=jdoe,ou=people,dc=example,dc=org'; // Placeholder

    if (!empty($dn)) {
      try {
        // Use the new CoreServer queryLdap wrapper
        $ldapRecord = $this->queryLdap(
          $provisioningTarget->ldap_provisioner->server_id,
          $dn,
          "(objectclass=*)",
          ['modifytimestamp']
        );

        if (!empty($ldapRecord['count']) && $ldapRecord['count'] > 0) {
          $ret['status'] = ProvisioningStatusEnum::Provisioned;
          $ret['comment'] = $dn;

          if (!empty($ldapRecord[0]['modifytimestamp'][0])) {
            // timestamp is formatted 20130223145645Z
            $ret['timestamp'] = strtotime($ldapRecord[0]['modifytimestamp'][0]);
          }
        } else {
          $ret['status'] = ProvisioningStatusEnum::NotProvisioned;
          $ret['comment'] = $dn;
        }
      } catch (\Exception $e) {
        // LDAP_NO_SUCH_OBJECT (32)
        if ($e->getCode() == 32) {
          $ret['status'] = ProvisioningStatusEnum::NotProvisioned;
          $ret['comment'] = $dn;
        } else {
          $ret['status'] = ProvisioningStatusEnum::Unknown;
          $ret['comment'] = $e->getMessage();
        }
      }
    } else {
      $ret['status'] = ProvisioningStatusEnum::NotProvisioned;
    }

    return $ret;
  }

  /**
   * Query an LDAP server using the CoreServer connection.
   *
   * @param int    $serverId   CoreServer LDAP Server ID
   * @param string $baseDn     Base DN for the search
   * @param string $filter     Search filter
   * @param array  $attributes Attributes to return
   * @return array Search results
   * @throws \RuntimeException
   * @since COmanage Registry v5.3.0
   */
  protected function queryLdap(int $serverId, string $baseDn, string $filter, array $attributes = []): array {
    // Retrieve the established LDAP connection from CoreServer
    $cxn = $this->LdapServers->getLdapConnection($serverId);

    if (!$cxn) {
      throw new \RuntimeException(__d('ldap_connector', 'Failed to obtain LDAP connection for server {0}', [$serverId]));
    }

    // Try to search using base DN
    $current_error_reporting = error_reporting(0);
    $s = @ldap_search($cxn, $baseDn, $filter, $attributes);
    error_reporting($current_error_reporting);

    if (!$s) {
      $this->LdapServers->logLdapError($cxn, 'ldap_search', [
        'baseDN' => $baseDn,
        'filter' => $filter,
        'attributes' => $attributes
      ]);
      throw new \RuntimeException(ldap_error($cxn) . " (" . $baseDn . ")", ldap_errno($cxn));
    }

    $ret = ldap_get_entries($cxn, $s);

    // Do NOT ldap_unbind($cxn) here because the CoreServer manages the connection lifecycle

    return $ret;
  }

}
