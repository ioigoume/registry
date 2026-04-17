<?php
/**
 * COmanage Registry LDAP Connector inetOrgPerson Schema Controller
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

namespace LdapConnector\Controller;

use App\Controller\StandardPluginController;
use Cake\Event\EventInterface;
use Cake\Http\Response;

class InetOrgPersonSchemasController extends StandardPluginController
{
  use \LdapConnector\Lib\Traits\SchemaAttributeExportTrait;

  /**
   * Pagination configuration.
   *
   * @var array<string, mixed>
   * @since COmanage Registry v5.3.0
   */
  protected array $paginate = [
    'order' => [
      'InetOrgPersonSchemas.id' => 'asc',
    ],
  ];

  /**
   * Edit an inetOrgPerson Schema.
   *
   * Updates schema attributes for the specified inetOrgPerson Schema ID.
   *
   * @param string $id The ID of the inetOrgPerson Schema to edit.
   * @return Response|null The response object rendered by the parent class.
   * @throws \Throwable If an error occurs during persistence of attribute exports.
   * @since COmanage Registry v5.3.0
   */
  public function edit(string $id)
  {
    $response = parent::edit($id);

    if ($this->request->is(['post', 'put'])) {
      $this->persistSchemaAttributeExports($id, 'LdapSchemaAttributes');
    }

    return $response;
  }

  /**
   * Callback run prior to the request render.
   *
   * Establishes the breadcrumb parent object (LdapSchema) for edit/view pages.
   *
   * @param EventInterface $event Cake Event.
   * @return Response|void|null
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function beforeRender(EventInterface $event)
  {
    $link = $this->getPrimaryLink(true);

    if (!empty($link->value)) {
      $this->set('vv_bc_parent_obj', $this->InetOrgPersonSchemas->LdapSchemas->get($link->value));
      $this->set('vv_bc_parent_displayfield', $this->InetOrgPersonSchemas->LdapSchemas->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->InetOrgPersonSchemas->LdapSchemas->getPrimaryKey());
    }

    // Derive the currently selected Address grouping type from one member attribute (street).
    // This is only for rendering the grouping dropdown's current value.
    $addressGroupingTypeId = null;

    $vvObj = $this->viewBuilder()->getVar('vv_obj');
    if (!empty($vvObj)
      && !empty($vvObj->ldap_schema)
      && !empty($vvObj->ldap_schema->ldap_schema_attributes)) {
      foreach ($vvObj->ldap_schema->ldap_schema_attributes as $a) {
        if (!empty($a->attribute) && $a->attribute === 'roomNumber') {
          $addressGroupingTypeId = $a->type_id ?? null;
          break;
        }
      }
    }

    $this->set('vv_address_grouping_type_id', $addressGroupingTypeId);

    return parent::beforeRender($event);
  }

  /**
   * Calculate the CO ID for the current request context.
   *
   * For /ldap-connector/inet-org-person-schemas/edit/:id, derive CO via:
   * InetOrgPersonSchemas(id) -> LdapSchemas -> LdapProvisioners -> ProvisioningTargets -> co_id
   *
   * This supports proper Types resolution in the schema UI (via AutoViewVars).
   *
   * @return int|null CO ID if it can be determined, else null.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function calculateRequestedCOID(): ?int
  {
    $action = (string)$this->request->getParam('action');

    if ($action !== 'edit') {
      return null;
    }

    $passed = (array)$this->request->getParam('pass');
    $inetOrgPersonSchemaId = !empty($passed[0]) ? (int)$passed[0] : null;

    if (empty($inetOrgPersonSchemaId)) {
      return null;
    }

    $row = $this->InetOrgPersonSchemas->get($inetOrgPersonSchemaId, contain: [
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
      $ldapSchema = $this->InetOrgPersonSchemas->LdapSchemas->get((int)$row->ldap_schema_id, contain: [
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
