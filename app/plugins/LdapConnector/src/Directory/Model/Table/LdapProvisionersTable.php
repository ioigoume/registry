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
 * @since         COmanage Registry v5.2.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace LdapConnector\Model\Table;

use App\Model\Entity\ProvisioningTarget;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class LdapProvisionersTable extends Table {
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\ProvisionerTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \App\Lib\Traits\ProvisionerTrait;


  /**
   * Initialization method for the table.
   *
   * Sets up behaviors, table type, associations, supported models for provisioning,
   * and permissions for this table.
   *
   * @param array $config The configuration options passed to the method.
   * @return void
   * @since COmanage Registry v5.2.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);
    $this->setPrimaryLink(['provisioning_target_id']);
    $this->setRequiresCO(true);

    // Associations
    $this->belongsTo('ProvisioningTargets');
    $this->belongsTo('CoreServer.LdapServers', [
      'foreignKey' => 'server_id'
    ]);

    $this->setProvisionableModels([
      'People',
      'Groups'
    ]);

    $this->setPermissions([
      'entity' => [
        'delete' => false, // Delete the pluggable object instead
        'edit' => ['platformAdmin', 'coAdmin'],
        'view' => ['platformAdmin', 'coAdmin']
      ],
      'table' => [
        'add' => false,
        'index' => ['platformAdmin', 'coAdmin']
      ]
    ]);

    // Declare supported models for provisioning
    $this->setProvisionableModels(['People', 'Groups']);
  }

  /**
   * Default validation rules for the table.
   *
   * Defines required fields and their validation types for the table records.
   *
   * @param Validator $validator The validator object.
   * @return Validator
   * @since COmanage Registry v5.2.0
   */
  public function validationDefault(Validator $validator): Validator {
    $validator->integer('provisioning_target_id')->requirePresence('provisioning_target_id', 'create');
    $validator->integer('server_id')->requirePresence('server_id', 'create');

    $validator->notEmptyString('dn_attribute_name');
    $validator->notEmptyString('dn_identifier_type');
    $validator->notEmptyString('unconf_attr_mode');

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
   * @param string $eligibility Eligibility value for provisioning.
   * @return array Array containing provisioning result keys: status, comment, and identifier.
   * @since COmanage Registry v5.2.0
   */
  public function provision(
    ProvisioningTarget $provisioningTarget,
    string $className,
    object $data,
    string $eligibility // or ProvisioningEligibilityEnum $eligibility depending on your core version
  ): array {

    // ... LDAP connection and assembly logic goes here ...

    // MUST return an array with these exact keys:
    return [
      'status'      => ProvisioningStatusEnum::Unknown, // Or Provisioned, NotProvisioned
      'comment'     => 'Action comment or error message',
      'identifier'  => null // Optional: Provisioning Target Specific Identifier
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
   * @since COmanage Registry v5.2.0
   */
  public function status(
    ProvisioningTarget $provisioningTarget,
    ?int $groupId,
    ?int $personId
  ): array {

    // ... LDAP query to check if the record actually exists in the backend ...

    // MUST return an array with these exact keys:
    return [
      'status'    => ProvisioningStatusEnum::Unknown, // Or Provisioned, NotProvisioned
      'comment'   => 'Live status comment',
      'timestamp' => null // Optional: last update/provisioning time from the backend
    ];
  }

}
