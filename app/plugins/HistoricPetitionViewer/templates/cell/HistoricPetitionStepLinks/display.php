<?php
/**
 * Historic Petition Viewer Cell Display
 *
 * Renders historic petition metadata and attributes for a given petition.
 */

declare(strict_types = 1);

// Expecting:
// - $vv_obj (Petition entity)
// - $vv_historic_petition_metadata_records (ResultSet|array of entities)
// - $vv_historic_petition_attributes (ResultSet|array of entities)

use Cake\Utility\Hash;

if (empty($vv_obj) || $vv_obj->id === null) {
  echo __d('error', 'notfound', 'Historic Petition');
  return;
}

// Normalize collections
$metaRows = $vv_historic_petition_metadata_records ?? [];
$attrRows = $vv_historic_petition_attributes ?? [];

// Helper: render a KV list from an entity/array, excluding technical fields
$excludeMetaKeys = [
  'id', 'petition_id',
  'historic_petition_metadata_id', 'revision', 'deleted',
  'actor_identifier', 'created', 'modified'
];

// Order token-like fields first for readability if present
$preferredMetaOrder = [
  'approver_comment',
  'return_url',
  'token', 'petitioner_token', 'enrollee_token',
  'enrollee_org_identity_id', 'archived_org_identity_id', 'enrollee_person_role_id',
  'sponsor_person_id', 'approver_person_id',
  'co_invite_id', 'vetting_request_id',
];

function renderMetaKeyValue(string $label, mixed $value): void {
  if ($value === null || $value === '') {
    return;
  }
  ?>
  <li class="petition-key-value">
    <div class="petition-attr-label"><?= h($label) ?></div>
    <div class="petition-attr-value"><?= h((string)$value) ?></div>
  </li>
  <?php
}

?>
<div class="historic-petition-view">
  <h3><?= h(__('Historic Petition')) ?> #<?= h((string)$vv_obj->id) ?></h3>

  <section class="historic-petition-metadata">
    <h4><?= h(__('Metadata')) ?></h4>

    <?php if (!empty($metaRows)): ?>
      <?php foreach ($metaRows as $meta): ?>
        <?php
        $metaArr = is_object($meta) && method_exists($meta, 'toArray') ? $meta->toArray() : (array)$meta;

        // Build ordered list of keys: preferred first, then any remaining
        $keys = array_values(array_diff(array_keys($metaArr), $excludeMetaKeys));
        $ordered = array_values(array_unique(array_merge($preferredMetaOrder, $keys)));
        ?>
        <ul class="petition-metadata-list">
          <?php foreach ($ordered as $k): ?>
            <?php if (in_array($k, $excludeMetaKeys, true)) continue; ?>
            <?php renderMetaKeyValue($k, $metaArr[$k] ?? null); ?>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
    <?php else: ?>
      <p class="empty-hint"><?= h(__('No historic metadata recorded for this petition.')) ?></p>
    <?php endif; ?>
  </section>

  <section class="historic-petition-attributes">
    <h4><?= h(__('Attributes')) ?></h4>

    <?php if (!empty($attrRows)): ?>
      <ul class="petition-attributes-list">
        <?php foreach ($attrRows as $row): ?>
          <?php
          $attr = is_object($row) ? ($row->attribute ?? null) : ($row['attribute'] ?? null);
          $value = is_object($row) ? ($row->value ?? null) : ($row['value'] ?? null);
          ?>
          <?php if ($attr === null) continue; ?>
          <li class="petition-key-value">
            <div class="petition-attr-label"><?= h((string)$attr) ?></div>
            <div class="petition-attr-value"><?= h((string)($value ?? '')) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="empty-hint"><?= h(__('No historic attributes recorded for this petition.')) ?></p>
    <?php endif; ?>
  </section>
</div>
