<?php
/**
 * COmanage Registry LDAP Connector Schema Attributes Controller
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry-plugins
 * @since         COmanage Registry v5.2.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace LdapConnector\Controller;

use App\Controller\StandardPluginController;
use Cake\Event\EventInterface;

class LdapSchemaAttributesController extends StandardPluginController
{
  protected array $paginate = [
    'order' => [
      'LdapSchemaAttributes.objectclass' => 'asc',
      'LdapSchemaAttributes.ordr'        => 'asc',
      'LdapSchemaAttributes.attribute'   => 'asc',
    ],
  ];

  /**
   * Callback run prior to the request render.
   *
   * Sets breadcrumb parent to the owning LdapSchema (via primary link ldap_schema_id).
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|null|void
   * @throws \Throwable
   * @since  COmanage Registry v5.2.0
   */
  public function beforeRender(EventInterface $event)
  {
    $link = $this->getPrimaryLink(true);

    if (!empty($link->value)) {
      $this->set('vv_bc_parent_obj', $this->LdapSchemaAttributes->LdapSchemas->get($link->value));
      $this->set('vv_bc_parent_displayfield', $this->LdapSchemaAttributes->LdapSchemas->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->LdapSchemaAttributes->LdapSchemas->getPrimaryKey());
    }

    return parent::beforeRender($event);
  }
}
