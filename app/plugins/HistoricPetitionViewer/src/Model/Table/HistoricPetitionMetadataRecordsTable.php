<?php
/**
 * COmanage Registry Approval Collectors Table Table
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

namespace HistoricPetitionViewer\Model\Table;

use App\Lib\Enum\TableTypeEnum;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class HistoricPetitionMetadataRecordsTable extends Table {
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\TabTrait;
  use \App\Lib\Traits\ValidationTrait;

  public function initialize(array $config): void {
    parent::initialize($config);

    // Map model to shorter physical table name
    $this->setTable('petition_meta_hist_recs');
    $this->setPrimaryKey('id');
    $this->setDisplayField('id');

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(TableTypeEnum::Metadata);

    // Define associations
    $this->belongsTo('Petitions');
    $this->belongsTo('HistoricPetitionViewers');
    $this->belongsTo('EnrollmentFlows');

    $this->setDisplayField('petition_id');

    $this->setRequiresCO(false);
    $this->setAllowLookupPrimaryLink(['display']);

    $this->setPermissions([
      // Actions that operate over an entity (ie: require an $id)
      'entity' => [
        'delete' =>   false,
        'dispatch' => false,
        'display' =>  true,
        'edit' =>     false,
        'view' =>     ['platformAdmin', 'coAdmin']
      ],
      // Actions that operate over a table (ie: do not require an $id)
      'table' => [
        'add' =>      false,
        'index' =>    ['platformAdmin', 'coAdmin']
      ]
    ]);
  }

  /**
   * Set validation rules.
   *
   * @since  COmanage Registry v5.2.0
   * @param  Validator $validator Validator
   * @return Validator            Validator
   */

  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    // petition_id (required, integer)
    $validator->add('petition_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('petition_id');

    // Optional integer FKs/refs
    foreach ([
               'enrollee_org_identity_id',
               'archived_org_identity_id',
               'enrollee_person_role_id',
               'sponsor_person_id',
               'approver_person_id',
               'co_invite_id',
               'vetting_request_id',
               'historic_petition_metadata_id',
               'revision'
             ] as $intField) {
      $validator->add($intField, [
        'content' => ['rule' => 'isInteger']
      ]);
      $validator->allowEmptyString($intField);
    }

    // Optional boolean
    $validator->add('deleted', [
      'content' => ['rule' => ['boolean']]
    ]);
    $validator->allowEmptyString('deleted');

    // Strings with size limits (optional)
    // Use ValidationTrait helpers to enforce schema-driven max length and filtering
    foreach ([
               'token',
               'enrollee_token',
               'petitioner_token',
               'return_url',
               'approver_comment',
               'actor_identifier'
             ] as $strField) {
      $this->registerStringValidation($validator, $schema, $strField, false);
    }

    // created/modified handled by Timestamp behavior
    return $validator;
  }
}