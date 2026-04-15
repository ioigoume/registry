<?php
/**
 * COmanage Registry Organizational Person Schemas Fields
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
 * @package       registry
 * @since         COmanage Registry v5.2.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

// Ensure plugin-specific UI helpers are available for this form (no Bootstrap utility dependency).
// This will include: app/plugins/LdapConnector/webroot/css/ldap-connector.css
echo $this->Html->css('LdapConnector.ldap-connector', ['block' => true]);

$fields = [
  'SUBTITLE' => ['subtitle' => __d('ldap_connector', 'schema.attributes')],
  'HTML' => [
    'html' => [
      'element' => 'LdapConnector.schemaAttributes',
      'params' => [
        'objectclass' => 'organizationalPerson',
        'attributes'  => $vv_obj->ldap_schema->ldap_schema_attributes ?? [],
        'fieldPrefix' => 'LdapSchemaAttributes',

        // Use AutoViewVars from LdapSchemasTable:
        // - telephoneNumbersTypes => Types for TelephoneNumbers.type (keyed for select)
        // - addressesTypes        => Types for Addresses.type (keyed for select)
        'typeOptionsByAttribute' => [
          'telephoneNumber' => $telephoneNumbersTypes ?? [],
          'facsimileTelephoneNumber' => $telephoneNumbersTypes ?? [],
        ],

        'groupings' => [
          'address' => [
            'label'   => __d('field', 'Address'),
            'options' => $addressesTypes ?? [],
            'members' => ['street', 'l', 'st', 'postalCode'],
            'dataKey' => 'address',
          ]
        ],

        // If you've set this in the controller (recommended), keep it.
        // Otherwise it will default to null and show "All Types".
        'groupingSelections' => [
          'address' => $vv_address_grouping_type_id ?? null
        ],
      ]
    ]
  ]
];


$subnav = [
  'tabs' => ['LdapConnector.LdapSchemas', 'LdapConnector.OrganizationalPersonSchemas'],
  'action' => [
    'LdapConnector.LdapSchemas' => ['edit'],
    'LdapConnector.OrganizationalPersonSchemas' => ['edit'],
  ],
  'counter' => ['LdapConnector.LdapSchemas'],
];
