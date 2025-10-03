<?php
/**
 * COmanage Registry Transmogrify Utilities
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
 * @since         COmanage Registry v5.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace Transmogrify\Lib\Util;

use App\Lib\Util\DBALConnection;
use Cake\Console\ConsoleIo;

/**
 * Utility class providing SQL query building and specialized queries for transmogrification
 * Contains reusable SQL template builders and specialized queries for handling COUs and roles
 */
class RawSqlQueries {
  // Generic SQL builders and templates moved from TransmogrifyCommand
  /**
   * Builds SQL query to get maximum ID from a table
   * @param string $qualifiedTableName Fully qualified table name
   * @return string SQL query string
   */
  public static function buildSelectMaxId(string $qualifiedTableName): string {
    return 'SELECT MAX(id) FROM ' . $qualifiedTableName;
  }

  /**
   * Builds SQL query to count all rows in a table
   * @param string $qualifiedTableName Fully qualified table name
   * @return string SQL query string
   */
  public static function buildCountAll(string $qualifiedTableName): string {
    return 'SELECT COUNT(*) FROM ' . $qualifiedTableName;
  }

  /**
   * Builds SQL query to select all rows ordered by ID ascending
   * @param string $qualifiedTableName Fully qualified table name
   * @return string SQL query string
   */
  public static function buildSelectAllOrderedById(string $qualifiedTableName): string {
    return 'SELECT * FROM ' . $qualifiedTableName . ' ORDER BY id ASC';
  }


  /**
   * Builds SQL query to select all rows, optionally filtering changelog records
   * @param string $qualifiedTableName Fully qualified table name
   * @param bool $onlyCurrent Whether to include changelog records (default true)
   * @param string|null $changelogFK Name of the changelog foreign key column
   * @return string SQL query string
   */
  public static function buildSelectAll(
    string $qualifiedTableName,
    bool $onlyCurrent = false,
    string $changelogFK = null
  ): string {
    if ($onlyCurrent) {
      if (empty($changelogFK)) {
        throw new \InvalidArgumentException('changelogFK is required when onlyCurrent is true');
      }
      return "SELECT * FROM $qualifiedTableName WHERE $changelogFK IS NULL";
    }
    return "SELECT * FROM $qualifiedTableName";
  }

  /**
   * Builds SQL query to reset sequence/auto-increment value for a table
   * @param string $qualifiedTableName Fully qualified table name
   * @param int $nextId Next ID value to set
   * @param bool $isMySQL Whether target database is MySQL
   * @return string SQL query string
   */
  public static function buildSequenceReset(string $qualifiedTableName, int $nextId, bool $isMySQL): string {
    if($isMySQL) {
      return 'ALTER TABLE ' . $qualifiedTableName . ' AUTO_INCREMENT = ' . $nextId;
    }
    return  'ALTER SEQUENCE ' . $qualifiedTableName . '_id_seq RESTART WITH ' . $nextId;
  }


  /**
   * Sets the sequence/auto-increment ID for a target table based on the maximum ID from a source table.
   *
   * @param DBALConnection $inconn Connection to source database
   * @param DBALConnection $outconn Connection to target database
   * @param string $sourceTable Name of source table
   * @param string $targetTable Name of target table
   * @param ConsoleIo $cio Console IO object for output
   * @return bool                       True if sequence was reset successfully, false otherwise
   * @since  COmanage Registry v5.2.0
   */
  public static function setSequenceId(
    DBALConnection $inconn,
    DBALConnection $outconn,
    string $sourceTable,
    string $targetTable,
    ConsoleIo $cio,
  ): bool {
    $qualifiedTableName = $inconn->qualifyTableName($sourceTable);
    $maxId = $inconn->fetchOne(self::buildSelectMaxId($qualifiedTableName));
    $maxId = ((int)($maxId ?? 0)) + 1;

    $qualifiedTableName = $outconn->qualifyTableName($targetTable);
    $cio->info("Resetting primary key sequence for $qualifiedTableName to $maxId");

    // Strictly speaking we should use prepared statements, but we control the
    // data here, and also we're executing a maintenance operation (so query
    // optimization is less important).
    $outsql = RawSqlQueries::buildSequenceReset($qualifiedTableName, $maxId, $outconn->isMySQL());
    try {
      $outconn->executeQuery($outsql);
    } catch (\Exception $e) {
      return false;
    }

    return true;
  }

