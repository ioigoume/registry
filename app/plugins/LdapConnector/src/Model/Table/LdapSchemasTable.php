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

    // Derive the Table alias from the plugin string, e.g. LdapConnector.PersonSchemas
    $schemaTable = TableRegistry::getTableLocator()->get($entity->plugin);

    $schemaRow = $schemaTable->newEntity([
      'ldap_schema_id' => $entity->id,
    ]);

    $schemaTable->saveOrFail($schemaRow, ['validate' => false, 'checkRules' => false]);

    // Initialize attribute configuration rows
    $LdapSchemaAttributes = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemaAttributes');

    // getAttributes() is a convention for ldap_schema plugin models
    if (method_exists($schemaTable, 'getAttributes')) {
      /** @var array $defs */
      $defs = (array)$schemaTable->getAttributes();

      $ordr = 1;

      foreach ($defs as $objectClass => $ocCfg) {
        $attrs = (array)($ocCfg['attributes'] ?? []);

        foreach ($attrs as $attrName => $attrCfg) {
          $required = !empty($attrCfg['required']);
          $multiple = !empty($attrCfg['multiple']);

          // Only required attributes are exported by default
          $export = $required;

          $attrRow = $LdapSchemaAttributes->newEntity([
            'ldap_schema_id' => $entity->id,
            'objectclass'    => (string)$objectClass,
            'attribute'      => (string)$attrName,
            'required'       => $required,
            'multiple'       => $multiple,
            'export'         => $export,
            'ordr'           => $ordr++,
          ]);

          $LdapSchemaAttributes->saveOrFail($attrRow, ['validate' => false, 'checkRules' => false]);
        }
      }
    }

    return true;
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
