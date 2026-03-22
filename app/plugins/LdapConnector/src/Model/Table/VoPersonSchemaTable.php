<?php
/**
 * COmanage Registry LdapConnector VoPerson Schema Table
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

use Cake\ORM\Table;
use Cake\Validation\Validator;
use App\Lib\Enum\SuspendableStatusEnum;

class VoPersonSchemaTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setPrimaryLink(['ldap_schema_id']);

    $this->setPermissions([
      'entity' => [
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit'   => ['platformAdmin', 'coAdmin'],
        'view'   => ['platformAdmin', 'coAdmin']
      ],
      'table' => [
        'add'   => ['platformAdmin', 'coAdmin'],
        'index' => ['platformAdmin', 'coAdmin']
      ]
    ]);
  }

  /**
   * Define the LDAP Schema attributes for VoPerson
   *
   * @return array Array of supported attributes
   */
  public function getAttributes(): array {
    return [
      'voPerson' => [
        'objectclass' => [
          'required' => false
        ],
        'attributes' => [
          'voPersonAffiliation' => [
            'required'   => false,
            'multiple'   => true
          ],
          'voPersonApplicationPassword' => [
            'required'   => false,
            'multiple'   => true
          ],
          'voPersonApplicationUID' => [
            'required'  => false,
            'multiple'  => true,
            'extendedtype' => 'identifier_types',
            'defaulttype' => 'UID'
          ],
          'voPersonAuthorName' => [
            'required'    => false,
            'multiple'    => true,
            'typekey'     => 'en.name.type',
            'defaulttype' => 'Author'
          ],
          'voPersonCertificateDN' => [
            'required'   => false,
            'multiple'   => true
          ],
          'voPersonCertificateIssuerDN' => [
            'required'   => false,
            'multiple'   => true
          ],
          'voPersonExternalID' => [
            'required'  => false,
            'multiple'  => true,
            'extendedtype' => 'identifier_types',
            'defaulttype' => 'ePPN'
          ],
          'voPersonID' => [
            'required'  => false,
            'multiple'  => true,
            'extendedtype' => 'identifier_types',
            'defaulttype' => 'Enterprise'
          ],
          'voPersonPolicyAgreement' => [
            'required'   => false,
            'multiple'   => true
          ],
          'voPersonSoRID' => [
            'required'  => false,
            'multiple'  => true,
            'extendedtype' => 'identifier_types',
            'defaulttype' => 'SORID'
          ],
          'voPersonStatus' => [
            'required'   => false,
            'multiple'   => true
          ],
          'voPersonToken' => [
            'required'   => false,
            'multiple'   => true
          ]
        ]
      ]
    ];
  }

  /**
   * Hook to assemble the attributes for this specific schema.
   *
   * @param array $configuredAttributes Attributes configured for this target
   * @param array $provisioningData Full set of data passed to provision()
   * @return array Assembled attributes
   */
  public function assemblePluginAttributes(array $configuredAttributes, array $provisioningData): array {
    $attributes = [];

    // We only process if dealing with a Person object
    if (empty($provisioningData['CoPerson']['id'])) {
      return $attributes;
    }

    // Is attribute options feature passed/enabled? (Implementation dependent on how LdapProvisioner passes this)
    // We will assume a boolean $attropts is calculated based on configuration, but for the basic mapping we will structure it.
    $attropts = true; // Placeholder: adjust based on how your LdapConnector signals this.

    // voPersonAffiliation (from CoPersonRole)
    if (!empty($configuredAttributes['voPersonAffiliation']) && !empty($provisioningData['CoPersonRole'])) {
      foreach ($provisioningData['CoPersonRole'] as $r) {
        if (!empty($r['affiliation'])) {
          // You may optionally append role scope if $attropts is true: ";role-".$r['id']
          $attributes['voPersonAffiliation'][] = $r['affiliation'];
        }
      }
    }

    // voPersonApplicationUID (from Identifier)
    if (!empty($configuredAttributes['voPersonApplicationUID']) && !empty($provisioningData['Identifier'])) {
      $targetType = $configuredAttributes['voPersonApplicationUID']['type'] ?? null;
      foreach ($provisioningData['Identifier'] as $m) {
        if (empty($targetType) || $targetType == $m['type']) {
          $attributes['voPersonApplicationUID'][] = $m['identifier'];
        }
      }
    }

    // voPersonAuthorName (from Name)
    if (!empty($configuredAttributes['voPersonAuthorName']) && !empty($provisioningData['Name'])) {
      $targetType = $configuredAttributes['voPersonAuthorName']['type'] ?? null;
      foreach ($provisioningData['Name'] as $n) {
        if (empty($targetType) || $targetType == $n['type']) {
          $cn = [];
          if (!empty($n['honorific'])) $cn[] = $n['honorific'];
          if (!empty($n['given']))     $cn[] = $n['given'];
          if (!empty($n['middle']))    $cn[] = $n['middle'];
          if (!empty($n['family']))    $cn[] = $n['family'];
          if (!empty($n['suffix']))    $cn[] = $n['suffix'];
          $attributes['voPersonAuthorName'][] = implode(' ', $cn);
        }
      }
    }

    // voPersonCertificateDN / voPersonCertificateIssuerDN
    if (!empty($provisioningData['Certificate'])) {
      foreach ($provisioningData['Certificate'] as $cr) {
        if (!empty($configuredAttributes['voPersonCertificateDN']) && !empty($cr['subject_dn'])) {
          $attributes['voPersonCertificateDN'][] = $cr['subject_dn'];
        }
        if (!empty($configuredAttributes['voPersonCertificateIssuerDN']) && !empty($cr['issuer_dn'])) {
          $attributes['voPersonCertificateIssuerDN'][] = $cr['issuer_dn'];
        }
      }
    }

    // Identifiers (ExternalID, ID, SoRID)
    $idMappings = [
      'voPersonExternalID' => 'voPersonExternalID',
      'voPersonID'         => 'voPersonID',
      'voPersonSoRID'      => 'voPersonSoRID'
    ];

    foreach ($idMappings as $attrName => $targetAttr) {
      if (!empty($configuredAttributes[$attrName]) && !empty($provisioningData['Identifier'])) {
        $targetType = $configuredAttributes[$attrName]['type'] ?? null;
        foreach ($provisioningData['Identifier'] as $m) {
          if (empty($targetType) || $targetType == $m['type']) {
            $attributes[$targetAttr][] = $m['identifier'];
          }
        }
      }
    }

    // voPersonPolicyAgreement (from CoTAndCAgreement)
    if (!empty($configuredAttributes['voPersonPolicyAgreement']) && !empty($provisioningData['CoTAndCAgreement'])) {
      foreach ($provisioningData['CoTAndCAgreement'] as $tc) {
        if (!empty($tc['agreement_time']) && !empty($tc['co_terms_and_conditions']['url']) && $tc['co_terms_and_conditions']['status'] == SuspendableStatusEnum::Active) {
          $attributes['voPersonPolicyAgreement'][] = $tc['co_terms_and_conditions']['url'];
        }
      }
    }

    // voPersonStatus
    if (!empty($configuredAttributes['voPersonStatus']) && isset($provisioningData['CoPerson']['status'])) {
      $attributes['voPersonStatus'][] = StatusEnum::getConstValues()[$provisioningData['CoPerson']['status']] ?? (string)$provisioningData['CoPerson']['status'];

      // Optionally append role statuses if attribute options are enabled
      /*
      if ($attropts && !empty($provisioningData['CoPersonRole'])) {
        foreach ($provisioningData['CoPersonRole'] as $r) {
          $attributes['voPersonStatus;role-'.$r['id']] = StatusEnum::getConstValues()[$r['status']] ?? (string)$r['status'];
        }
      }
      */
    }

    // voPersonToken (from TotpToken)
    if (!empty($configuredAttributes['voPersonToken']) && !empty($provisioningData['TotpToken'])) {
      foreach ($provisioningData['TotpToken'] as $tt) {
        if (!empty($tt['serial'])) {
          $attributes['voPersonToken'][] = $tt['serial'];
        }
      }
    }

    // Application Passwords
    // (Note: as per documentation this generally requires mapping through CO Service Authenticators)
    // If you need the complex mapper injected, you would map it over $provisioningData['Password'] here.
    if (!empty($configuredAttributes['voPersonApplicationPassword']) && !empty($provisioningData['Password']) && $attropts) {
      // Basic extraction, usually filtered by short_labels in real environments
      foreach ($provisioningData['Password'] as $up) {
        if (isset($up['password_type'])) {
           $prefix = '';
           if ($up['password_type'] == 'CR') $prefix = '(CRYPT)';
           if ($up['password_type'] == 'SH') $prefix = '{SSHA}';
           $attributes['voPersonApplicationPassword'][] = $prefix . $up['password'];
        }
      }
    }

    return $attributes;
  }

  public function validationDefault(Validator $validator): Validator {
    $validator->integer('ldap_schema_id')->requirePresence('ldap_schema_id', 'create');

    return $validator;
  }
}