  /**
   * Return SQL used to select COUs from inbound database.
   *
   * @since  COmanage Registry v5.0.0
   * @param  string $tableName Name of the SQL table
   * @param  bool   $isMySQL  Whether the database is MySQL
   * @return string SQL string to select rows from inbound database
   */

  public static function couSqlSelect(string $tableName, bool $isMySQL): string {
    if($isMySQL) {
      $sqlTemplate = RawSqlQueries::COU_SQL_SELECT_TEMPLATE_MYSQL;
    } else {
      $sqlTemplate = RawSqlQueries::COU_SQL_SELECT_TEMPLATE_POSTGRESQL;
    }

    return str_replace('{table}', $tableName, $sqlTemplate);
  }

  /**
   * Return SQL used to select COUs from inbound database.
   *
   * @since  COmanage Registry v5.0.0
   * @param  string $tableName Name of the SQL table
   * @param  bool   $isMySQL  Whether the database is MySQL
   * @return string SQL string to select rows from inbound database
   */

  public static function roleSqlSelect(string $tableName, bool $isMySQL): string {
    return RawSqlQueries::ROLE_SQL_SELECT;
  }

  // Any COU at any time can be made the child of another COU
  // and so during transmogrification we cannot simply select
  // the rows of the COU table by ascending id because it leads
  // to foreign key constraints errors since a parent with a larger
  // value for id may not be in the outbound table when a child COU
  // is processed.
  //
  // Instead we need to order the rows for the COU inbound table by
  // generation starting with generation 0 which has no parents.
  // To do this we use a Common Table Expression (CTE), specifically
  // WITH RECURSIVE. See https://www.postgresql.org/docs/current/queries-with.html#QUERIES-WITH-RECURSIVE
  // for PostgreSQL and https://dev.mysql.com/doc/refman/8.0/en/with.html#common-table-expressions-recursive
  // for MySQL. This is now a standard technique for sorting hierarchical or tree-structured
  // data.
  //
  // Our need is more complicated than the standard example because in addition to the
  // column parent_id our table also has the column cou_id used by ChangelogBehavior
  // as a foreign key back to id. Because of this any row may appear more than once
  // in the final intermediate table computed during recursion. We handle this by using
  // GROUP BY id in the final SELECT and then using aggregate functions for all columns except for
  // id.
  //
  // Unfortunately PostgreSQL and MySQL do not define the same aggregate functions so we need a unique
  // SQL template for each below.

  /**
   * MySQL template for recursive CTE query to select COU records ordered by generation
   * Uses GROUP_CONCAT for string aggregation
   */
  final const COU_SQL_SELECT_TEMPLATE_MYSQL = <<<MYSQL
    WITH RECURSIVE generation AS (
          SELECT
            id,
            co_id,
            name,
            description,
            parent_id,
            lft,
            rght,
            created,
            modified,
            cou_id,
            revision,
            deleted,
            actor_identifier,
            0 AS generation_number
          FROM {table}
          WHERE parent_id IS NULL AND cou_id IS NULL

        UNION ALL

          SELECT
            child.id,
            child.co_id,
            child.name,
            child.description,
            child.parent_id,
            child.lft,
            child.rght,
            child.created,
            child.modified,
            child.cou_id,
            child.revision,
            child.deleted,
            child.actor_identifier,
            generation_number+1 AS generation_number
          FROM {table} child
          JOIN generation g
            ON (g.id = child.parent_id) OR (g.id = child.cou_id)
    )

    SELECT
      id,
      MAX(co_id) as co_id,
      GROUP_CONCAT(DISTINCT name) as name,
      GROUP_CONCAT(DISTINCT description) as description,
      MAX(parent_id) as parent_id,
      MAX(lft) as lft,
      MAX(rght) as rght,
      MAX(cou_id) as cou_id,
      MAX(revision) as revision,
      MAX(deleted) as deleted,
      GROUP_CONCAT(DISTINCT created) as created,
      GROUP_CONCAT(DISTINCT modified) as modified,
      GROUP_CONCAT(DISTINCT actor_identifier) as actor_identifier
    FROM generation
    GROUP BY id
    ORDER BY MAX(generation_number) ASC;
    MYSQL;

