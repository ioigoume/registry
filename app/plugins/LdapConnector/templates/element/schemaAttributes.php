<?php
/**
 * COmanage Registry Generic LDAP Schema Attributes Element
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
 *
 * Expects:
 * - $attributes               array of LdapSchemaAttribute entities (or arrays)
 * - $objectclass              string objectclass name (eg: 'person')
 * - $fieldPrefix              string form prefix (default: 'LdapSchemaAttributes')
 * - $typeOptionsByAttribute   (optional) array attrName => optionsArray (type_id => display_name)
 * - $groupings                (optional) array groupingKey => [
 *                               'label'   => string,
 *                               'options' => optionsArray (type_id => display_name),
 *                               'members' => string[],
 *                               'dataKey' => string (posted key under LdapSchemaGroupings)
 *                             ]
 * - $groupingSelections       (optional) array groupingKey => selected type_id|null
 */

declare(strict_types=1);

$this->Html->css('/ldap-connector/css/ldap-connector.css', ['block' => true]);

$attributes  = $attributes ?? [];
$objectclass = $objectclass ?? '';
$fieldPrefix = $fieldPrefix ?? 'LdapSchemaAttributes';

$typeOptionsByAttribute = $typeOptionsByAttribute ?? [];
if (!is_array($typeOptionsByAttribute)) {
  $typeOptionsByAttribute = [];
}

$groupings = $groupings ?? [];
if (!is_array($groupings)) {
  $groupings = [];
}

$groupingSelections = $groupingSelections ?? [];
if (!is_array($groupingSelections)) {
  $groupingSelections = [];
}

if (empty($objectclass)) {
  return;
}

// Build lookup attr => grouping key for quick membership tests
$attrToGroupingKey = [];
foreach ($groupings as $gkey => $gcfg) {
  $members = (array)($gcfg['members'] ?? []);
  foreach ($members as $m) {
    if (is_string($m) && $m !== '') {
      $attrToGroupingKey[$m] = (string)$gkey;
    }
  }
}

// Track which grouping selector has been rendered
$renderedGroupingSelector = [];
foreach ($groupings as $gkey => $gcfg) {
  $renderedGroupingSelector[(string)$gkey] = false;
}

// Buffer grouped attribute "subfields" so they render inside ONE grouped <li>
$groupedRows = [];
foreach ($groupings as $gkey => $gcfg) {
  $groupedRows[(string)$gkey] = '';
}

// Buffer grouping selector html separately so it renders once, inside the grouped row
$groupedSelectors = [];
foreach ($groupings as $gkey => $gcfg) {
  $groupedSelectors[(string)$gkey] = '';
}

// Buffer ungrouped rows (these remain <li> rows)
$ungroupedRows = '';
?>

