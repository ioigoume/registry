<?php
/**
 * COmanage Registry LDAP Schema Attributes Table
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

namespace LdapConnector\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class LdapSchemaAttributesTable extends Table
{
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

  /**
   * Perform Cake model initialization.
   *
   * Sets up behaviors, associations, primary link, default contains, and permissions.
   *
   * @param array $config Table configuration options passed to the constructor.
   * @return void
   * @throws \Throwable
   * @since  COmanage Registry v5.2.0
   */
  public function initialize(array $config): void
  {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');
    $this->belongsTo('Types');

    // Attribute rows are always scoped to an LdapSchema instance
    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    $this->setViewContains(['LdapSchemas', 'Types']);
    $this->setEditContains(['LdapSchemas', 'Types']);
    $this->setIndexContains(['LdapSchemas', 'Types']);

    $this->setPermissions([
      'entity' => [
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit'   => ['platformAdmin', 'coAdmin'],
        'view'   => ['platformAdmin', 'coAdmin'],
      ],
      'table' => [
        'add'   => ['platformAdmin', 'coAdmin'],
        'index' => ['platformAdmin', 'coAdmin'],
      ],
    ]);
  }

  /**
   * Default validation rules.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.2.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->scalar('objectclass')
      ->maxLength('objectclass', 64)
      ->notEmptyString('objectclass');

    $validator->scalar('attribute')
      ->maxLength('attribute', 128)
      ->notEmptyString('attribute');

    $validator->boolean('required')
      ->notEmptyString('required');

    $validator->boolean('multiple')
      ->notEmptyString('multiple');

    $validator->boolean('export')
      ->notEmptyString('export');

    $validator->integer('ordr')
      ->allowEmptyString('ordr');

    $validator->add('type_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->allowEmptyString('type_id');

    $validator->boolean('use_org_value')
      ->allowEmptyString('use_org_value');

    // Optional: surface uniqueness earlier (still keep buildRules + DB unique constraint)
    $validator->add('attribute', 'uniquePerSchemaObjectclass', [
      'rule' => [
        'validateUnique',
        ['scope' => ['ldap_schema_id', 'objectclass', 'attribute', 'revision', 'ldap_schema_attribute_id']]
      ],
      'provider' => 'table',
      'message' => 'Duplicate attribute definition for this schema'
    ]);

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * In practice, our data model prevents multiple “current” rows because:
   * - archive rows always have a non-null parent FK
   * - you never create additional current rows for the same attribute tuple
 *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker.
   * @throws \Throwable
   * @since  COmanage Registry v5.2.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // Attach the error to a specific field for better UI feedback.
    // Uniqueness must match the DB unique index (includes revision to allow changelog archives).
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id', 'objectclass', 'attribute', 'revision', 'ldap_schema_attribute_id'],
        'Duplicate attribute definition for this schema'
      ),
      'uniqueSchemaObjectclassAttributeRevisionParent',
      ['errorField' => 'attribute']
    );

    return $rules;
  }
}
