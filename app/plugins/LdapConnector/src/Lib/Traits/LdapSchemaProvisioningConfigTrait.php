<?php
/**
 * COmanage Registry LdapSchema Provisioning Config Trait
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

use App\Lib\Enum\SuspendableStatusEnum;
use App\Model\Entity\ProvisioningTarget;
use Cake\ORM\TableRegistry;

trait LdapSchemaProvisioningConfigTrait
{
  /**
   * Resolve the active LdapSchemas row for a schema plugin model and load its attribute config
   * for a specific objectclass.
   *
   * @param ProvisioningTarget $provisioningTarget
   * @param string $schemaPluginModel Eg "LdapConnector.EduMemberSchemas"
   * @param string $objectclass Eg "eduMember"
   * @return array{ldapSchemaId:int|null,cfgByAttr:array<string,array<string,mixed>>}
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function resolveSchemaAttributeConfigForProvisioningTarget(
    ProvisioningTarget $provisioningTarget,
    string $schemaPluginModel,
    string $objectclass
  ): array {
    $ret = [
      'ldapSchemaId' => null,
      'cfgByAttr' => [],
    ];

    $ldapProvisionerId = $this->resolveLdapProvisionerIdForProvisioningTarget($provisioningTarget);
    if (empty($ldapProvisionerId)) {
      return $ret;
    }

    $ldapSchemaId = $this->resolveActiveLdapSchemaId(
      ldapProvisionerId: $ldapProvisionerId,
      schemaPluginModel: $schemaPluginModel
    );

    if (empty($ldapSchemaId)) {
      return $ret;
    }

    $ret['ldapSchemaId'] = $ldapSchemaId;
    $ret['cfgByAttr'] = $this->loadLdapSchemaAttributeConfigByAttr(
      ldapSchemaId: $ldapSchemaId,
      objectclass: $objectclass
    );

    return $ret;
  }

  /**
   * Resolve ldap_provisioners.id for the given ProvisioningTarget.
   *
   * @param ProvisioningTarget $provisioningTarget Provisioning target entity
   * @return int|null LdapProvisioners.id or null if not found / invalid
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function resolveLdapProvisionerIdForProvisioningTarget(
    ProvisioningTarget $provisioningTarget
  ): ?int {
    $provisioningTargetId = (int)($provisioningTarget->id ?? 0);
    if ($provisioningTargetId < 1) {
      return null;
    }

    $LdapProvisioners = TableRegistry::getTableLocator()->get('LdapConnector.LdapProvisioners');

    $ldapProvisioner = $LdapProvisioners->find()
      ->select(['id'])
      ->where(['LdapProvisioners.provisioning_target_id' => $provisioningTargetId])
      ->orderBy(['LdapProvisioners.id' => 'ASC'])
      ->first();

    if (empty($ldapProvisioner) || empty($ldapProvisioner->id)) {
      return null;
    }

    return (int)$ldapProvisioner->id;
  }

  /**
   * Resolve the active ldap_schemas.id for a given ldap_provisioner_id and schema plugin model.
   *
   * @param int $ldapProvisionerId LdapProvisioners.id
   * @param string $schemaPluginModel Eg "LdapConnector.EduMemberSchemas"
   * @return int|null LdapSchemas.id or null if no active row exists
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function resolveActiveLdapSchemaId(int $ldapProvisionerId, string $schemaPluginModel): ?int
  {
    if ($ldapProvisionerId < 1 || $schemaPluginModel === '') {
      return null;
    }

    $LdapSchemas = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemas');

    $schema = $LdapSchemas->find()
      ->select(['id'])
      ->where([
        'LdapSchemas.ldap_provisioner_id' => $ldapProvisionerId,
        'LdapSchemas.plugin'             => $schemaPluginModel,
        'LdapSchemas.status'             => SuspendableStatusEnum::Active,
      ])
      ->orderBy(['LdapSchemas.id' => 'ASC'])
      ->first();

    if (empty($schema) || empty($schema->id)) {
      return null;
    }

    return (int)$schema->id;
  }

  /**
   * Load ldap_schema_attributes rows for a given ldap_schema_id and objectclass,
   * re-keyed by attribute name.
   *
   * Example (objectclass = "groupOfNames"):
   *
   * If ldap_schema_attributes contains rows with (at minimum) these columns:
   *   id, ldap_schema_id, objectclass, attribute, required, multiple, export, ordr, type_id, use_org_value
   *
   * For example, rows:
   * - (id=101, ldap_schema_id=10, objectclass="groupOfNames", attribute="cn",          required=1, multiple=0, export=1, ordr=1, type_id=null, use_org_value=0)
   * - (id=102, ldap_schema_id=10, objectclass="groupOfNames", attribute="member",      required=1, multiple=1, export=1, ordr=2, type_id=null, use_org_value=0)
   * - (id=103, ldap_schema_id=10, objectclass="groupOfNames", attribute="owner",       required=0, multiple=1, export=0, ordr=3, type_id=null, use_org_value=0)
   * - (id=104, ldap_schema_id=10, objectclass="groupOfNames", attribute="description", required=0, multiple=0, export=1, ordr=4, type_id=null, use_org_value=0)
   *
   * Will be returned as an array keyed by attribute name, where each value is the
   * underlying row array:
   *
   * [
   *   'cn' => [
   *     'id' => 101,
   *     'ldap_schema_id' => 10,
   *     'objectclass' => 'groupOfNames',
   *     'attribute' => 'cn',
   *     'required' => true,
   *     'multiple' => false,
   *     'export' => true,
   *     'ordr' => 1,
   *     'type_id' => null,
   *     'use_org_value' => false,
   *   ],
   *   'member' => [
   *     'id' => 102,
   *     'ldap_schema_id' => 10,
   *     'objectclass' => 'groupOfNames',
   *     'attribute' => 'member',
   *     'required' => true,
   *     'multiple' => true,
   *     'export' => true,
   *     'ordr' => 2,
   *     'type_id' => null,
   *     'use_org_value' => false,
   *   ],
   *   'owner' => [
   *     'id' => 103,
   *     'ldap_schema_id' => 10,
   *     'objectclass' => 'groupOfNames',
   *     'attribute' => 'owner',
   *     'required' => false,
   *     'multiple' => true,
   *     'export' => false,
   *     'ordr' => 3,
   *     'type_id' => null,
   *     'use_org_value' => false,
   *   ],
   *   'description' => [
   *     'id' => 104,
   *     'ldap_schema_id' => 10,
   *     'objectclass' => 'groupOfNames',
   *     'attribute' => 'description',
   *     'required' => false,
   *     'multiple' => false,
   *     'export' => true,
   *     'ordr' => 4,
   *     'type_id' => null,
   *     'use_org_value' => false,
   *   ],
   * ]
   *
   * @param int $ldapSchemaId LdapSchemas.id
   * @param string $objectclass Eg "eduMember"
   * @return array<string,array<string,mixed>> Attribute config keyed by attribute name
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function loadLdapSchemaAttributeConfigByAttr(int $ldapSchemaId, string $objectclass): array
  {
    if ($ldapSchemaId < 1 || $objectclass === '') {
      return [];
    }

    $LdapSchemaAttributes = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemaAttributes');

    $rows = $LdapSchemaAttributes->find()
      ->where([
        'LdapSchemaAttributes.ldap_schema_id' => $ldapSchemaId,
        'LdapSchemaAttributes.objectclass'    => $objectclass,
      ])
      ->enableHydration(false)
      ->all()
      ->toArray();

    $cfgByAttr = [];
    foreach ($rows as $r) {
      if (!empty($r['attribute'])) {
        $cfgByAttr[(string)$r['attribute']] = $r;
      }
    }

    return $cfgByAttr;
  }

  /**
   * Standard "enabled attribute" check (required OR export).
   *
   * @param array<string,mixed>|null $cfg
   * @return bool
   * @since COmanage Registry v5.3.0
   */
  protected function ldapSchemaAttributeEnabled(?array $cfg): bool
  {
    if (empty($cfg)) {
      return false;
    }

    return !empty($cfg['required']) || !empty($cfg['export']);
  }
}
