<?php
/**
 * Grouping selector element for schemaAttributes
 *
 * NOTE: This is now a fragment intended to render INSIDE a grouped "field-info"
 * (not as its own <li>), so grouping renders as a single cohesive row.
 *
 * Expects:
 * - $gkeyForAttr        string grouping key
 * - $gcfg               array grouping config
 * - $groupingSelections array groupingKey => selected type_id|null
 */

declare(strict_types=1);

$gkeyForAttr = (string)($gkeyForAttr ?? '');
$gcfg = is_array($gcfg ?? null) ? $gcfg : [];
$groupingSelections = is_array($groupingSelections ?? null) ? $groupingSelections : [];

$dataKey   = (string)($gcfg['dataKey'] ?? $gkeyForAttr);
$gLabel    = (string)($gcfg['label'] ?? $gkeyForAttr);
$gOptions  = is_array($gcfg['options'] ?? null) ? $gcfg['options'] : [];
$selected  = $groupingSelections[$gkeyForAttr] ?? null;

$typesLabel = __d('ldap_connector', 'field.LdapConnector.' . $gkeyForAttr . '_type_id');

if ($gkeyForAttr === '') {
  return;
}
?>

<div class="input select">
  <label class="form-label" for="ldap-schema-grouping-<?= h($gkeyForAttr) ?>-type_id">
    <?= h($typesLabel) ?>:
  </label>

  <?= $this->Form->select("LdapSchemaGroupings.{$dataKey}.type_id", $gOptions, [
    'id'         => "ldap-schema-grouping-{$gkeyForAttr}-type_id",
    'empty'      => __d('ldap_connector', 'types.all'),
    'value'      => $selected,
    'class'      => 'form-select',
    'aria-label' => __d('ldap_connector', 'schema.type_for', [$gLabel]),
  ]) ?>
</div>
