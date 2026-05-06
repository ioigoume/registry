<?php
/**
 * COmanage Registry LDAP Schemas Controller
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

use App\Controller\StandardPluggableController;
use Cake\Event\EventInterface;
use Cake\Http\Response;

class LdapSchemasController extends StandardPluggableController {

  protected array $paginate = [
    'order' => [
      'LdapSchemas.description' => 'asc'
    ]
  ];

  /**
   * Perform controller initialization.
   *
   * Configures breadcrumb behavior for query-context primary links.
   *
   * @return void
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function initialize(): void
  {
    parent::initialize();

    // Build breadcrumb chain from query context: ?ldap_provisioner_id=...
    $this->Breadcrumb->configureQueryPrimaryLinks([
      'index' => ['ldap_provisioner_id']
    ]);
  }

  /**
   * Callback run prior to the request render.
   *
   * Sets breadcrumb parent to the owning LdapProvisioner (via primary link ldap_provisioner_id).
   *
   * @param EventInterface $event Cake Event
   * @return Response|void|null
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function beforeRender(EventInterface $event) {
    $link = $this->getPrimaryLink(true);

    if(!empty($link->value)) {
      $this->set('vv_bc_parent_obj', $this->LdapSchemas->LdapProvisioners->get($link->value));
      $this->set('vv_bc_parent_displayfield', $this->LdapSchemas->LdapProvisioners->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->LdapSchemas->LdapProvisioners->getPrimaryKey());
    }

    return parent::beforeRender($event);
  }

  /**
   * Calculate the CO ID for the current request context.
   *
   * For /ldap-connector/ldap-schemas/configure/:id, derive CO via:
   * LdapSchemas(id) -> LdapProvisioners -> ProvisioningTargets -> co_id
   *
   * @return int|null CO ID if it can be determined, else null
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function calculateRequestedCOID(): ?int
  {
    $action = (string)$this->request->getParam('action');

    // We only implement what we need right now. Other actions can fall back to default behavior.
    if ($action !== 'configure') {
      return null;
    }

    $passed = (array)$this->request->getParam('pass');
    $ldapSchemaId = !empty($passed[0]) ? (int)$passed[0] : null;

    if (empty($ldapSchemaId)) {
      return null;
    }

    // LdapSchemas belongsTo LdapProvisioners; LdapProvisioners belongsTo ProvisioningTargets
    $ldapSchema = $this->LdapSchemas->get($ldapSchemaId, contain: [
      'LdapProvisioners' => [
        'ProvisioningTargets'
      ]
    ]);

    if (!empty($ldapSchema->ldap_provisioner)
      && !empty($ldapSchema->ldap_provisioner->provisioning_target)
      && !empty($ldapSchema->ldap_provisioner->provisioning_target->co_id)) {
      return (int)$ldapSchema->ldap_provisioner->provisioning_target->co_id;
    }

    // Fallback: if contain didn’t hydrate for some reason but FK is present
    if (!empty($ldapSchema->ldap_provisioner_id)) {
      $prov = $this->LdapSchemas->LdapProvisioners->get((int)$ldapSchema->ldap_provisioner_id, contain: [
        'ProvisioningTargets'
      ]);

      if (!empty($prov->provisioning_target) && !empty($prov->provisioning_target->co_id)) {
        return (int)$prov->provisioning_target->co_id;
      }
    }

    return null;
  }
}
