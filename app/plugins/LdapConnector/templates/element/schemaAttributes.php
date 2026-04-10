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
 * - $attributes   array of LdapSchemaAttribute entities (or arrays)
 * - $objectclass  string objectclass name (eg: 'person')
 * - $fieldPrefix  string form prefix (default: 'LdapSchemaAttributes')
 */

declare(strict_types=1);

$attributes  = $attributes ?? [];
$objectclass = $objectclass ?? '';
$fieldPrefix = $fieldPrefix ?? 'LdapSchemaAttributes';

if (empty($objectclass)) {
  return;
}
?>

<div class="ldap-schema-attributes" data-objectclass="<?= h($objectclass) ?>">
  <?php if (empty($attributes)): ?>
    <p class="note"><?= __d('information', 'global.title.none') ?></p>
  <?php else: ?>
    <?php foreach (array_values($attributes) as $i => $a): ?>
      <?php
      // Support entity or array access
      $id        = is_object($a) ? ($a->id ?? null) : ($a['id'] ?? null);
      $attr      = is_object($a) ? ($a->attribute ?? '') : ($a['attribute'] ?? '');
      $required  = is_object($a) ? (!empty($a->required)) : (!empty($a['required']));
      $export    = is_object($a) ? (!empty($a->export)) : (!empty($a['export']));

      // Force required attributes to appear enabled
      if ($required) {
        $export = true;
      }

      // Field paths that Standard/Cake will post as an array
      $idField     = "{$fieldPrefix}.{$i}.id";
      $exportField = "{$fieldPrefix}.{$i}.export";

      // Generate a stable, unique id so <label for="..."> works for accessibility
      $safeOc = preg_replace('/[^a-zA-Z0-9\-_]/', '-', $objectclass);
      $safeId = preg_replace('/[^a-zA-Z0-9\-_]/', '-', (string)$id);
      $checkboxId = "ldap-schema-attr-{$safeOc}-{$safeId}";
      ?>

      <?= $this->Form->hidden($idField, ['value' => $id]) ?>

      <?php
      // If disabled, checkbox won't submit; include a hidden export=1 for required fields
      if ($required) {
        echo $this->Form->hidden($exportField, ['value' => 1]);
      }
      ?>

      <div class="form-check mb-1">
        <?= $this->Form->checkbox($exportField, [
          'id'       => $checkboxId,
          'class'    => 'form-check-input',
          'checked'  => $export,
          'disabled' => $required,
          'value'    => 1
        ]) ?>

        <label class="form-check-label" for="<?= h($checkboxId) ?>">
          <code><?= h($attr) ?></code>
          <?php if ($required): ?>
            (<?= __d('field', 'required') ?>)
          <?php endif; ?>
        </label>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
