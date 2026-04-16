<?php
/**
 * Attribute row element for schemaAttributes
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
 * @since         COmanage Registry v5.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 *
 * Expects:
 * - $idField, $exportField, $typeIdField string
 * - $useOrgValueField string (optional; required if $allowOrgValue true)
 * - $allowOrgValue bool (optional)
 * - $useOrgValue bool (optional)
 * - $id mixed
 * - $attr string
 * - $required bool
 * - $export bool
 * - $typeId mixed
 * - $typeOptions array|null  (null => don't render selector)
 * - $checkboxId string
 * - $description string
 * - $renderMode string 'li'|'subfield' (default 'li')
 * - $objectclass string (required for namespaced i18n key)
 */

declare(strict_types=1);

use Cake\Utility\Inflector;

$idField     = $idField ?? '';
$exportField = $exportField ?? '';
$typeIdField = $typeIdField ?? '';
$useOrgValueField = $useOrgValueField ?? '';

$attr        = $attr ?? '';
$required    = $required ?? false;
$export      = $export ?? false;

$typeId      = $typeId ?? null;
$typeOptions = $typeOptions ?? null;

$allowOrgValue = $allowOrgValue ?? false;
$useOrgValue   = $useOrgValue ?? false;

$checkboxId  = $checkboxId ?? '';
$renderMode  = (string)($renderMode ?? 'li');

$objectclass = trim((string)($objectclass ?? ''));

$liKey = preg_replace('/[^a-zA-Z0-9\-_]/', '-', $attr);
$descId = $checkboxId !== '' ? ($checkboxId . '-desc') : ('schema-attr-desc-' . $liKey);

// Prefer translation with objectclass namespace ONLY:
//   field.LdapConnector.{objectclass}.{attr}
// If missing, fall back to humanized attribute.
$title = '';
$desc  = '';
if ($objectclass !== '') {
  $msgid = 'field.LdapConnector.' . $objectclass . '.' . $attr;
  $title = __d('ldap_connector', $msgid);
  if ($title === $msgid) {
    $title = '';
  }

  $descMsgid = $msgid . '.desc';
  $desc = __d('ldap_connector', $descMsgid);
  if ($desc === $descMsgid) {
    $desc = '';
  }
}

if ($title === '') {
  $title = Inflector::humanize(Inflector::underscore($attr));
  if (mb_strlen($title) === 2) {
    $title = mb_strtoupper($title);
  }
}

// Normalize $typeOptions: null means "don't render", array means "render"
if ($typeOptions !== null) {
  $typeOptions = is_array($typeOptions) ? $typeOptions : [];
}

// Stable id for the type select (used only if type selector is rendered)
$safeOc = preg_replace('/[^a-zA-Z0-9\-_]/', '-', ($objectclass !== '' ? $objectclass : 'oc'));
$safeAttr = preg_replace('/[^a-zA-Z0-9\-_]/', '-', (string)$attr);
$typeSelectId = "ldap-schema-attr-{$safeOc}-{$safeAttr}-type_id";

// Render the "field-info" inner controls once, then wrap depending on renderMode
ob_start();
?>

<?= $this->Form->hidden($idField, ['value' => $id ?? null]) ?>

<?php
// Ensure a value is posted even when unchecked.
// If required (disabled), checkbox won't submit, so force export=1.
if ($required) {
  echo $this->Form->hidden($exportField, ['value' => 1]);
} else {
  echo $this->Form->hidden($exportField, ['value' => 0]);
}
?>

<div class="input checkbox">
    <label for="<?= h($checkboxId) ?>">
      <?= $this->Form->checkbox($exportField, [
        'id'       => $checkboxId,
        'class'    => 'form-check-input',
        'checked'  => $export,
        'disabled' => $required,
        'value'    => 1,
        'aria-describedby' => (!empty($desc) ? $descId : null),
      ]) ?>
        <code><?= h($attr) ?></code>
        <?php if (!empty($desc)): ?>
          <span id="<?= h($descId) ?>">(<?= h($desc) ?>)</span>
        <?php endif; ?>
      <?php if ($renderMode === 'subfield'): ?>
          (<?= h($title) ?>)
      <?php endif; ?>
    </label>

<?php if ($typeOptions !== null && $typeIdField !== ''): ?>
  <?php $typeOptions = is_array($typeOptions) ? $typeOptions : []; ?>
    <div class="input select">
      <?= $this->Form->select($typeIdField, $typeOptions, [
        'id'         => $typeSelectId,
        'empty'      => __d('ldap_connector', 'types.all'),
        'value'      => $typeId ?? null,
        'class'      => 'form-select',
        'aria-label' => __d('ldap_connector', 'schema.type_for', [$attr]),
        'aria-describedby' => (!empty($desc) ? $descId : null),
      ]) ?>
    </div>
  <?php endif; ?>
</div>

<?php if (!empty($allowOrgValue) && $useOrgValueField !== ''): ?>
  <?= $this->element('LdapConnector.schemaAttributes/attributeControls', [
    'attr'            => $attr,
    'objectclass'     => $objectclass,
    'useOrgValueField'=> $useOrgValueField,
    'useOrgValue'     => $useOrgValue,
  ]) ?>
<?php endif; ?>

<?php
$infoHtml = (string)ob_get_clean();

if ($renderMode === 'subfield'):
  ?>
    <div class="subfield subfield-cols d-block">
        <div class="field-col">
          <?= $infoHtml ?>
        </div>
    </div>
  <?php
  return;
endif;
?>

<li class="fields-<?= h($liKey) ?>">
    <div class="field">
        <div class="field-name">
            <div class="field-title">
              <?= h($title) ?>
              <?php
              if ($required) {
                print $this->element('form/requiredSpan', [], [
                  'cache' => '_html_elements',
                ]);
              }
              ?>
            </div>
          <?php /* no field-desc */ ?>
        </div>

        <div class="field-info">
          <?= $infoHtml ?>
        </div>
    </div>
</li>
