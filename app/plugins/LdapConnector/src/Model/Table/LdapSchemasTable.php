<?php
declare(strict_types=1);

namespace LdapConnector\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

class LdapSchemasTable extends Table {
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

  // REQUIRED: PluggableModelTrait makes this table aware of Plugin Entry Point Models
  use \App\Lib\Traits\PluggableModelTrait;

  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);
    $this->setPrimaryLink(['ldap_provisioner_id']);

    $this->belongsTo('LdapProvisioners', [
      'className' => 'LdapConnector.LdapProvisioners',
      'foreignKey' => 'ldap_provisioner_id'
    ]);

    // This relates to the individual attribute configuration lines
    $this->hasMany('LdapProvisionerAttributes', [
      'className' => 'LdapConnector.LdapProvisionerAttributes',
      'foreignKey' => 'ldap_schema_id',
      'dependent' => true,
      'cascadeCallbacks' => true
    ]);

    // REQUIRED HOOK: This call uses PluggableModelTrait to dynamically bind the
    // physical schema plugin models (e.g. EduPersonSchema) to this table via hasOne relationships.
    $this->setPluginRelations();

    $this->setPermissions([
      'entity' => [
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit' => ['platformAdmin', 'coAdmin'],
        'view' => ['platformAdmin', 'coAdmin']
      ],
      'table' => [
        'add' => ['platformAdmin', 'coAdmin'],
        'index' => ['platformAdmin', 'coAdmin']
      ]
    ]);
  }

  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->integer('ldap_provisioner_id')->requirePresence('ldap_provisioner_id', 'create');

    $this->registerStringValidation($validator, $schema, 'plugin', true);
    $this->registerStringValidation($validator, $schema, 'status', true);
    $this->registerStringValidation($validator, $schema, 'description', true);

    return $validator;
  }
}
