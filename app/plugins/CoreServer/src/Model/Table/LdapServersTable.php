<?php
/**
 * COmanage Registry LDAP Servers Table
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
 * @package       registry
 * @since         COmanage Registry v5.2.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace CoreServer\Model\Table;

use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Log\Log;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class LdapServersTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

  const NETWORK_TIMEOUT = 10;
  const LDAP_PROTOCOL_VERSION = 3;

  /**
   * LDAP connection object or boolean status.
   *
   * This property is used to store the connection resource
   * for an LDAP server when established.
   *
   * @var \LDAP\Connection|bool
   */
  private \LDAP\Connection|bool $cxn;

  /**
   * Perform Cake Model initialization.
   *
   * @param  array  $config Configuration options passed to constructor
   * @since         COmanage Registry v5.2.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);

    // Define associations
    $this->belongsTo('Servers');

    $this->setDisplayField('serverurl');

    $this->setPrimaryLink('server_id');
    $this->setRequiresCO(true);

    $this->setPermissions([
      'entity' => [
        'delete' =>   false, // Delete the pluggable object instead
        'edit' =>     ['platformAdmin', 'coAdmin'],
        'testconnection' =>     ['platformAdmin', 'coAdmin'],
        'view' =>     ['platformAdmin', 'coAdmin']
      ],
      'table' => [
        'add' =>      ['platformAdmin', 'coAdmin'],
        'index' =>    ['platformAdmin', 'coAdmin']
      ]
    ]);
  }

  /**
   * Establish a connection to the specified LDAP server.
   *
   * @param  int $serverId Server ID
   * @return \LDAP\Connection|resource Connected and bound LDAP resource
   * @throws \InvalidArgumentException
   * @throws \RuntimeException
   * @since         COmanage Registry v5.2.0
   */
  protected function connect(int $serverId): bool
  {
    $server = $this->Servers->get($serverId, contain: ['LdapServers']);

    if($server->status != SuspendableStatusEnum::Active) {
      throw new \InvalidArgumentException(__d('error', 'inactive', [__d('controller', 'Servers', [1]), $serverId]));
    }

    $this->cxn = @ldap_connect($server->ldap_server->serverurl);

    if(!$this->cxn) {
      $this->logLdapError($this->cxn, 'ldap_connect', [
        'serverurl' => $server->ldap_server?->serverurl
      ]);
      throw new \RuntimeException(__d('core_server', 'error.LdapServers.connect', [$server->ldap_server->serverurl]));
    }

    // Always use LDAP v3
    ldap_set_option($this->cxn, LDAP_OPT_PROTOCOL_VERSION, self::LDAP_PROTOCOL_VERSION);

    // Set network timeout (the old plugin used a default of 10 seconds)
    ldap_set_option($this->cxn, LDAP_OPT_NETWORK_TIMEOUT, self::NETWORK_TIMEOUT);

    // Bind if credentials are provided
    if(empty($server->ldap_server->binddn) || empty($server->ldap_server->password)) {
      throw new \RuntimeException(ldap_error($this->cxn));
    }

    if(!@ldap_bind($this->cxn, $server->ldap_server->binddn, $server->ldap_server->password)) {
      $this->logLdapError($this->cxn, 'ldap_bind', [
        'binddn' => $server->ldap_server?->binddn,
      ]);
      throw new \RuntimeException(ldap_error($this->cxn), ldap_errno($this->cxn));
    }

    return true;
  }


  /**
   * Retrieve the current LDAP connection object or its status.
   *
   * This method returns the current LDAP connection object if established,
   * or a boolean status indicating the connection's state.
   *
   * @param int $serverId Server ID
   *
   * @return \LDAP\Connection|bool The LDAP connection object or false if not connected.
   * @since COmanage Registry v5.2.0
   */
  public function getLdapConnection(int $serverId): \LDAP\Connection|bool
  {
    if (empty($this->cxn)) {
      $this->connect($serverId);
    }
    return $this->cxn;
  }

  /**
   * Test connectivity to the LDAP server.
   *
   * @param int $serverId Server ID
   * @param string $name Name of the connection test (for logging)
   *
   * @return bool True if the connection succeeds, false otherwise
   * @since COmanage Registry v5.2.0
   */
  public function checkConnectivity(int $serverId, string $name): bool
  {
    try {
      $cxn = $this->getLdapConnection($serverId);
      if ($cxn) {
        return true;
      }
    } catch (\Exception $e) {
      Log::error(__METHOD__ . "::Connection test '{$name}' failed: " . $e->getMessage());
    }

    return false;
  }

  /**
   * Log useful information after a crash
   *
   * @param \LDAP\Connection $cxn                LDAP Server connection object
   * @param string                    $functionName       LDAP Server method name
   * @param array                     $functionParameters LDAP Server method list of parameters
   *
   * @return void
   * @since  COmanage Registry v5.2.0
   */
  public function logLdapError(\LDAP\Connection $cxn, string $functionName, array $functionParameters = []): void {
    $context = [
      'method' => $functionName,
      'parameters' => $functionParameters,
      'error_code' => ldap_errno($cxn),
      'error_message' => ldap_err2str(ldap_errno($cxn))
    ];

    ldap_get_option($cxn, LDAP_OPT_DIAGNOSTIC_MESSAGE, $err);
    if (!empty($err)) {
      $context['diagnostic_message'] = $err;
    }

    Log::error(__METHOD__ . "::LDAP error during $functionName", $context);
  }

  /**
   * Set validation rules.
   *
   * @param  Validator $validator Validator
   * @return Validator            Validator
   * @since         COmanage Registry v5.2.0
   */
  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->add('server_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('server_id');

    $this->registerStringValidation($validator, $schema, 'serverurl', true);

    $validator->add('serverurl', [
      'validUrl' => [
        'rule' => ['custom', '/^ldaps?:\/\/.*/'],
        'message' => __d('core_server', 'error.LdapServers.serverurl.valid')
      ]
    ]);

    $this->registerStringValidation($validator, $schema, 'binddn', true);
    $this->registerStringValidation($validator, $schema, 'password', true);

    // Core base DN (used for People)
    $this->registerStringValidation($validator, $schema, 'basedn', true);

    // Group base DN
    $this->registerStringValidation($validator, $schema, 'group_basedn', false);

    return $validator;
  }
}
