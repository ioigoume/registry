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
   * Implements legacy/v4 parity for inetOrgPerson attribute mapping (People only):
   *
   * - givenName: from the Person's primary name "given" (v4 used PrimaryName)
   * - displayName: from the first matching Name record (preferred/typed) rendered as a CN-style string
   * - o: from Person Roles organization values (best-effort; v4 used CoPersonRole.o)
   * - labeledURI: from Url records; if a description is present, append as "URL DESCRIPTION" (v4 behavior)
   * - mail: from EmailAddress records
   * - mobile: from TelephoneNumber records of the configured type (mobile)
   * - employeeNumber: from Identifier of the configured type (default: eppn)
   * - employeeType: from Person Role affiliation (best-effort; v4 used CoPersonRole.affiliation)
   * - roomNumber: from Address.room (grouping "address", best-effort across contained addresses)
   * - uid: from Identifier of the configured type (default: uid); if use_org_value is enabled, prefers
   *   organizational identity identifiers when available (best-effort)
   *
   * Notes / parity caveat:
   * - v4 distinguished add vs modify and could emit empty arrays on modify to remove attributes; the v5
   *   schema plugin signature does not include operation context, so this method only emits attributes
   *   when it has values to set.
   * - This method only returns attributes that are enabled for export (required OR export) in the
   *   schema instance configuration.
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned (eg: People, Groups).
   * @param object $data Provisioned entity (Person or Group).
   * @return array<string,mixed> Assembled attributes
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(
    ProvisioningTarget $provisioningTarget,
    string $className,
    object $data
  ): array {
    $ret = [];

    // inetOrgPerson only applies to People provisions
    if ($className !== 'People' || !($data instanceof \App\Model\Entity\Person)) {
      return $ret;
    }

    // Resolve per-schema attribute export config (required OR export)
    $cfg = $this->resolveSchemaAttributeConfigForProvisioningTarget(
      $provisioningTarget,
      'LdapConnector.InetOrgPersonSchemas',
      $this->ldapObjectClass()
    );

    $cfgByAttr = $cfg['cfgByAttr'];

    $givenNameEnabled     = $this->ldapSchemaAttributeEnabled($cfgByAttr['givenName'] ?? null);
    $displayNameEnabled   = $this->ldapSchemaAttributeEnabled($cfgByAttr['displayName'] ?? null);
    $oEnabled             = $this->ldapSchemaAttributeEnabled($cfgByAttr['o'] ?? null);
    $labeledUriEnabled    = $this->ldapSchemaAttributeEnabled($cfgByAttr['labeledURI'] ?? null);
    $mailEnabled          = $this->ldapSchemaAttributeEnabled($cfgByAttr['mail'] ?? null);
    $mobileEnabled        = $this->ldapSchemaAttributeEnabled($cfgByAttr['mobile'] ?? null);
    $employeeNumberEnabled= $this->ldapSchemaAttributeEnabled($cfgByAttr['employeeNumber'] ?? null);
    $employeeTypeEnabled  = $this->ldapSchemaAttributeEnabled($cfgByAttr['employeeType'] ?? null);
    $roomNumberEnabled    = $this->ldapSchemaAttributeEnabled($cfgByAttr['roomNumber'] ?? null);
    $uidEnabled           = $this->ldapSchemaAttributeEnabled($cfgByAttr['uid'] ?? null);

    if (
      !$givenNameEnabled
      && !$displayNameEnabled
      && !$oEnabled
      && !$labeledUriEnabled
      && !$mailEnabled
      && !$mobileEnabled
      && !$employeeNumberEnabled
      && !$employeeTypeEnabled
      && !$roomNumberEnabled
      && !$uidEnabled
    ) {
      return $ret;
    }

    $coId = !empty($data->co_id) ? (int)$data->co_id : null;

    // givenName (v4: from PrimaryName->given)
    if ($givenNameEnabled) {
      $primaryName = $data->primary_name ?? null;
      if (is_object($primaryName) && !empty($primaryName->given)) {
        // Keep as multi-valued in v5 schema metadata, but v4 effectively emitted one.
        $ret['givenName'] = [(string)$primaryName->given];
      }
    }

    // displayName (v4: first matching Name by type, rendered via generateCn)
    if ($displayNameEnabled) {
      $targetTypeId = $cfgByAttr['displayName']['type_id'] ?? null;
      $targetTypeId = ($targetTypeId !== null && $targetTypeId !== '') ? (int)$targetTypeId : null;

      if (empty($targetTypeId)) {
        $targetTypeId = $this->resolveTypeId($coId, 'Names.type', 'preferred');
      }

      $chosen = null;

      foreach (($data->names ?? []) as $n) {
        if (!is_object($n)) {
          continue;
        }

        if (!empty($targetTypeId)) {
          $nTypeId = (!empty($n->type_id) ? (int)$n->type_id : null);
          if (empty($nTypeId) || $nTypeId !== $targetTypeId) {
            continue;
          }
        }

        $chosen = $n;
        break;
      }

      // Fallback to primary name if no matching Name is present
      if ($chosen === null && is_object($data->primary_name ?? null)) {
        $chosen = $data->primary_name;
      }

      if ($chosen !== null) {
        $ret['displayName'] = $this->renderName($chosen);
      }
    }

    // o (v4: from CoPersonRole.o; v5 best-effort: PersonRole.organization)
    if ($oEnabled) {
      $vals = [];

      foreach (($data->person_roles ?? []) as $pr) {
        if (!is_object($pr)) {
          continue;
        }

        $org = $pr->organization ?? null;
        if ($org !== null && (string)$org !== '') {
          $vals[] = (string)$org;
        }
      }

      $vals = array_values(array_unique($vals));
      if (!empty($vals)) {
        $ret['o'] = $vals;
      }
    }

    // labeledURI (v4: url + " " + description if present)
    if ($labeledUriEnabled) {
      $targetTypeId = $cfgByAttr['labeledURI']['type_id'] ?? null;
      $targetTypeId = ($targetTypeId !== null && $targetTypeId !== '') ? (int)$targetTypeId : null;

      if (empty($targetTypeId)) {
        $targetTypeId = $this->resolveTypeId($coId, 'Urls.type', 'official');
      }

      $vals = [];

      foreach (($data->urls ?? []) as $u) {
        if (!is_object($u) || empty($u->url)) {
          continue;
        }

        if (!empty($targetTypeId)) {
          $uTypeId = (!empty($u->type_id) ? (int)$u->type_id : null);
          if (empty($uTypeId) || $uTypeId !== $targetTypeId) {
            continue;
          }
        }

        $v = (string)$u->url;

        if (!empty($u->description)) {
          $v .= ' ' . $u->description;
        }

        $vals[] = $v;
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));
      if (!empty($vals)) {
        $ret['labeledURI'] = $vals;
      }
    }

    // mail
    if ($mailEnabled) {
      $targetTypeId = $cfgByAttr['mail']['type_id'] ?? null;
      $targetTypeId = ($targetTypeId !== null && $targetTypeId !== '') ? (int)$targetTypeId : null;

      if (empty($targetTypeId)) {
        $targetTypeId = $this->resolveTypeId($coId, 'EmailAddresses.type', 'official');
      }

      $vals = [];

      foreach (($data->email_addresses ?? []) as $em) {
        if (!is_object($em) || empty($em->mail)) {
          continue;
        }

        if (!empty($targetTypeId)) {
          $emTypeId = (!empty($em->type_id) ? (int)$em->type_id : null);
          if (empty($emTypeId) || $emTypeId !== $targetTypeId) {
            continue;
          }
        }

        $vals[] = (string)$em->mail;
      }

      $vals = array_values(array_unique($vals));
      if (!empty($vals)) {
        $ret['mail'] = $vals;
      }
    }

    // mobile (v4: from role telephone numbers; v5 best-effort: person + roles)
    if ($mobileEnabled) {
      $targetTypeId = $cfgByAttr['mobile']['type_id'] ?? null;
      $targetTypeId = ($targetTypeId !== null && $targetTypeId !== '') ? (int)$targetTypeId : null;

      if (empty($targetTypeId)) {
        $targetTypeId = $this->resolveTypeId($coId, 'TelephoneNumbers.type', 'mobile');
      }

      $vals = [];

      $consumeTelList = static function (array $tels) use (&$vals, $targetTypeId): void {
        foreach ($tels as $tn) {
          if (!is_object($tn) || empty($tn->number)) {
            continue;
          }

          if (!empty($targetTypeId)) {
            $tnTypeId = (!empty($tn->type_id) ? (int)$tn->type_id : null);
            if (empty($tnTypeId) || $tnTypeId !== $targetTypeId) {
              continue;
            }
          }

          $vals[] = (string)$tn->number;
        }
      };

      $consumeTelList((array)($data->telephone_numbers ?? []));

      foreach (($data->person_roles ?? []) as $pr) {
        if (!is_object($pr)) {
          continue;
        }
        $consumeTelList((array)($pr->telephone_numbers ?? []));
      }

      $vals = array_values(array_unique($vals));
      if (!empty($vals)) {
        $ret['mobile'] = $vals;
      }
    }

    // employeeNumber (v4: from Identifier of configured type)
    if ($employeeNumberEnabled) {
      $targetTypeId = $cfgByAttr['employeeNumber']['type_id'] ?? null;
      $targetTypeId = ($targetTypeId !== null && $targetTypeId !== '') ? (int)$targetTypeId : null;

      if (empty($targetTypeId)) {
        $targetTypeId = $this->resolveTypeId($coId, 'Identifiers.type', 'eppn');
      }

      $val = null;

      foreach (($data->identifiers ?? []) as $id) {
        if (!is_object($id) || empty($id->identifier)) {
          continue;
        }

        if (!empty($targetTypeId)) {
          $idTypeId = (!empty($id->type_id) ? (int)$id->type_id : null);
          if (empty($idTypeId) || $idTypeId !== $targetTypeId) {
            continue;
          }
        }

        $val = (string)$id->identifier;
        break;
      }

      if ($val !== null && $val !== '') {
        $ret['employeeNumber'] = $val;
      }
    }

    // employeeType (v4: role affiliation, no mapping)
    if ($employeeTypeEnabled) {
      $vals = [];

      foreach (($data->person_roles ?? []) as $pr) {
        if (!is_object($pr)) {
          continue;
        }

        // Best-effort: use contained affiliation_type->value when present
        $v = null;

        if (!empty($pr->affiliation_type) && is_object($pr->affiliation_type) && !empty($pr->affiliation_type->value)) {
          $v = (string)$pr->affiliation_type->value;
        }

        if ($v !== null && $v !== '') {
          $vals[] = $v;
        }
      }

      $vals = array_values(array_unique($vals));
      if (!empty($vals)) {
        $ret['employeeType'] = $vals;
      }
    }

    // roomNumber (grouping address) (v4: from role Address.roomNumber-ish; v5: Address.room)
    if ($roomNumberEnabled) {
      $targetTypeId = $this->resolveTypeId($coId, 'Addresses.type', 'official');

      $vals = [];

      $consumeAddrList = static function (array $addrs) use (&$vals, $targetTypeId): void {
        foreach ($addrs as $a) {
          if (!is_object($a)) {
            continue;
          }

          if (!empty($targetTypeId)) {
            $aTypeId = (!empty($a->type_id) ? (int)$a->type_id : null);
            if (empty($aTypeId) || $aTypeId !== $targetTypeId) {
              continue;
            }
          }

          if (!empty($a->room)) {
            $vals[] = (string)$a->room;
          }
        }
      };

      $consumeAddrList((array)($data->addresses ?? []));

      foreach (($data->person_roles ?? []) as $pr) {
        if (!is_object($pr)) {
          continue;
        }
        $consumeAddrList((array)($pr->addresses ?? []));
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));
      if (!empty($vals)) {
        $ret['roomNumber'] = $vals;
      }
    }

    // uid (v4: Identifier, optionally from Org Identity if configured)
    if ($uidEnabled) {
      $useOrgValue = !empty($cfgByAttr['uid']['use_org_value']);

      $targetTypeId = $cfgByAttr['uid']['type_id'] ?? null;
      $targetTypeId = ($targetTypeId !== null && $targetTypeId !== '') ? (int)$targetTypeId : null;

      if (empty($targetTypeId)) {
        $targetTypeId = $this->resolveTypeId($coId, 'Identifiers.type', 'uid');
      }

      $vals = [];

      $consumeIdentifierList = static function (array $idents) use (&$vals, $targetTypeId): void {
        foreach ($idents as $id) {
          if (!is_object($id) || empty($id->identifier)) {
            continue;
          }

          if (!empty($targetTypeId)) {
            $idTypeId = (!empty($id->type_id) ? (int)$id->type_id : null);
            if (empty($idTypeId) || $idTypeId !== $targetTypeId) {
              continue;
            }
          }

          $vals[] = (string)$id->identifier;
        }
      };

      if ($useOrgValue) {
        // Best-effort: if organizational identities are contained, prefer them
        foreach (($data->org_identity_links ?? []) as $lnk) {
          if (!is_object($lnk) || empty($lnk->org_identity) || !is_object($lnk->org_identity)) {
            continue;
          }
          $consumeIdentifierList((array)($lnk->org_identity->identifiers ?? []));
        }
      }

      // Fallback to Person identifiers
      if (empty($vals)) {
        $consumeIdentifierList((array)($data->identifiers ?? []));
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));
      if (!empty($vals)) {
        $ret['uid'] = $vals;
      }
    }

    return $ret;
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

  /**
   * Helper: resolve default Types.id for a type "value".
   *
   * @param int|null $coId
   * @param string $attribute Eg: 'Names.type'
   * @param string $value Eg: 'official'
   * @return int|null
   */
  private function resolveTypeId(?int $coId, string $attribute, string $value): ?int
  {
    if (empty($coId)) {
      return null;
    }

    try {
      $Types = TableRegistry::getTableLocator()->get('Types');
      $id = $Types->getTypeId($coId, $attribute, $value);

      return (!empty($id) ? (int)$id : null);
    } catch (\Throwable $e) {
      return null;
    }
  }

  /**
   * Helper: render a "CN-like" string from a Name(-like) entity.
   *
   * @param object $name
   * @return string
   */
  private function renderName(object $name): string
  {
    if (isset($name->full_name) && (string)$name->full_name !== '') {
      return (string)$name->full_name;
    }

    $given  = !empty($name->given) ? (string)$name->given : '';
    $middle = !empty($name->middle) ? (string)$name->middle : '';
    $family = !empty($name->family) ? (string)$name->family : '';

    $s = trim($given . ' ' . $middle . ' ' . $family);

    $collapsed = ($s !== '' ? preg_replace('/\s+/', ' ', $s) : '.');
    return ($collapsed !== null ? $collapsed : '.');
  }
}
