<?php
declare(strict_types=1);

namespace LdapConnector\Model\Table;

/**
 * LdapSchemasTable
 *
 * This class represents the table definition for LDAP Schemas within the LdapConnector plugin.
 *
 * @link   https://www.internet2.edu/comanage COmanage Project
 * @since  COmanage Registry v5.2.0
 */

use Cake\ORM\Table;
use Cake\Validation\Validator;
use \Cake\ORM\TableRegistry;

class LdapSchemasTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \App\Lib\Traits\PluggableModelTrait;


  /**
   * Initialize method
   *
   * Configures the LdapSchemasTable, including behaviors, associations, and other table settings.
   *
   * @param array $config Table configuration array.
   * @return void
   * @since  COmanage Registry v5.2.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);

    $this->belongsTo('LdapConnector.LdapProvisioners');
    $this->hasMany('LdapConnector.LdapSchemaAttributes')
      ->setDependent(true)
      ->setForeignKey('ldap_schema_id')
      ->setCascadeCallbacks(true);

    $this->setPrimaryLink(['LdapConnector.ldap_provisioner_id']);
    $this->setRequiresCO(true);
    $this->setDisplayField('description');

    $this->setPluginRelations();

    $this->setAutoViewVars([
      'plugins' => [
        'type'        => 'plugin',
        'pluginType'  => 'ldap_schema'
      ],
      'statuses' => [
        'type'  => 'enum',
        'class' => 'SuspendableStatusEnum'
      ],
      'telephoneNumbersTypes' => [
        'type' => 'type',
        'attribute' => 'TelephoneNumbers.type'
      ],
      'addressesTypes' => [
        'type' => 'type',
        'attribute' => 'Addresses.type'
      ]
    ]);

    $this->setPermissions([
      'entity' => [
        'configure' => ['platformAdmin', 'coAdmin'],
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit' => ['platformAdmin', 'coAdmin'],
        'view' => ['platformAdmin', 'coAdmin']
      ],
      'table' => [
        'add' => ['platformAdmin', 'coAdmin'],
        'index'  => ['platformAdmin', 'coAdmin'],
        'save'   => ['platformAdmin', 'coAdmin'],
      ]
    ]);
  }

  /**
   * After saving a new LdapSchema, auto-create the corresponding schema plugin row
   * AND initialize ldap_schema_attributes from the plugin's getAttributes() definition.
   *
   * @param \Cake\Event\EventInterface $event Event
   * @param \Cake\Datasource\EntityInterface $entity Entity
   * @param \ArrayObject $options Save options
   * @return bool
   * @since COmanage Registry v5.2.0
   */
  public function localAfterSave(
    \Cake\Event\EventInterface $event,
    \Cake\Datasource\EntityInterface $entity,
    \ArrayObject $options
  ): bool {
    if (!$entity->isNew() || empty($entity->plugin)) {
      return true;
    }

    $schemaTable = $this->getSchemaPluginTable((string)$entity->plugin);
    $this->createSchemaPluginRow($schemaTable, (int)$entity->id);

    $defs = $this->getSchemaPluginAttributeDefinitions($schemaTable);
    if (empty($defs)) {
      return true;
    }

    $LdapSchemaAttributes = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemaAttributes');

    $ordr = 1;

    foreach ($defs as $objectClass => $ocCfg) {
      $groupingDefaults = $this->buildGroupingDefaultTypeIds((array)$ocCfg);

      $attrs = (array)($ocCfg['attributes'] ?? []);
      foreach ($attrs as $attrName => $attrCfg) {
        $required = !empty($attrCfg['required']);
        $multiple = !empty($attrCfg['multiple']);

        $attrRow = $LdapSchemaAttributes->newEntity([
          'ldap_schema_id' => (int)$entity->id,
          'objectclass'    => (string)$objectClass,
          'attribute'      => (string)$attrName,
          'required'       => $required,
          'multiple'       => $multiple,
          // Only required attributes are exported by default
          'export'         => $required,
          'ordr'           => $ordr++,
          'type_id'        => $this->resolveInitialAttributeTypeId((array)$attrCfg, $groupingDefaults),
          'use_org_value'  => !empty($attrCfg['use_org_value']),
        ]);

        $LdapSchemaAttributes->saveOrFail($attrRow, ['validate' => false, 'checkRules' => false]);
      }
    }

    return true;
  }

  /**
   * Get the schema plugin table instance from the configured plugin model string.
   *
   * @param string $pluginModel Eg "LdapConnector.PersonSchemas"
   * @return \Cake\ORM\Table
   * @since COmanage Registry v5.2.0
   */
  protected function getSchemaPluginTable(string $pluginModel): \Cake\ORM\Table
  {
    return TableRegistry::getTableLocator()->get($pluginModel);
  }

  /**
   * Create the schema plugin row (eg PersonSchemas row) pointing at this ldap_schema_id.
   *
   * @param \Cake\ORM\Table $schemaTable Schema plugin table
   * @param int $ldapSchemaId LdapSchemas.id
   * @return void
   * @throws \Throwable
   * @since COmanage Registry v5.2.0
   */
  protected function createSchemaPluginRow(\Cake\ORM\Table $schemaTable, int $ldapSchemaId): void
  {
    $schemaRow = $schemaTable->newEntity([
      'ldap_schema_id' => $ldapSchemaId,
    ]);

    $schemaTable->saveOrFail($schemaRow, ['validate' => false, 'checkRules' => false]);
  }

  /**
   * Fetch the schema plugin's attribute definitions.
   *
   * Convention: schema plugin table implements getAttributes(): array
   *
   * @param \Cake\ORM\Table $schemaTable Schema plugin table
   * @return array<string, mixed> Objectclass keyed definitions
   * @since COmanage Registry v5.2.0
   */
  protected function getSchemaPluginAttributeDefinitions(\Cake\ORM\Table $schemaTable): array
  {
    if (!method_exists($schemaTable, 'getAttributes')) {
      return [];
    }

    /** @var array<string, mixed> $defs */
    $defs = (array)$schemaTable->getAttributes();

    return $defs;
  }

  /**
   * Build groupingKey => default type_id for a schema objectclass definition.
   *
   * @param array<string, mixed> $ocCfg Objectclass definition
   * @return array<string, int> Eg ['address' => 123]
   * @since COmanage Registry v5.3.0
   */
  protected function buildGroupingDefaultTypeIds(array $ocCfg): array
  {
    $ret = [];

    $groupings = (array)($ocCfg['groupings'] ?? []);
    foreach ($groupings as $gkey => $gcfg) {
      if (!empty($gcfg['default_type_id'])) {
        $ret[(string)$gkey] = (int)$gcfg['default_type_id'];
      }
    }

    return $ret;
  }

  /**
   * Resolve initial value for LdapSchemaAttributes.type_id.
   *
   * Priority:
   *  (1) attribute-level default_type_id
   *  (2) grouping-level default_type_id (if attribute declares grouping)
   *  (3) null ("All Types")
   *
   * @param array<string, mixed> $attrCfg Attribute definition
   * @param array<string, int> $groupingDefaults Grouping defaults (type_id)
   * @return int|null type_id or null
   * @since COmanage Registry v5.3.0
   */
  protected function resolveInitialAttributeTypeId(array $attrCfg, array $groupingDefaults): ?int
  {
    if (!empty($attrCfg['default_type_id'])) {
      return (int)$attrCfg['default_type_id'];
    }

    if (!empty($attrCfg['grouping'])) {
      $gkey = (string)$attrCfg['grouping'];

      if (!empty($groupingDefaults[$gkey])) {
        return (int)$groupingDefaults[$gkey];
      }
    }

    return null;
  }

  /**
   * Default validation rules
   *
   * Validates the default schema for the LDAP Schema table.
   *
   * @param \Cake\Validation\Validator $validator Validator instance.
   * @return \Cake\Validation\Validator
   * @since  COmanage Registry v5.2.0
   */
  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->add('ldap_provisioner_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('ldap_provisioner_id');

    $validator->integer('ldap_provisioner_id')->requirePresence('ldap_provisioner_id', 'create');
    $this->registerStringValidation($validator, $schema, 'plugin', true);
    $this->registerStringValidation($validator, $schema, 'status', true);
    $this->registerStringValidation($validator, $schema, 'description', false);

    return $validator;
  }
}