<div class="ldap-schema-attributes" data-objectclass="<?= h($objectclass) ?>">
  <?php if (empty($attributes)): ?>
      <p class="note"><?= __d('information', 'global.title.none') ?></p>
  <?php else: ?>

      <ul class="fields form-list ldap-schema-attributes-list">
        <?php foreach (array_values($attributes) as $i => $a): ?>
          <?php
          // Support entity or array access
          $id        = is_object($a) ? ($a->id ?? null) : ($a['id'] ?? null);
          $attr      = is_object($a) ? ($a->attribute ?? '') : ($a['attribute'] ?? '');
          $required  = is_object($a) ? (!empty($a->required)) : (!empty($a['required']));
          $export    = is_object($a) ? (!empty($a->export)) : (!empty($a['export']));
          $typeId    = is_object($a) ? ($a->type_id ?? null) : ($a['type_id'] ?? null);

          if (!is_string($attr) || $attr === '') {
            continue;
          }

          // Force required attributes to appear enabled
          if ($required) {
            $export = true;
          }

          // Field paths that Standard/Cake will post as an array
          $idField     = "{$fieldPrefix}.{$i}.id";
          $exportField = "{$fieldPrefix}.{$i}.export";
          $typeIdField = "{$fieldPrefix}.{$i}.type_id";

          // Generate a stable, unique id so <label for="..."> works for accessibility
          $safeOc = preg_replace('/[^a-zA-Z0-9\-_]/', '-', (string)$objectclass);
          $safeId = preg_replace('/[^a-zA-Z0-9\-_]/', '-', (string)$id);
          $checkboxId = "ldap-schema-attr-{$safeOc}-{$safeId}";

          // Is this attribute part of a grouping?
          $gkeyForAttr = $attrToGroupingKey[$attr] ?? null;

          // Should we render a per-attribute type selector?
          $typeOptions = null;
          if (array_key_exists($attr, $typeOptionsByAttribute)) {
            $typeOptions = is_array($typeOptionsByAttribute[$attr]) ? $typeOptionsByAttribute[$attr] : [];
          }

          // If this attribute is the first member of its grouping encountered, render the grouping selector once
          if (!empty($gkeyForAttr)
            && isset($groupings[$gkeyForAttr])
            && empty($renderedGroupingSelector[$gkeyForAttr])) {

            $renderedGroupingSelector[$gkeyForAttr] = true;

            $gcfg = $groupings[$gkeyForAttr];
            $groupedSelectors[$gkeyForAttr] = $this->element('LdapConnector.schemaAttributes/groupingSelector', [
              'gkeyForAttr'         => (string)$gkeyForAttr,
              'gcfg'                => $gcfg,
              'groupingSelections'  => $groupingSelections,
            ]);
          }

          // Grouped members render as subfields (no <li> borders per member)
          if (!empty($gkeyForAttr) && array_key_exists($gkeyForAttr, $groupedRows)) {
            $groupedRows[$gkeyForAttr] .= $this->element('LdapConnector.schemaAttributes/attributeRow', [
              'idField'     => $idField,
              'exportField' => $exportField,
              'typeIdField' => $typeIdField,
              'id'          => $id,
              'attr'        => $attr,
              'required'    => (bool)$required,
              'export'      => (bool)$export,
              'typeId'      => $typeId,
              'typeOptions' => $typeOptions,
              'checkboxId'  => $checkboxId,
              'renderMode'  => 'subfield',
          'objectclass' => $objectclass,
            ]);
          } else {
            $ungroupedRows .= $this->element('LdapConnector.schemaAttributes/attributeRow', [
              'idField'     => $idField,
              'exportField' => $exportField,
              'typeIdField' => $typeIdField,
              'id'          => $id,
              'attr'        => $attr,
              'required'    => (bool)$required,
              'export'      => (bool)$export,
              'typeId'      => $typeId,
              'typeOptions' => $typeOptions,
              'checkboxId'  => $checkboxId,
              'renderMode'  => 'li',
          'objectclass' => $objectclass,
            ]);
          }
          ?>
        <?php endforeach; ?>

        <?= $ungroupedRows ?>

        <?php
        // Render grouped blocks as ONE <li> each, with selector + subfields inside
        foreach ($groupings as $gkey => $gcfg) {
          $gkey = (string)$gkey;

          $membersHtml  = $groupedRows[$gkey] ?? '';
          $selectorHtml = $groupedSelectors[$gkey] ?? '';

          if ($membersHtml === '' && $selectorHtml === '') {
            continue;
          }

          $label = (string)($gcfg['label'] ?? $gkey);
          $liKey = preg_replace('/[^a-zA-Z0-9\-_]/', '-', $gkey);
          ?>
            <li class="fields-<?= h($liKey) ?>">
                <div class="field">
                    <div class="field-name">
                        <div class="field-title">
                          <?= h($label) ?>
                        </div>
                    </div>
                    <div class="field-info">
                      <?= $selectorHtml ?>
                      <?= $membersHtml ?>
                    </div>
                </div>
            </li>
          <?php
        }
        ?>
      </ul>

  <?php endif; ?>
</div>
