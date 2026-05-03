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
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace CoreServer\Model\Table;

use App\Lib\Enum\LdapCommonCodesEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use App\Lib\Enum\TableTypeEnum;
use Cake\Log\Log;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use LDAP\Connection;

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
   * LDAP connection cache, keyed by server ID.
   *
   * @var array<int, \LDAP\Connection>
   */
  private array $cxnByServerId = [];

  /**
   * Perform Cake Model initialization.
   *
   * @param  array  $config Configuration options passed to constructor
   * @since         COmanage Registry v5.3.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(TableTypeEnum::Configuration);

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
   * Establish a connection to the specified LDAP server and cache it internally.
   *
   * @param  int $serverId Server ID
   * @return bool True if connected and bound successfully
   * @throws \InvalidArgumentException
   * @throws \RuntimeException
   * @since COmanage Registry v5.3.0
   */
  protected function connect(int $serverId): bool
  {
    $server = $this->Servers->get($serverId, contain: ['LdapServers']);

    if($server->status != SuspendableStatusEnum::Active) {
      throw new \InvalidArgumentException(__d('error', 'inactive', [__d('controller', 'Servers', [1]), $serverId]));
    }

    $cxn = @ldap_connect($server->ldap_server->serverurl);

    if(!$cxn) {
      $this->logLdapError($cxn, 'ldap_connect', [
        'serverurl' => $server->ldap_server->serverurl ?? null
      ]);

      throw new \RuntimeException(
        __d('core_server', 'error.LdapServers.connect', [$server->ldap_server->serverurl]),
        LdapCommonCodesEnum::LDAP_CONNECT_ERROR
      );
    }

    // Always use LDAP v3
    ldap_set_option($cxn, LDAP_OPT_PROTOCOL_VERSION, self::LDAP_PROTOCOL_VERSION);

    // Set network timeout
    ldap_set_option($cxn, LDAP_OPT_NETWORK_TIMEOUT, self::NETWORK_TIMEOUT);

    // Bind if credentials are provided
    if(empty($server->ldap_server->binddn) || empty($server->ldap_server->password)) {
      throw new \RuntimeException(ldap_error($cxn));
    }

    if(!@ldap_bind($cxn, $server->ldap_server->binddn, $server->ldap_server->password)) {
      $this->logLdapError($cxn, 'ldap_bind', [
        'binddn' => $server->ldap_server?->binddn,
      ]);
      throw new \RuntimeException(ldap_error($cxn), ldap_errno($cxn));
    }

    $this->cxnByServerId[$serverId] = $cxn;

    return true;
  }


  /**
   * Retrieve (and if necessary establish) an LDAP connection for the specified server.
   *
   * This method returns a cached LDAP connection for the given server ID. If no
   * connection is currently cached, it will attempt to connect and bind by invoking
   * connect($serverId), which is expected to populate the internal connection cache.
   *
   * @param int $serverId Server ID
   * @return \LDAP\Connection|bool The LDAP connection object on success, or false if not connected.
   * @throws \InvalidArgumentException If the server is not active or is otherwise invalid.
   * @throws \RuntimeException If the connection or bind fails.
   * @since COmanage Registry v5.3.0
   */
  public function getLdapConnection(int $serverId): \LDAP\Connection|bool
  {
    if (empty($this->cxnByServerId[$serverId])) {
      $this->connect($serverId);
    }

    return $this->cxnByServerId[$serverId];
  }

  /**
   * Test connectivity to the LDAP server.
   *
   * @param int $serverId Server ID
   * @param string $name Name of the connection test (for logging)
   *
   * @return bool True if the connection succeeds, false otherwise
   * @since COmanage Registry v5.3.0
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
   * Search an LDAP server.
   *
   * This method wraps ldap_search() with standardized error handling and logging.
   * The caller is responsible for obtaining a bound connection (eg via getLdapConnection()).
   *
   * @param Connection $cxn Active LDAP connection (already connected and bound).
   * @param string $baseDn Base DN for the search.
   * @param string $filter LDAP search filter.
   * @param array $attributes Attributes to return.
   * @return array|bool LDAP search results (ldap_get_entries() format).
   * @since COmanage Registry v5.3.0
   */
  public function queryLdap(
    \LDAP\Connection $cxn,
    string $baseDn,
    string $filter,
    array $attributes = []
  ): array|bool {
    $currentErrorReporting = error_reporting(0);
    $s = @ldap_search($cxn, $baseDn, $filter, $attributes);
    error_reporting($currentErrorReporting);

    if (!$s) {
      $this->logLdapError($cxn, 'ldap_search', [
        'baseDN' => $baseDn,
        'filter' => $filter,
        'attributes' => $attributes
      ]);

      throw new \RuntimeException(ldap_error($cxn) . " (" . $baseDn . ")", ldap_errno($cxn));
    }

    return ldap_get_entries($cxn, $s);
  }

  /**
   * Add an LDAP entry.
   *
   * This method wraps ldap_add() with standardized error handling and logging.
   * The caller is responsible for obtaining a bound connection (eg via getLdapConnection()).
   *
   * @param \LDAP\Connection $cxn Active LDAP connection (already connected and bound).
   * @param string $dn DN of the entry to create.
   * @param array $attributes LDAP attributes to set on the new entry.
   * @return void
   * @throws \RuntimeException On LDAP add failure.
   * @since COmanage Registry v5.3.0
   */
  public function addEntry(\LDAP\Connection $cxn, string $dn, array $attributes): void {
    $currentErrorReporting = error_reporting(0);
    $ok = @ldap_add($cxn, $dn, $attributes);
    error_reporting($currentErrorReporting);

    if (!$ok) {
      $this->logLdapError($cxn, 'ldap_add', [
        'dn' => $dn,
        'attributes' => $attributes
      ]);

      throw new \RuntimeException(ldap_error($cxn), ldap_errno($cxn));
    }
  }

  /**
   * Delete an LDAP entry.
   *
   * This method wraps ldap_delete() with standardized error handling and logging.
   * The caller is responsible for obtaining a bound connection (eg via getLdapConnection()).
   *
   * @param \LDAP\Connection $cxn Active LDAP connection (already connected and bound).
   * @param string $dn DN of the entry to delete.
   * @return void
   * @throws \RuntimeException On LDAP delete failure.
   * @since COmanage Registry v5.3.0
   */
  public function deleteEntry(\LDAP\Connection $cxn, string $dn): void {
    $currentErrorReporting = error_reporting(0);
    $ok = @ldap_delete($cxn, $dn);
    error_reporting($currentErrorReporting);

    if (!$ok) {
      $this->logLdapError($cxn, 'ldap_delete', [
        'dn' => $dn
      ]);

      throw new \RuntimeException(ldap_error($cxn), ldap_errno($cxn));
    }
  }

  /**
   * Modify (replace) LDAP attributes on an entry.
   *
   * This method wraps ldap_mod_replace() with standardized error handling and logging.
   * The caller is responsible for obtaining a bound connection (eg via getLdapConnection()).
   *
   * @param \LDAP\Connection $cxn Active LDAP connection (already connected and bound).
   * @param string $dn DN of the entry to modify.
   * @param array $attributes LDAP attributes to replace.
   * @return void
   * @throws \RuntimeException On LDAP modify failure.
   * @since COmanage Registry v5.3.0
   */
  public function modReplace(\LDAP\Connection $cxn, string $dn, array $attributes): void {
    $currentErrorReporting = error_reporting(0);
    $ok = @ldap_mod_replace($cxn, $dn, $attributes);
    error_reporting($currentErrorReporting);

    if (!$ok) {
      $this->logLdapError($cxn, 'ldap_mod_replace', [
        'dn' => $dn,
        'attributes' => $attributes
      ]);

      throw new \RuntimeException(ldap_error($cxn), ldap_errno($cxn));
    }
  }

  /**
   * Rename (move/rename) an LDAP entry.
   *
   * This method wraps ldap_rename() with standardized error handling and logging.
   * The caller is responsible for obtaining a bound connection (eg via getLdapConnection()).
   *
   * @param \LDAP\Connection $cxn Active LDAP connection (already connected and bound).
   * @param string $oldDn Current (full) DN of the entry.
   * @param string $newRdn New RDN (relative distinguished name) for the entry.
   * @param string|null $newParentDn New parent DN, or null to keep the same parent.
   * @param bool $deleteOldRdn Whether to delete the old RDN value from the entry.
   * @return void
   * @throws \RuntimeException On LDAP rename failure.
   * @since COmanage Registry v5.3.0
   */
  public function renameEntry(
    \LDAP\Connection $cxn,
    string $oldDn,
    string $newRdn,
    ?string $newParentDn = null,
    bool $deleteOldRdn = true
  ): void {
    $currentErrorReporting = error_reporting(0);
    $ok = @ldap_rename($cxn, $oldDn, $newRdn, $newParentDn, $deleteOldRdn);
    error_reporting($currentErrorReporting);

    if (!$ok) {
      $this->logLdapError($cxn, 'ldap_rename', [
        'oldDn' => $oldDn,
        'newRdn' => $newRdn,
        'newParentDn' => $newParentDn,
        'deleteOldRdn' => $deleteOldRdn
      ]);

      throw new \RuntimeException(ldap_error($cxn), ldap_errno($cxn));
    }
  }

  /**
   * Read a single LDAP entry.
   *
   * This is a convenience wrapper around queryLdap() that returns the first entry
   * (index 0) or null if no entry exists at the requested DN.
   *
   * @param \LDAP\Connection $cxn Active LDAP connection (already connected and bound).
   * @param string $dn DN to read.
   * @param array $attributes Attributes to return.
   * @return array|null The first LDAP entry (ldap_get_entries() entry format) or null if not found.
   * @throws \RuntimeException On LDAP search failure.
   * @since COmanage Registry v5.3.0
   */
  public function readEntry(\LDAP\Connection $cxn, string $dn, array $attributes = []): ?array {
    $results = $this->queryLdap($cxn, $dn, '(objectclass=*)', $attributes);

    if (empty($results['count']) || (int)$results['count'] < 1) {
      return null;
    }

    return $results[0] ?? null;
  }

  /**
   * Disconnect (unbind) an LDAP connection for a given server ID.
   *
   * This method unbinds the cached connection (if any) and removes it from the internal cache.
   * It does not throw on unbind failure (unbind failures are generally not actionable).
   *
   * @param int $serverId Server ID.
   * @return void
   * @since COmanage Registry v5.3.0
   */
  public function disconnect(int $serverId): void {
    if (empty($this->cxnByServerId[$serverId])) {
      return;
    }

    $cxn = $this->cxnByServerId[$serverId];

    $currentErrorReporting = error_reporting(0);
    @ldap_unbind($cxn);
    error_reporting($currentErrorReporting);

    unset($this->cxnByServerId[$serverId]);
  }

  /**
   * Disconnect (unbind) all cached LDAP connections.
   *
   * @return void
   * @since COmanage Registry v5.3.0
   */
  public function disconnectAll(): void {
    foreach (array_keys($this->cxnByServerId) as $serverId) {
      $this->disconnect((int)$serverId);
    }
  }

  /**
   * Log useful information after a crash
   *
   * @param \LDAP\Connection $cxn                LDAP Server connection object
   * @param string                    $functionName       LDAP Server method name
   * @param array                     $functionParameters LDAP Server method list of parameters
   *
   * @return void
   * @since  COmanage Registry v5.3.0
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
   * @since         COmanage Registry v5.3.0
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
