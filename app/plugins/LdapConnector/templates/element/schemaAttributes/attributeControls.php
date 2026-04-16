<?php
/**
 * Attribute controls element for schemaAttributes (external identity source toggle)
 *
 * IMPORTANT:
 * - This element is ONLY for the standalone control (use_org_value).
 * - The caller (attributeRow) must decide whether to include this element.
 *   Do NOT put an if-condition in here to decide whether it should render.
 *
 * Expects:
 * - $attr string (LDAP attribute, eg eduPersonPrincipalName)
 * - $objectclass string (eg eduPerson)
 * - $useOrgValueField string
 * - $useOrgValue bool
 */

declare(strict_types=1);

$attr = (string)($attr ?? '');
$objectclass = trim((string)($objectclass ?? ''));

$useOrgValueField = (string)($useOrgValueField ?? '');
$useOrgValue = $useOrgValue ?? false;

if ($attr === '' || $objectclass === '' || $useOrgValueField === '') {
  return;
}

// Translation pattern per your convention:
// field.LdapConnector.{objectclass}.{attr}.use_org_value
// field.LdapConnector.{objectclass}.{attr}.use_org_value.desc
$useOrgValueMsgid = 'field.LdapConnector.' . $objectclass . '.use_org_value';
$useOrgValueLabel = __d('ldap_connector', $useOrgValueMsgid);
if ($useOrgValueLabel === $useOrgValueMsgid) {
  $useOrgValueLabel = 'Use value from External Identity Source';
}

$useOrgValueDescMsgid = $useOrgValueMsgid . '.desc';
$useOrgValueDesc = __d('ldap_connector', $useOrgValueDescMsgid);
if ($useOrgValueDesc === $useOrgValueDescMsgid) {
  $useOrgValueDesc = '';
}

// Stable ids for accessibility
$safeOc = preg_replace('/[^a-zA-Z0-9\-_]/', '-', $objectclass);
$safeAttr = preg_replace('/[^a-zA-Z0-9\-_]/', '-', $attr);

$useOrgValueId = "ldap-schema-attr-{$safeOc}-{$safeAttr}-use_org_value";
$useOrgValueDescId = ($useOrgValueDesc !== '' ? ($useOrgValueId . '-desc') : null);
?>

<div class="nested mt-2 ms-3">
  <?php if ($useOrgValueDesc !== ''): ?>
      <div class="descr" id="<?= h($useOrgValueDescId) ?>">
          <span class="material-symbols-outlined" aria-hidden="true">info</span>
          <?= h($useOrgValueDesc) ?>
      </div>
  <?php endif; ?>

  <?= $this->Form->hidden($useOrgValueField, ['value' => 0]) ?>

    <div class="input checkbox mt-1">
        <label class="form-check-label" for="<?= h($useOrgValueId) ?>">
          <?= $this->Form->checkbox($useOrgValueField, [
            'id'      => $useOrgValueId,
            'value'   => 1,
            'checked' => $useOrgValue,
            'class'   => 'form-check-input',
            'aria-describedby' => $useOrgValueDescId,
          ]) ?>
          <?= h($useOrgValueLabel) ?>
        </label>
    </div>
</div>
