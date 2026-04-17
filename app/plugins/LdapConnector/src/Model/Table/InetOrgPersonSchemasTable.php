<?php
/**
 * COmanage Registry LDAP Connector Schema inetOrgPerson Table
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
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace LdapConnector\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

class InetOrgPersonSchemasTable extends Table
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
  use \LdapConnector\Lib\Traits\LdapObjectClassSchemaTrait;

  /**
   * Perform Cake model initialization.
   *
   * Sets behaviors, associations, primary link, default contains (including filtered attributes),
   * view vars for type pickers, and permissions for inetOrgPerson schema.
   *
   * @param array $config Table configuration options passed to the constructor.
   * @return void
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function initialize(array $config): void
  {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');
    $this->hasMany('LdapConnector.LdapSchemaAttributes', [
      'foreignKey'   => 'ldap_schema_id',
      'bindingKey'   => 'ldap_schema_id',
      'propertyName' => 'ldap_schema_attributes',
      'conditions'   => ['LdapSchemaAttributes.objectclass' => 'inetOrgPerson'],
      'dependent'    => false,
    ]);

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    $this->setViewContains($this->ldapSchemaAttributesContain());
    $this->setEditContains($this->ldapSchemaAttributesContain());
    $this->setIndexContains(['LdapSchemas']);

    // View vars for type pickers (Types-backed).
    // These are used by the schemaAttributes UI element to render per-attribute type dropdowns.
    $this->setAutoViewVars([
      'identifierTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type',
      ],
      'nameTypes' => [
        'type' => 'type',
        'attribute' => 'Names.type',
      ],
      'emailAddressTypes' => [
        'type' => 'type',
        'attribute' => 'EmailAddresses.type',
      ],
      'telephoneNumberTypes' => [
        'type' => 'type',
        'attribute' => 'TelephoneNumbers.type',
      ],
      'urlTypes' => [
        'type' => 'type',
        'attribute' => 'Urls.type',
      ],
      'addressTypes' => [
        'type' => 'type',
        'attribute' => 'Addresses.type'
      ],
    ]);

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
   * Generates a display field for the given entity.
   *
   * This method retrieves a description from the parent LDAP Schema
   * if available and uses it as the display field.
   *
   * @param EntityInterface $entity The entity being processed.
   * @return string|null The generated display field, or null if unavailable.
   * @since COmanage Registry v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string
  {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Define the LDAP Schema attributes for inetOrgPerson.
   *
   * Notes:
   * - "Extended attributes" are not used in v5; per-attribute types are handled via Types + type_id.
   * - Default types are resolved via Types->getTypeId() (database-backed).
   *
   * @return array Array of supported attributes and metadata for UI/configuration.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function getAttributes(): array
  {
    $coId = !empty($this->curCoId) ? (int)$this->curCoId : null;

    $Types = null;
    if (!empty($coId)) {
      $Types = TableRegistry::getTableLocator()->get('Types');
    }

    $officialNameTypeId  = (!empty($Types) ? $Types->getTypeId($coId, 'Names.type', 'official') : null);
    $preferredNameTypeId = (!empty($Types) ? $Types->getTypeId($coId, 'Names.type', 'preferred') : null);

    $officialEmailTypeId = (!empty($Types) ? $Types->getTypeId($coId, 'EmailAddresses.type', 'official') : null);
    $officeAddrTypeId = (!empty($Types) ? $Types->getTypeId($coId, 'Addresses.type', 'official') : null);
    $officialUrlTypeId   = (!empty($Types) ? $Types->getTypeId($coId, 'Urls.type', 'official') : null);

    $mobileTelTypeId     = (!empty($Types) ? $Types->getTypeId($coId, 'TelephoneNumbers.type', 'mobile') : null);

    $eppnIdentifierTypeId = (!empty($Types) ? $Types->getTypeId($coId, 'Identifiers.type', 'eppn') : null);
    $uidIdentifierTypeId  = (!empty($Types) ? $Types->getTypeId($coId, 'Identifiers.type', 'uid') : null);

    return [
      'inetOrgPerson' => [
        'objectclass' => [
          'required' => true,
        ],
        'attributes' => [
          'givenName' => [
            'required'        => false,
            'multiple'        => true,
            'type_attribute'  => 'Names.type',
            'default_type_id' => $officialNameTypeId,
          ],
          'displayName' => [
            'required'        => false,
            'multiple'        => false,
            'type_attribute'  => 'Names.type',
            'default_type_id' => $preferredNameTypeId,
          ],
          'o' => [
            'required' => false,
            'multiple' => true,
          ],
          'labeledURI' => [
            'required'        => false,
            'multiple'        => true,
            'type_attribute'  => 'Urls.type',
            'default_type_id' => $officialUrlTypeId,
          ],
          'mail' => [
            'required'        => false,
            'multiple'        => true,
            'type_attribute'  => 'EmailAddresses.type',
            'default_type_id' => $officialEmailTypeId,
          ],
          'mobile' => [
            'required'        => false,
            'multiple'        => true,
            'type_attribute'  => 'TelephoneNumbers.type',
            'default_type_id' => $mobileTelTypeId,
          ],
          'employeeNumber' => [
            'required'        => false,
            'multiple'        => false,
            'type_attribute'  => 'Identifiers.type',
            'default_type_id' => $eppnIdentifierTypeId,
          ],
          'employeeType' => [
            'required' => false,
            'multiple' => true,
          ],
          'roomNumber' => [
            'required' => false,
            'multiple' => true,
            'grouping' => 'address',
          ],
          'uid' => [
            'required'        => false,
            'multiple'        => true,
            'alloworgvalue'   => true,
            'type_attribute'  => 'Identifiers.type',
            'default_type_id' => $uidIdentifierTypeId,
          ],
        ],
        'groupings' => [
          'address' => [
            'label'            => 'Address',
            'multiple'         => true,
            'default_type_id'  => $officeAddrTypeId,
          ],
        ],
      ],
    ];
  }

  /**
   * Hook to assemble the attributes for this specific schema.
   *
   * inetOrgPerson attribute mapping is implemented at provisioning time by the connector
   * and/or by other schema models; this method currently provides no additional mapping.
   *
   * @param array $configuredAttributes Attributes configured for this target.
   * @param array $provisioningData Full set of data passed to provision().
   * @return array Assembled attributes for inetOrgPerson.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(array $configuredAttributes, array $provisioningData): array
  {
    return [];
  }

  /**
   * Default validation rules.
   *
   * Enforces single instantiation per ldap_schema_id in a changelog-safe way.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->add('ldap_schema_id', 'uniquePerSchemaRevisionParent', [
      'rule' => [
        'validateUnique',
        ['scope' => ['ldap_schema_id', 'revision', 'inet_org_person_schema_id']],
      ],
      'provider' => 'table',
      'message' => 'Duplicate inetOrgPerson Schema definition for this LDAP Schema',
    ]);

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * Ensures that there are no duplicate inetOrgPerson Schema definitions for a given LDAP Schema,
   * revision, and parent schema.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id', 'revision', 'inet_org_person_schema_id'],
        'Duplicate inetOrgPerson Schema definition for this LDAP Schema'
      ),
      'uniqueInetOrgPersonSchemaPerSchemaRevisionParent',
      ['errorField' => 'ldap_schema_id']
    );

    return $rules;
  }

  /**
   * The LDAP objectclass this schema model manages.
   *
   * @return string Objectclass name managed by this schema.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function ldapObjectClass(): string
  {
    return 'inetOrgPerson';
  }
}
