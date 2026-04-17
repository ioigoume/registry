<?php
/**
 * COmanage Registry LDAP Connector Schema Plugin CO ID Resolution Trait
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

namespace LdapConnector\Lib\Traits;

trait SchemaPluginCoIdTrait
{
  /**
   * Calculate the CO ID for the current request context for a schema plugin edit page.
   *
   * This helper resolves CO ID via:
   * SchemaPluginTable(id) -> LdapSchemas -> LdapProvisioners -> ProvisioningTargets -> co_id
   *
   * Intended for controllers like:
   * - /ldap-connector/*-schemas/edit/:id
   *
   * @param string $actionName Controller action name to match (default: "edit").
   * @return int|null CO ID if it can be determined, else null.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function calculateRequestedCOIDForSchemaPluginEdit(string $actionName = 'edit'): ?int
  {
    $action = (string)$this->request->getParam('action');

    if ($action !== $actionName) {
      return null;
    }

    $passed = (array)$this->request->getParam('pass');
    $schemaPluginRowId = !empty($passed[0]) ? (int)$passed[0] : null;

    if (empty($schemaPluginRowId)) {
      return null;
    }

    // Works for any schema plugin controller because StandardPluginController provides getCurrentTable()
    $SchemaPluginTable = $this->getCurrentTable();

    $row = $SchemaPluginTable->get($schemaPluginRowId, contain: [
      'LdapSchemas' => [
        'LdapProvisioners' => [
          'ProvisioningTargets',
        ],
      ],
    ]);

    if (!empty($row->ldap_schema)
      && !empty($row->ldap_schema->ldap_provisioner)
      && !empty($row->ldap_schema->ldap_provisioner->provisioning_target)
      && !empty($row->ldap_schema->ldap_provisioner->provisioning_target->co_id)) {
      return (int)$row->ldap_schema->ldap_provisioner->provisioning_target->co_id;
    }

    // Fallback: walk the FKs without relying on contain hydration
    if (!empty($row->ldap_schema_id)) {
      $LdapSchemas = $SchemaPluginTable->getAssociation('LdapSchemas')->getTarget();

      $ldapSchema = $LdapSchemas->get((int)$row->ldap_schema_id, contain: [
        'LdapProvisioners' => [
          'ProvisioningTargets',
        ],
      ]);

      if (!empty($ldapSchema->ldap_provisioner)
        && !empty($ldapSchema->ldap_provisioner->provisioning_target)
        && !empty($ldapSchema->ldap_provisioner->provisioning_target->co_id)) {
        return (int)$ldapSchema->ldap_provisioner->provisioning_target->co_id;
      }
    }

    return null;
  }
}
