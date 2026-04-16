<?php
/**
 * COmanage Registry eduPerson Schemas Fields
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

$typeOptionsByAttribute = [
  'eduPersonNickname'           => $nameTypes ?? [],

  'eduPersonPrincipalName'      => $identifierTypes ?? [],
  'eduPersonPrincipalNamePrior' => $identifierTypes ?? [],
  'eduPersonUniqueId'           => $identifierTypes ?? [],
];

// Attributes that should render the "use_org_value" toggle.
// Semantics in v5: "Use value from External Identity Source".
$orgValueAttributes = [
  'eduPersonOrcid'          => true,
  'eduPersonPrincipalName'  => true,
];

$fields = [
  'SUBTITLE' => ['subtitle' => __d('ldap_connector', 'schema.attributes')],
  'HTML' => [
    'html' => [
      'element' => 'LdapConnector.schemaAttributes',
      'params' => [
        'objectclass' => 'eduPerson',
        'attributes'  => $vv_obj->ldap_schema->ldap_schema_attributes ?? [],
        'fieldPrefix' => 'LdapSchemaAttributes',
        'typeOptionsByAttribute' => $typeOptionsByAttribute,
        'orgValueAttributes'     => $orgValueAttributes,
      ]
    ]
  ]
];

$subnav = [
  'tabs' => ['LdapConnector.LdapSchemas', 'LdapConnector.EduPersonSchemas'],
  'action' => [
    'LdapConnector.LdapSchemas' => ['edit'],
    'LdapConnector.EduPersonSchemas' => ['edit'],
  ],
  'counter' => ['LdapConnector.LdapSchemas'],
];
