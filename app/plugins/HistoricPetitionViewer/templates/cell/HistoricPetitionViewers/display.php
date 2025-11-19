<?php
declare(strict_types=1);

// Inputs (backward-compatible)
$metaRows = $vv_historic_petition_metadata_records ?? [];
$attrRows = $vv_historic_petition_attributes ?? [];
$entityId = (isset($vv_obj) && is_object($vv_obj) && isset($vv_obj->id)) ? (string)$vv_obj->id : null;

if ($entityId === null) {
  echo __d('error', 'notfound', 'Historic Petition');
  return;
}

// Helpers
$toArr = static function ($row): array {
  if (is_array($row)) return $row;
  if (is_object($row)) return method_exists($row, 'toArray') ? (array)$row->toArray() : (array)$row;
  return [];
};

$prettify = static function (string $label): string {
  // petition_meta_hist_rec_id -> Petition Meta Hist Rec Id
  $label = str_replace(['_', '-'], ' ', strtolower($label));
  $label = preg_replace('/\s+/', ' ', trim($label));
  return ucwords($label);
};

// Do not alter font coloring; keep defaults
// Each row: label 1/3, value 2/3; both left-aligned; 1em padding inside each cell.
$renderLi = static function (string $label, $value) {
  if ($value === null || $value === '') return;
  $out = is_scalar($value) ? (string)$value : json_encode($value);
  ?>
    <li class="list-group-item petition-key-value py-0 px-0">
        <div class="row g-0">
            <div class="col-12 col-md-4 petition-attr-label text-start" style="padding:1em;">
              <?= h($label) ?>
            </div>
            <div class="col-12 col-md-8 petition-attr-value text-start text-break" style="padding:1em;">
              <?= h($out) ?>
            </div>
        </div>
    </li>
  <?php
};

// Exclusions and preferred ordering (customize if needed)
$excludeMetaKeys = [
  'id', 'petition_id',
  'historic_petition_metadata_id', 'historic_petition_attribute_id',
  'revision', 'deleted', 'actor_identifier', 'created', 'modified'
];
$preferredMetaOrder = [
  'approver_comment',
  'return_url',
  'token', 'petitioner_token', 'enrollee_token',
  'enrollee_org_identity_id', 'archived_org_identity_id', 'enrollee_person_role_id',
  'sponsor_person_id', 'approver_person_id',
  'co_invite_id', 'vetting_request_id',
  'enrollment_flow_id', 'historic_petition_viewer_id',
];

// Unique IDs for tabs (in case multiple cells on the page)
$tabIdBase = 'hpv-' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $entityId ?? uniqid());
$metaTabId = $tabIdBase . '-meta';
$attrTabId = $tabIdBase . '-attrs';
?>
<div class="historic-petition-view">
    <h3 class="mb-3"><?= h(__('Historic Petition')) ?> #<?= h($entityId) ?></h3>

    <ul class="nav nav-tabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="<?= h($metaTabId) ?>-tab"
                    data-bs-toggle="tab"
                    data-bs-target="#<?= h($metaTabId) ?>"
                    type="button" role="tab"
                    aria-controls="<?= h($metaTabId) ?>" aria-selected="true">
                <strong><?= h(__('Metadata')) ?></strong>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="<?= h($attrTabId) ?>-tab"
                    data-bs-toggle="tab"
                    data-bs-target="#<?= h($attrTabId) ?>"
                    type="button" role="tab"
                    aria-controls="<?= h($attrTabId) ?>" aria-selected="false">
                <strong><?= h(__('Attributes')) ?></strong>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Metadata Pane -->
        <div class="tab-pane fade show active" id="<?= h($metaTabId) ?>" role="tabpanel" aria-labelledby="<?= h($metaTabId) ?>-tab">
          <?php if (!empty($metaRows)): ?>
            <?php foreach ($metaRows as $meta): ?>
              <?php
              $arr = $toArr($meta);
              $keys = array_values(array_diff(array_keys($arr), $excludeMetaKeys));
              $ordered = array_values(array_unique(array_merge($preferredMetaOrder, $keys)));
              ?>
                  <ul class="list-group petition-metadata-list">
                    <?php foreach ($ordered as $k): ?>
                      <?php if (in_array($k, $excludeMetaKeys, true)) continue; ?>
                      <?php $renderLi($prettify($k), $arr[$k] ?? null); ?>
                    <?php endforeach; ?>
                  </ul>
            <?php endforeach; ?>
          <?php else: ?>
              <p class="empty-hint mb-0"><?= h(__('No historic metadata recorded for this petition.')) ?></p>
          <?php endif; ?>
        </div>

        <!-- Attributes Pane -->
        <div class="tab-pane fade" id="<?= h($attrTabId) ?>" role="tabpanel" aria-labelledby="<?= h($attrTabId) ?>-tab">
          <?php if (!empty($attrRows)): ?>
              <ul class="list-group petition-attributes-list">
                <?php foreach ($attrRows as $row): ?>
                  <?php
                  $a = $toArr($row);
                  $label = $a['attribute'] ?? null;
                  $value = $a['value'] ?? null;
                  if ($label === null) continue;
                  $renderLi($prettify((string)$label), $value);
                  ?>
                <?php endforeach; ?>
              </ul>
          <?php else: ?>
              <p class="empty-hint mb-0"><?= h(__('No historic attributes recorded for this petition.')) ?></p>
          <?php endif; ?>
        </div>
    </div>
</div>