  /**
   * PostgreSQL template for recursive CTE query to select COU records ordered by generation
   * Uses STRING_AGG for string aggregation and BOOL_AND for boolean aggregation
   */
  final const COU_SQL_SELECT_TEMPLATE_POSTGRESQL = <<<SQL
    WITH RECURSIVE generation AS (
          SELECT
            id,
            co_id,
            name,
            description,
            parent_id,
            lft,
            rght,
            created,
            modified,
            cou_id,
            revision,
            deleted,
            actor_identifier,
            0 AS generation_number
          FROM {table}
          WHERE parent_id IS NULL AND cou_id IS NULL

        UNION ALL

          SELECT
            child.id,
            child.co_id,
            child.name,
            child.description,
            child.parent_id,
            child.lft,
            child.rght,
            child.created,
            child.modified,
            child.cou_id,
            child.revision,
            child.deleted,
            child.actor_identifier,
            generation_number+1 AS generation_number
          FROM {table} child
          JOIN generation g
            ON (g.id = child.parent_id) OR (g.id = child.cou_id)
    )

    SELECT
      id,
      MAX(co_id) as co_id,
      STRING_AGG(DISTINCT name, ',') as name,
      STRING_AGG(DISTINCT description, ',') as description,
      MAX(parent_id) as parent_id,
      MAX(lft) as lft,
      MAX(rght) as rght,
      MAX(cou_id) as cou_id,
      MAX(revision) as revision,
      BOOL_AND(deleted) as deleted,
      MAX(DISTINCT created) as created,
      MAX(DISTINCT modified) as modified,
      STRING_AGG(DISTINCT actor_identifier, ',') as actor_identifier
    FROM generation
    GROUP BY id
    ORDER BY MAX(generation_number) ASC;
    SQL;

  /**
   * SQL template for selecting role records with affiliation defaulting to 'member'
   */
  final const ROLE_SQL_SELECT = <<<ROLE
    WITH RECURSIVE generation AS (
      SELECT
          id,
          co_person_id,
          sponsor_co_person_id,
          manager_co_person_id,
          cou_id,
          CASE
            WHEN affiliation IS NULL THEN 'member'
            WHEN affiliation = '' THEN 'member'
            ELSE affiliation
          END AS affiliation,
          title,
          o,
          ou,
          valid_from,
          valid_through,
          ordr,
          status,
          source_org_identity_id,
          created,
          modified,
          co_person_role_id,
          revision,
          deleted,
          actor_identifier,
          1 AS generation_number
      FROM cm_co_person_roles
      WHERE co_person_role_id IS NULL
    
      UNION ALL
    
      SELECT
          child.id,
          child.co_person_id,
          child.sponsor_co_person_id,
          child.manager_co_person_id,
          child.cou_id,
          CASE
            WHEN child.affiliation IS NULL THEN 'member'
            WHEN child.affiliation = '' THEN 'member'
            ELSE child.affiliation
          END AS affiliation,
          child.title,
          child.o,
          child.ou,
          child.valid_from,
          child.valid_through,
          child.ordr,
          child.status,
          child.source_org_identity_id,
          child.created,
          child.modified,
          child.co_person_role_id,
          child.revision,
          child.deleted,
          child.actor_identifier,
          g.generation_number + 1 AS generation_number
      FROM cm_co_person_roles child
      JOIN generation g
        ON g.id = child.co_person_role_id
    )
    
    SELECT
        id,
        co_person_id,
        sponsor_co_person_id,
        manager_co_person_id,
        cou_id,
        affiliation,
        title,
        o,
        ou,
        valid_from,
        valid_through,
        ordr,
        status,
        source_org_identity_id,
        created,
        modified,
        co_person_role_id,
        revision,
        deleted,
        actor_identifier
    FROM generation
    ORDER BY generation_number ASC, id ASC;
    ROLE;
}