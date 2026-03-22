<?php
declare(strict_types=1);

namespace LdapConnector\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

class LdapSchemasTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \App\Lib\Traits\PluggableModelTrait;

  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);
    $this->setPrimaryLink(['ldap_provisioner_id']);

    // Use 'joinType' => 'INNER' to avoid eager loading issues during initialization
    $this->belongsTo('LdapProvisioners', [
      'className' => 'LdapConnector.LdapProvisioners',
      'foreignKey' => 'ldap_provisioner_id',
      'joinType'   => 'INNER'
    ]);

    $this->hasMany('LdapProvisionerAttributes', [
      'className' => 'LdapConnector.LdapProvisionerAttributes',
      'foreignKey' => 'ldap_schema_id',
      'dependent' => true,
      'cascadeCallbacks' => true
    ]);

    // Dynamically binds EduPersonSchema, PersonSchema, VoPersonSchema
    // (and any future ldap_schema plugins) as hasOne associations.
    // The foreign key used is ldap_schema_id (derived from this table name).
    $this->setPluginRelations();

    $this->setAutoViewVars([
      'statuses' => [
        'type'  => 'enum',
        'class' => 'SuspendableStatusEnum'
      ],
    ]);

    $this->setPermissions([
      'entity' => [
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

  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->integer('ldap_provisioner_id')->requirePresence('ldap_provisioner_id', 'create');
    $this->registerStringValidation($validator, $schema, 'plugin', true);
    $this->registerStringValidation($validator, $schema, 'status', true);
    $this->registerStringValidation($validator, $schema, 'description', false);

    return $validator;
  }
}
