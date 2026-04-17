<?php
/**
 * COmanage Registry Schema Attribute Export Trait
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

namespace LdapConnector\Lib\Traits;

use Cake\ORM\TableRegistry;

trait SchemaAttributeExportTrait
{
  /**
   * Save posted export flags (and optional type_id / use_org_value) for LdapSchemaAttributes
   * belonging to the schema plugin row.
   *
   * @param string $id Schema plugin row ID (eg PersonSchemas.id)
   * @param string $fieldPrefix Request key containing attribute array (default: 'LdapSchemaAttributes')
   * @return void
   * @throws \Throwable
   */
  protected function persistSchemaAttributeExports(string $id, string $fieldPrefix = 'LdapSchemaAttributes'): void
  {
    $posted = (array)$this->request->getData($fieldPrefix);
    if (empty($posted)) {
      return;
    }

    $postedGroupings = (array)$this->request->getData('LdapSchemaGroupings');

    $table = $this->getCurrentTable();

    // Needs to exist on the schema table (provided by LdapObjectClassSchemaTrait)
    $oc = $table->ldapObjectClass();

    $schemaRow = $table->findById($id)->firstOrFail();

    $LdapSchemaAttributes = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemaAttributes');

    // Build attribute => groupingKey map from schema plugin definitions (if available)
    $attributeGroupingMap = [];
    if (method_exists($table, 'getAttributes')) {
      $defs = (array)$table->getAttributes();
      $ocDef = (array)($defs[$oc] ?? []);
      $attrDefs = (array)($ocDef['attributes'] ?? []);
      foreach ($attrDefs as $attrName => $attrCfg) {
        if (!empty($attrCfg['grouping'])) {
          $attributeGroupingMap[(string)$attrName] = (string)$attrCfg['grouping'];
        }
      }
    }

    // Track which attributes received an explicit per-attribute type_id in this POST
    $explicitTypeIds = [];

    foreach ($posted as $row) {
      $attrId = isset($row['id']) ? (int)$row['id'] : 0;
      if ($attrId <= 0) {
        continue;
      }

      $attr = $LdapSchemaAttributes->find()
        ->where([
          'LdapSchemaAttributes.id' => $attrId,
          'LdapSchemaAttributes.ldap_schema_id' => (int)$schemaRow->ldap_schema_id,
          'LdapSchemaAttributes.objectclass' => $oc,
        ])
        ->first();

      if (!$attr) {
        continue;
      }

      // --- export ---
      $export = !empty($row['export']) ? 1 : 0;

      // Enforce "required" always exported (server-side)
      if (!empty($attr->required)) {
        $export = 1;
      }

      $dirty = false;

      if ((int)$attr->export !== (int)$export) {
        $attr->export = (bool)$export;
        $dirty = true;
      }

      // --- type_id (nullable; empty => "All Types") ---
      if (array_key_exists('type_id', $row)) {
        $postedTypeId = $row['type_id'];

        if ($postedTypeId === '' || $postedTypeId === null) {
          $postedTypeId = null;
        } else {
          $postedTypeId = (int)$postedTypeId;
          if ($postedTypeId <= 0) {
            $postedTypeId = null;
          }
        }

        // Mark attribute as explicitly set (even if null), so grouping defaults won't override it.
        $explicitTypeIds[(string)$attr->attribute] = true;

        if (($attr->type_id ?? null) !== $postedTypeId) {
          $attr->type_id = $postedTypeId;
          $dirty = true;
        }
      }

      // --- use_org_value (nullable/optional; default false) ---
      if (array_key_exists('use_org_value', $row)) {
        $postedUseOrg = !empty($row['use_org_value']) ? 1 : 0;

        if ((int)($attr->use_org_value ?? 0) !== (int)$postedUseOrg) {
          $attr->use_org_value = (bool)$postedUseOrg;
          $dirty = true;
        }
      }

      if ($dirty) {
        $LdapSchemaAttributes->saveOrFail($attr, [
          'validate' => true,
          'checkRules' => true,
        ]);
      }
    }

    // Apply grouping-level type_id defaults (only to attributes in that grouping that
    // did not have an explicit per-attribute type_id posted).
    if (!empty($postedGroupings) && !empty($attributeGroupingMap)) {
      foreach ($postedGroupings as $groupKey => $gRow) {
        if (!is_array($gRow) || !array_key_exists('type_id', $gRow)) {
          continue;
        }

        $groupTypeId = $gRow['type_id'];
        if ($groupTypeId === '' || $groupTypeId === null) {
          $groupTypeId = null;
        } else {
          $groupTypeId = (int)$groupTypeId;
          if ($groupTypeId <= 0) {
            $groupTypeId = null;
          }
        }

        foreach ($attributeGroupingMap as $attrName => $attrGroupKey) {
          if ($attrGroupKey !== (string)$groupKey) {
            continue;
          }

          // Respect explicit per-attribute type selection
          if (!empty($explicitTypeIds[$attrName])) {
            continue;
          }

          $attr = $LdapSchemaAttributes->find()
            ->where([
              'LdapSchemaAttributes.ldap_schema_id' => (int)$schemaRow->ldap_schema_id,
              'LdapSchemaAttributes.objectclass' => $oc,
              'LdapSchemaAttributes.attribute' => $attrName,
            ])
            ->first();

          if (!$attr) {
            continue;
          }

          if (($attr->type_id ?? null) !== $groupTypeId) {
            $attr->type_id = $groupTypeId;

            $LdapSchemaAttributes->saveOrFail($attr, [
              'validate' => true,
              'checkRules' => true,
            ]);
          }
        }
      }
    }
  }
}
