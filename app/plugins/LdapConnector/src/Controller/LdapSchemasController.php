<?php
declare(strict_types=1);

namespace LdapConnector\Controller;

use App\Controller\StandardPluggableController;
use Cake\Event\EventInterface;
use Cake\ORM\TableRegistry;

class LdapSchemasController extends StandardPluggableController {

  protected array $paginate = [
    'order' => [
      'LdapSchemas.id' => 'asc'
    ]
  ];

  public function beforeRender(EventInterface $event) {
    $link = $this->getPrimaryLink(true);

    if(!empty($link->value)) {
      $this->set('vv_bc_parent_obj', $this->LdapSchemas->LdapProvisioners->get($link->value));
      $this->set('vv_bc_parent_displayfield', $this->LdapSchemas->LdapProvisioners->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->LdapSchemas->LdapProvisioners->getPrimaryKey());
    }

    return parent::beforeRender($event);
  }
}
