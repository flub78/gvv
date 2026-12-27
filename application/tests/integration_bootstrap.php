<?php

// Real database integration test bootstrap - uses actual MySQL database

// Define constants that CodeIgniter needs
define('BASEPATH', dirname(__FILE__) . '/../../system/');
define('APPPATH', dirname(__FILE__) . '/../');
define('FCPATH', dirname(__FILE__) . '/../../');  // Front controller path (project root)
define('ENVIRONMENT', 'testing');

// Define PHPUNIT constant for constants.php conditional logic
if (!defined('PHPUNIT_TEST')) {
    define('PHPUNIT_TEST', 1);
}

// Load application constants (includes PCHART, file modes, etc.)
require_once APPPATH . 'config/constants.php';

// Suppress notices for cleaner test output
error_reporting(E_ALL & ~E_NOTICE & ~E_STRICT & ~E_DEPRECATED);

// Mock some globals that CI expects
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/test';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['QUERY_STRING'] = '';
$_SERVER['PHP_SELF'] = '/index.php';

// Real database configuration from application/config/database.php
// (not tracked by git: credentials must never be hard-coded here). En
// hébergement commun, la base est celle du club désigné par GVV_TENANT,
// comme pour l'application (MY_Loader::database()).
function gvv_test_app_db_config() {
    $db = array();
    include APPPATH . 'config/database.php';
    require_once APPPATH . 'libraries/Contexte_club.php';
    $contexte = Contexte_club::actuel();
    if ($contexte->est_heberge()) {
        return array_merge($db['default'], $contexte->base());
    }
    return $db['default'];
}
$app_db_config = gvv_test_app_db_config();
$db_config = [
    'hostname' => $app_db_config['hostname'],
    'username' => $app_db_config['username'],
    'password' => $app_db_config['password'],
    'database' => $app_db_config['database'],
    'dbdriver' => 'mysqli',
    'dbprefix' => '',
    'pconnect' => FALSE, // Use non-persistent connections for tests
    'db_debug' => FALSE, // Don't show errors in tests
    'cache_on' => FALSE,
    'cachedir' => '',
    'char_set' => 'utf8',
    'dbcollat' => 'utf8_general_ci',
    'swap_pre' => '',
    'autoinit' => TRUE,
    'stricton' => FALSE
];

// Test prerequisites, checked once before any test:
// - the test users must exist (a database restore removes them): stop with a
//   clear message instead of letting dozens of tests fail on login;
// - failed login attempts of the local IP addresses are cleared: past
//   DX_max_login_attempts the login page requires a CAPTCHA and the tests
//   that log in over HTTP all fail.
(function ($config) {
    $required = array('testadmin', 'asterix', 'obelix', 'abraracourcix', 'goudurix', 'panoramix');

    $mysqli = @new mysqli($config['hostname'], $config['username'], $config['password'], $config['database']);
    if ($mysqli->connect_error) {
        return; // reported by the tests themselves
    }
    $mysqli->query("DELETE FROM login_attempts WHERE ip_address IN ('127.0.0.1', '::1')");

    $found = array();
    $res = $mysqli->query("SELECT username FROM users WHERE username IN ('" . implode("', '", $required) . "')");
    while ($res && ($row = $res->fetch_assoc())) {
        $found[] = $row['username'];
    }
    $mysqli->close();

    $missing = array_diff($required, $found);
    if (!empty($missing)) {
        fwrite(STDERR, "\nUtilisateurs de test absents : " . implode(', ', $missing)
            . ".\nLancer bin/create_test_users.sh (par exemple après une restauration de la base).\n\n");
        exit(1);
    }
})($db_config);

// Create a real database connection
class RealDatabase {
    private $connection;
    private $transaction_started = false;
    public $_trans_depth = 0;  // Public property for CodeIgniter compatibility
    public $_trans_status = TRUE;  // Transaction status flag
    private $savepoint_counter = 0;
    private $savepoint_stack = [];  // Stack of savepoint names for nested transactions

    public $conn_id;

    /** Paramètres de connexion, exposés comme par CI_DB */
    public $hostname;
    public $username;
    public $password;
    public $database;
    
    public function __construct($config) {
        $this->hostname = $config['hostname'];
        $this->username = $config['username'];
        $this->password = $config['password'];
        $this->database = $config['database'];
        $this->connection = new mysqli(
            $config['hostname'],
            $config['username'], 
            $config['password'],
            $config['database']
        );
        
        if ($this->connection->connect_error) {
            throw new Exception("Database connection failed: " . $this->connection->connect_error);
        }
        
        $this->connection->set_charset($config['char_set']);
        $this->conn_id = $this->connection;
    }
    
    public function trans_begin() {
        // Manual transaction start (CI's trans_begin vs automatic trans_start)
        $this->connection->autocommit(FALSE);
        $this->connection->query('START TRANSACTION');
        $this->transaction_started = true;
        $this->_trans_depth = 1;
        $this->_trans_status = TRUE;
        return true;
    }

    public function trans_commit() {
        // Manual transaction commit
        if ($this->transaction_started) {
            $this->connection->commit();
            $this->connection->autocommit(TRUE);
            $this->transaction_started = false;
            $this->_trans_depth = 0;
        }
        return true;
    }

    public function trans_start() {
        if ($this->_trans_depth > 0) {
            // Nested: create a MySQL savepoint so rollback can undo just this level
            $sp = 'sp_' . (++$this->savepoint_counter);
            $this->connection->query('SAVEPOINT ' . $sp);
            $this->savepoint_stack[] = $sp;
            $this->_trans_depth++;
            return true;
        }

        $this->connection->autocommit(FALSE);
        $this->connection->query('START TRANSACTION');
        $this->transaction_started = true;
        $this->_trans_depth = 1;
        $this->_trans_status = TRUE;
        $this->savepoint_stack = [];
        return true;
    }

    public function trans_status() {
        return $this->_trans_status;
    }

    public function trans_rollback() {
        if (!empty($this->savepoint_stack)) {
            // Rollback to the innermost savepoint (undo nested transaction)
            $sp = array_pop($this->savepoint_stack);
            $this->connection->query('ROLLBACK TO SAVEPOINT ' . $sp);
            $this->_trans_depth--;
            return TRUE;
        }

        if ($this->transaction_started) {
            $this->connection->rollback();
            $this->connection->autocommit(TRUE);
            $this->transaction_started = false;
            $this->_trans_depth = 0;
        }
        return true;
    }

    public function trans_complete() {
        if (!empty($this->savepoint_stack)) {
            $sp = array_pop($this->savepoint_stack);
            if ($this->_trans_status === FALSE) {
                // Nested transaction failed: rollback to savepoint
                $this->connection->query('ROLLBACK TO SAVEPOINT ' . $sp);
                $this->_trans_depth--;
                $this->_trans_status = TRUE;
                return FALSE;
            }
            // Nested transaction succeeded: release savepoint
            $this->connection->query('RELEASE SAVEPOINT ' . $sp);
            $this->_trans_depth--;
            return true;
        }

        if ($this->_trans_status === FALSE) {
            if ($this->transaction_started) {
                $this->connection->rollback();
                $this->connection->autocommit(TRUE);
                $this->transaction_started = false;
            }
            $this->_trans_depth = 0;
            $this->_trans_status = TRUE;
            return FALSE;
        }

        if ($this->_trans_depth > 1) {
            $this->_trans_depth--;
            return true;
        }

        if ($this->transaction_started) {
            $this->connection->commit();
            $this->connection->autocommit(TRUE);
            $this->transaction_started = false;
            $this->_trans_depth = 0;
        }
        return true;
    }
    
    public function query($sql, $binds = false) {
        // Replace ? placeholders with escaped values (mirrors CodeIgniter behaviour)
        if ($binds !== false && is_array($binds)) {
            foreach ($binds as $bind) {
                $escaped = is_null($bind) ? 'NULL'
                    : (is_bool($bind) ? ($bind ? '1' : '0')
                    : (is_numeric($bind) ? $bind
                    : "'" . $this->connection->real_escape_string($bind) . "'"));
                $sql = preg_replace('/\?/', $escaped, $sql, 1);
            }
        }
        $result = $this->connection->query($sql);
        if ($result === false) {
            throw new Exception("Query failed: " . $this->connection->error . " SQL: " . $sql);
        }
        return new RealQueryResult($result);
    }
    
    public function escape_str($str) {
        return $this->connection->real_escape_string($str);
    }

    public function escape($str) {
        if (is_string($str)) {
            return "'" . $this->connection->real_escape_string($str) . "'";
        }
        return $str;
    }
    
    public function insert_id() {
        return $this->connection->insert_id;
    }
    
    public function affected_rows() {
        return $this->connection->affected_rows;
    }
    
    public function last_query() {
        return $this->last_executed_query ?? '';
    }
    
    public function simple_query($sql) {
        $result = $this->connection->query($sql);
        return $result;
    }

    public function _error_number() {
        return $this->connection->errno;
    }

    public function _error_message() {
        return $this->connection->error;
    }
    
    // Simple query builder methods for testing
    private $where_conditions = [];
    private $select_fields = [];
    private $limit_clause = '';
    private $order_by_clause = '';
    private $group_by_clause = '';
    private $join_clauses = [];
    private $from_table = '';
    private $from_alias = '';
    private $last_executed_query;
    private $distinct = false;

    public function distinct($val = TRUE) {
        $this->distinct = (bool)$val;
        return $this;
    }

    public function select($fields, $escape = NULL) {
        $this->select_fields[] = $fields;
        return $this;
    }

    public function select_sum($field, $alias = '') {
        if ($alias == '') {
            $this->select_fields[] = "SUM(" . $field . ") as " . $field;
        } else {
            $this->select_fields[] = "SUM(" . $field . ") as " . $alias;
        }
        return $this;
    }

    public function select_max($field, $alias = '') {
        if ($alias == '') {
            $this->select_fields[] = "MAX(" . $field . ") as " . $field;
        } else {
            $this->select_fields[] = "MAX(" . $field . ") as " . $alias;
        }
        return $this;
    }

    public function from($table) {
        // Handle table aliases like "user_roles_per_section urps"
        if (strpos($table, ' ') !== false) {
            $parts = explode(' ', trim($table), 2);
            $this->from_table = $parts[0];
            $this->from_alias = $parts[1];
        } else {
            $this->from_table = $table;
            $this->from_alias = '';
        }
        return $this;
    }

    public function join($table, $cond, $type = 'INNER') {
        $this->join_clauses[] = strtoupper($type) . " JOIN " . $table . " ON " . $cond;
        return $this;
    }

    public function where($key, $value = null) {
        // No-op for empty arrays — avoids generating a trailing AND with no condition
        if (is_array($key) && empty($key)) {
            return $this;
        }

        // Add AND before this condition if we already have conditions
        // But NOT if the last element is '(' (we're starting a group) or 'OR'
        $last_condition = end($this->where_conditions);
        if (!empty($this->where_conditions) &&
            $last_condition !== '(' &&
            $last_condition !== 'OR') {
            $this->where_conditions[] = 'AND';
        }

        if (is_array($key)) {
            $is_first = true;
            foreach ($key as $k => $v) {
                // Add AND between array elements (but not for first element after group start)
                if (!$is_first) {
                    $this->where_conditions[] = 'AND';
                }

                if ($v === NULL) {
                    $this->where_conditions[] = $k . " IS NULL";
                } else {
                    $this->where_conditions[] = $k . " = '" . $this->escape_str($v) . "'";
                }
                $is_first = false;
            }
        } else {
            // Check if key already contains IS NULL or IS NOT NULL (complete conditions)
            if (stripos($key, ' IS NULL') !== FALSE || stripos($key, ' IS NOT NULL') !== FALSE) {
                // Key already has the full condition
                $this->where_conditions[] = $key;
            } elseif ($value === NULL) {
                // When value is NULL, check if key is a complete SQL condition
                // (contains =, <, >, etc.) - if so, add as-is (for raw WHERE clauses)
                if (stripos($key, '=') !== FALSE || stripos($key, '<') !== FALSE ||
                    stripos($key, '>') !== FALSE || stripos($key, '!=') !== FALSE ||
                    stripos($key, ' and ') !== FALSE || stripos($key, ' AND ') !== FALSE ||
                    stripos($key, ' or ') !== FALSE || stripos($key, ' OR ') !== FALSE) {
                    // This is a raw SQL condition, add as-is
                    $this->where_conditions[] = $key;
                } else {
                    // This is a field name, add IS NULL
                    $this->where_conditions[] = $key . " IS NULL";
                }
            } else {
                // Check if key contains comparison operators
                if (stripos($key, '>=') !== FALSE || stripos($key, '<=') !== FALSE ||
                    stripos($key, '!=') !== FALSE || stripos($key, '>') !== FALSE ||
                    stripos($key, '<') !== FALSE) {
                    // Key has operator, append value
                    $this->where_conditions[] = $key . " '" . $this->escape_str($value) . "'";
                } else {
                    // No operator, use =
                    $this->where_conditions[] = $key . " = '" . $this->escape_str($value) . "'";
                }
            }
        }
        return $this;
    }

    public function where_in($key, $values = array()) {
        // Add AND before this condition if we already have conditions
        $last_condition = end($this->where_conditions);
        if (!empty($this->where_conditions) &&
            $last_condition !== '(' &&
            $last_condition !== 'OR') {
            $this->where_conditions[] = 'AND';
        }

        if (!empty($values)) {
            $escaped_values = array_map(function($v) {
                return "'" . $this->escape_str($v) . "'";
            }, $values);
            $this->where_conditions[] = $key . " IN (" . implode(', ', $escaped_values) . ")";
        }
        return $this;
    }

    public function group_start() {
        // Add AND before group start if we already have conditions
        if (!empty($this->where_conditions)) {
            $this->where_conditions[] = 'AND';
        }
        $this->where_conditions[] = '(';
        return $this;
    }

    public function group_end() {
        $this->where_conditions[] = ')';
        return $this;
    }

    public function or_where($key, $value = null) {
        if (!empty($this->where_conditions)) {
            $this->where_conditions[] = 'OR';
        }
        if ($value === NULL) {
            $this->where_conditions[] = $key . " IS NULL";
        } else {
            $this->where_conditions[] = $key . " = '" . $this->escape_str($value) . "'";
        }
        return $this;
    }

    public function order_by($field, $direction = 'ASC') {
        // Check if field already contains direction (e.g., 'date_vente desc')
        if (stripos($field, ' ASC') !== false || stripos($field, ' DESC') !== false) {
            $clause = $field;
        } else {
            $clause = $field . " " . strtoupper($direction);
        }

        if ($this->order_by_clause === '') {
            $this->order_by_clause = " ORDER BY " . $clause;
        } else {
            $this->order_by_clause .= ", " . $clause;
        }
        return $this;
    }

    public function group_by($field) {
        if ($this->group_by_clause === '') {
            $this->group_by_clause = " GROUP BY " . $field;
        } else {
            $this->group_by_clause .= ", " . $field;
        }
        return $this;
    }

    public function limit($limit, $offset = 0) {
        $this->limit_clause = " LIMIT " . intval($offset) . ", " . intval($limit);
        return $this;
    }

    public function get($table = '', $limit = null) {
        if ($limit) {
            $this->limit_clause = " LIMIT " . intval($limit);
        }

        // Handle table parameter with possible alias
        if ($table) {
            if (strpos($table, ' ') !== false) {
                $parts = explode(' ', trim($table), 2);
                $table_name = $parts[0];
                $table_alias = ' ' . $parts[1];
            } else {
                $table_name = $table;
                $table_alias = '';
            }
        } else {
            $table_name = $this->from_table;
            $table_alias = $this->from_alias ? ' ' . $this->from_alias : '';
        }

        $select_expr = empty($this->select_fields) ? '*' : implode(', ', $this->select_fields);
        $distinct_kw = $this->distinct ? 'DISTINCT ' : '';
        $sql = "SELECT " . $distinct_kw . $select_expr . " FROM " . $table_name . $table_alias;

        foreach ($this->join_clauses as $join) {
            $sql .= " " . $join;
        }

        if (!empty($this->where_conditions)) {
            $sql .= " WHERE " . implode(' ', $this->where_conditions);
        }

        $sql .= $this->group_by_clause;
        $sql .= $this->order_by_clause;
        $sql .= $this->limit_clause;

        $this->last_executed_query = $sql;

        // Reset query builder state
        $this->where_conditions = [];
        $this->select_fields = [];
        $this->limit_clause = '';
        $this->order_by_clause = '';
        $this->group_by_clause = '';
        $this->join_clauses = [];
        $this->from_table = '';
        $this->from_alias = '';
        $this->distinct = false;

        return $this->query($sql);
    }

    public function get_where($table, $where = null, $limit = null, $offset = null) {
        // Convenience method that combines where() and get()
        if ($where !== null) {
            $this->where($where);
        }
        if ($offset !== null) {
            $this->limit($limit, $offset);
        } elseif ($limit !== null) {
            $this->limit($limit);
        }
        return $this->get($table);
    }

    public function insert($table, $data) {
        $fields = array_keys($data);
        $values = array_values($data);

        $escaped_values = array_map(function($value) {
            if ($value === NULL || $value === '') {
                return "NULL";
            }
            return "'" . $this->escape_str($value) . "'";
        }, $values);

        $sql = "INSERT INTO " . $table . " (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $escaped_values) . ")";
        $this->last_executed_query = $sql;

        $result = $this->connection->query($sql);
        if ($result === false) {
            throw new Exception("Insert failed: " . $this->connection->error . " SQL: " . $sql);
        }

        // Comme CodeIgniter, vrai même pour une table sans numéro automatique
        return $this->insert_id() ?: true;
    }

    public function insert_batch($table, $data) {
        if (empty($data)) {
            return 0;
        }

        $fields = array_keys($data[0]);
        $rows = array();
        foreach ($data as $row) {
            $escaped_values = array_map(function($value) {
                if ($value === NULL || $value === '') {
                    return "NULL";
                }
                return "'" . $this->escape_str($value) . "'";
            }, array_values($row));
            $rows[] = "(" . implode(', ', $escaped_values) . ")";
        }

        $sql = "INSERT INTO " . $table . " (" . implode(', ', $fields) . ") VALUES " . implode(', ', $rows);
        $this->last_executed_query = $sql;

        $result = $this->connection->query($sql);
        if ($result === false) {
            throw new Exception("Batch insert failed: " . $this->connection->error . " SQL: " . $sql);
        }

        return $this->connection->affected_rows;
    }
    
    public function update($table, $data = null, $where = null) {
        // Apply inline where conditions if provided as array (mirrors delete() behavior)
        if (is_array($where) && !empty($where)) {
            foreach ($where as $key => $value) {
                $this->where($key, $value);
            }
        }

        $set_clauses = [];

        // Use data array if provided, otherwise use accumulated set() clauses
        if ($data !== null) {
            foreach ($data as $key => $value) {
                if ($value === null || $value === '') {
                    $set_clauses[] = $key . " = NULL";
                } else {
                    $set_clauses[] = $key . " = '" . $this->escape_str($value) . "'";
                }
            }
        } else {
            $set_clauses = $this->set_clauses;
            $this->set_clauses = [];
        }

        if (empty($set_clauses)) {
            return TRUE;
        }

        $sql = "UPDATE " . $table . " SET " . implode(', ', $set_clauses);

        if (!empty($this->where_conditions)) {
            $sql .= " WHERE " . implode(' ', $this->where_conditions);
        }
        
        $this->last_executed_query = $sql;
        $this->where_conditions = []; // Reset
        
        $result = $this->connection->query($sql);
        if ($result === false) {
            throw new Exception("Update failed: " . $this->connection->error . " SQL: " . $sql);
        }

        return TRUE;
    }
    
    public function delete($table, $where = null) {
        // Apply inline where conditions if provided as array
        if (is_array($where) && !empty($where)) {
            foreach ($where as $key => $value) {
                $this->where($key, $value);
            }
        }

        $sql = "DELETE FROM " . $table;

        if (!empty($this->where_conditions)) {
            $sql .= " WHERE " . implode(' ', $this->where_conditions);
        }
        
        $this->last_executed_query = $sql;
        $this->where_conditions = []; // Reset
        
        $result = $this->connection->query($sql);
        if ($result === false) {
            throw new Exception("Delete failed: " . $this->connection->error . " SQL: " . $sql);
        }
        
        return $this->affected_rows() > 0;
    }
    
    public function count_all_results($table = '') {
        if ($table != '') {
            $this->from($table);
        }
        
        // Build SELECT COUNT(*) AS numrows query using current where conditions
        $table_name = $this->from_table;
        $table_alias = $this->from_alias ? ' ' . $this->from_alias : '';
        
        $sql = "SELECT COUNT(*) AS numrows FROM " . $table_name . $table_alias;
        
        foreach ($this->join_clauses as $join) {
            $sql .= " " . $join;
        }
        
        if (!empty($this->where_conditions)) {
            $sql .= " WHERE " . implode(' ', $this->where_conditions);
        }
        
        $this->last_executed_query = $sql;
        
        // Reset query builder state
        $this->where_conditions = [];
        $this->select_fields = [];
        $this->limit_clause = '';
        $this->order_by_clause = '';
        $this->join_clauses = [];
        $this->from_table = '';
        $this->from_alias = '';

        $result = $this->query($sql);
        if ($result->num_rows() == 0) {
            return 0;
        }
        
        $row = $result->row();
        return (int) $row->numrows;
    }
    

    /**
     * Check if a table exists in the database
     * @param string $table_name
     * @return bool
     */
    public function protect_identifiers($item) {
        // Wrap identifier in backticks, handling db.table notation
        $parts = explode('.', $item);
        return implode('.', array_map(function($p) {
            return '`' . str_replace('`', '``', trim($p, '`')) . '`';
        }, $parts));
    }

    public function table_exists($table_name) {
        $sql = "SELECT COUNT(*) AS cnt FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->escape_str($table_name) . "'";
        $result = $this->query($sql);
        $row = $result->row_array();
        return $row['cnt'] > 0;
    }

    public function field_exists($field_name, $table_name) {
        $sql = "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->escape_str($table_name) . "' AND COLUMN_NAME = '" . $this->escape_str($field_name) . "'";
        $result = $this->query($sql);
        $row = $result->row_array();
        return $row['cnt'] > 0;
    }

    /**
     * Accumulated SET clauses for update queries
     */
    private $set_clauses = [];

    /**
     * Set a column value for an UPDATE query (Active Record style)
     * @param string $key Column name
     * @param string $value Value or expression
     * @param bool $escape Whether to escape the value
     * @return $this
     */
    public function set($key, $value = '', $escape = TRUE) {
        if ($escape) {
            $this->set_clauses[] = $key . " = '" . $this->escape_str($value) . "'";
        } else {
            // Raw expression, no escaping
            $this->set_clauses[] = $key . " = " . $value;
        }
        return $this;
    }

    /**
     * Reset query builder state
     * This is called after get() to prevent WHERE clause pollution
     */
    public function reset_query() {
        $this->where_conditions = [];
        $this->select_fields = [];
        $this->limit_clause = '';
        $this->order_by_clause = '';
        $this->join_clauses = [];
        $this->from_table = '';
        $this->from_alias = '';
        $this->set_clauses = [];
        return $this;
    }
}

// Query result wrapper for real database
class RealQueryResult {
    private $result;
    
    public function __construct($result) {
        $this->result = $result;
    }
    
    public function result() {
        if ($this->result === true || $this->result === false) {
            return [];
        }
        
        $rows = [];
        // Reset result pointer if possible
        if (method_exists($this->result, 'data_seek')) {
            $this->result->data_seek(0);
        }
        while ($row = $this->result->fetch_assoc()) {
            $rows[] = (object) $row;
        }
        return $rows;
    }
    
    public function result_array() {
        if ($this->result === true || $this->result === false) {
            return [];
        }
        
        $rows = [];
        while ($row = $this->result->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    }
    
    public function row_array() {
        if ($this->result === true || $this->result === false) {
            return array();
        }

        // Comportement aligné sur CI_DB_result::row_array(): un tableau vide
        // (et non null) quand la requête ne retourne aucune ligne.
        $row = $this->result->fetch_assoc();
        return ($row === null) ? array() : $row;
    }
    
    public function row() {
        if ($this->result === true || $this->result === false) {
            return null;
        }

        // Mirrors CI_DB_result::row(): idempotent, always the first row —
        // calling row() more than once must not advance the cursor and
        // return null on the second call (real mysqli_result::fetch_assoc()
        // does advance, unlike CI's cached result set).
        if (method_exists($this->result, 'data_seek')) {
            $this->result->data_seek(0);
        }
        $row = $this->result->fetch_assoc();
        return $row ? (object) $row : null;
    }
    
    public function num_rows() {
        if ($this->result === true || $this->result === false) {
            return 0;
        }
        
        return $this->result->num_rows;
    }
}

// Add essential CodeIgniter functions that helpers need
if (!function_exists('base_url')) {
    function base_url($uri = '') {
        return 'http://localhost/gvv2/' . $uri;
    }
}

if (!function_exists('site_url')) {
    function site_url($uri = '') {
        return base_url('index.php/' . $uri);
    }
}

if (!function_exists('config_item')) {
    function config_item($item) {
        switch($item) {
            case 'theme':
                return 'binary-news';
            case 'base_url':
                return 'http://localhost/gvv2/';
            case 'index_page':
                return 'index.php';
            default:
                return '';
        }
    }
}

// Create a minimal CI loader
class MockLoader {
    private $loaded_helpers = array();

    /**
     * Chargement de dbforge demandé par certains constructeurs (Database) :
     * rien n'est chargé ; un test qui utiliserait $CI->dbforge échouerait.
     */
    public function dbforge() {
        return TRUE;
    }

    public function database($db = '', $return = FALSE, $active_record = NULL) {
        // Mock database loading - return true
        return true;
    }

    public function model($model, $name = '', $db_conn = FALSE) {
        $CI =& get_instance();

        // Convert model name to lowercase for property assignment (CodeIgniter convention)
        $model_name = $name ? $name : strtolower($model);

        // Determine class name (CodeIgniter uses Ucfirst)
        $model_class = ucfirst($model);

        // Load the actual model file only if class doesn't exist
        $model_file = APPPATH . 'models/' . strtolower($model) . '.php';
        if (file_exists($model_file) && !class_exists($model_class, false)) {
            require_once $model_file;
        }

        // Create instance if class exists
        if (class_exists($model_class, false)) {
            $CI->$model_name = new $model_class();
        }

        return true;
    }

    public function library($library, $params = NULL, $object_name = NULL) {
        $CI =& get_instance();

        // Convert library name to lowercase for property assignment
        $library_name = $object_name ? $object_name : strtolower($library);

        // Determine class name
        $library_class = ucfirst($library);

        // Load the actual library file only if class doesn't exist
        $library_file = APPPATH . 'libraries/' . ucfirst($library) . '.php';
        if (file_exists($library_file) && !class_exists($library_class, false)) {
            require_once $library_file;
        }

        // Create instance if class exists
        if (class_exists($library_class, false)) {
            $CI->$library_name = new $library_class($params);
        }

        return true;
    }

    public function config($config, $use_sections = FALSE, $fail_gracefully = FALSE) {
        // Delegate to MockConfig to actually load the config file
        $CI =& get_instance();
        return $CI->config->load($config, $use_sections, $fail_gracefully);
    }

    public function language($file, $idiom = '', $return = FALSE, $add_suffix = TRUE, $alt_path = '') {
        // Mock language file loading
        return true;
    }

    public function helper($helpers = array()) {
        // Actually load real helper files for integration tests
        if (!is_array($helpers)) {
            $helpers = array($helpers);
        }
        
        foreach ($helpers as $helper) {
            $helper_file = APPPATH . 'helpers/' . $helper . '_helper.php';
            if (file_exists($helper_file) && !function_exists($helper)) {
                require_once $helper_file;
                $this->loaded_helpers[] = $helper;
            }
            
            // Also try CodeIgniter system helpers
            $system_helper_file = BASEPATH . 'helpers/' . $helper . '_helper.php';
            if (file_exists($system_helper_file)) {
                require_once $system_helper_file;
                $this->loaded_helpers[] = $helper;
            }
        }
        return true;
    }
    
    public function is_loaded($type) {
        // Return FALSE for form_validation since we don't need it for basic tests
        if ($type === 'form_validation') {
            return FALSE;
        }
        // Simple implementation for helper loading status
        if ($type === 'helper') {
            return $this->loaded_helpers;
        }
        return FALSE;
    }
}

// Store database config globally for CI_Controller
$GLOBALS['test_db_config'] = $db_config;

// Create a simplified CI controller base for testing
class CI_Controller {
    public $load;
    public $db;
    
    public function __construct() {
        $this->load = new MockLoader();
        $this->db = new RealDatabase($GLOBALS['test_db_config']);
    }
}

// Create a minimal CI session mock
class MockSession {
    private $userdata = ['section' => 1];
    
    public function userdata($key) {
        return isset($this->userdata[$key]) ? $this->userdata[$key] : null;
    }

    public function all_userdata() {
        return $this->userdata;
    }

    public function set_userdata($key, $value = null) {
        if (is_array($key)) {
            $this->userdata = array_merge($this->userdata, $key);
        } else {
            $this->userdata[$key] = $value;
        }
    }
    
    public function unset_userdata($key) {
        if (is_array($key)) {
            foreach ($key as $k) {
                unset($this->userdata[$k]);
            }
        } else {
            unset($this->userdata[$key]);
        }
    }

    public function set_flashdata($key, $value = null) {
        if (is_array($key)) {
            foreach ($key as $k => $v) {
                $this->userdata['flash:new:' . $k] = $v;
            }
        } else {
            $this->userdata['flash:new:' . $key] = $value;
        }
    }

    public function flashdata($key) {
        return isset($this->userdata['flash:old:' . $key]) ? $this->userdata['flash:old:' . $key] : null;
    }
}

// Create minimal gvvmetadata mock
class MockGvvMetadata {
    public function store_table($name, $data, $query = '') {
        // Mock metadata storage
        return true;
    }
}

// Mock config for CodeIgniter
class MockConfig {
    private $config = array();

    public function load($file, $use_sections = FALSE, $fail_gracefully = FALSE) {
        // Load the actual config file
        $config_file = APPPATH . 'config/' . $file . '.php';
        $commun = file_exists($config_file);
        if ($commun) {
            $config = array(); // Initialize to capture config from included file
            include($config_file);
            if (isset($config) && is_array($config)) {
                if ($use_sections) {
                    $this->config[$file] = $config;
                } else {
                    $this->config = array_merge($this->config, $config);
                }
            }
        }
        // Le fichier du club peut exister sans fichier commun de même nom
        if ($this->load_club($file, $use_sections) || $commun) {
            return TRUE;
        }
        return $fail_gracefully ? FALSE : TRUE;
    }

    /**
     * En hébergement commun, le fichier du club testé complète et remplace,
     * clé par clé, le fichier commun, comme dans l'application (MY_Config) :
     * les tests voient la configuration réelle du club (module de
     * facturation…).
     *
     * @return bool TRUE si le club a ce fichier de configuration
     */
    private function load_club($file, $use_sections) {
        if (!class_exists('Contexte_club', false)) {
            return FALSE;
        }
        $contexte = Contexte_club::actuel();
        if (!$contexte->est_heberge() || !preg_match('/^[a-z0-9_]+$/', $file)) {
            return FALSE;
        }
        $fichier = $contexte->repertoire_club() . 'config/' . $file . '.php';
        if (!is_file($fichier)) {
            return FALSE;
        }
        $config = NULL;
        include $fichier;
        if (!is_array($config)) {
            return FALSE;
        }
        if ($use_sections) {
            $this->config[$file] = array_merge($this->config[$file] ?? array(), $config);
        } else {
            $this->config = array_merge($this->config, $config);
        }
        return TRUE;
    }

    public function set_item($item, $value) {
        $this->config[$item] = $value;
    }

    public function item($item, $index = '') {
        if ($index == '') {
            if (isset($this->config[$item])) {
                return $this->config[$item];
            }
        } else {
            if (isset($this->config[$index][$item])) {
                return $this->config[$index][$item];
            }
        }

        // Fallback defaults
        switch($item) {
            case 'theme':
                return 'binary-news';
            case 'base_url':
                return 'http://localhost/gvv2/';
            case 'index_page':
                return 'index.php';
            case 'compression':
                // Return compression config for File_compressor
                return [
                    'enabled' => true,
                    'min_size' => 102400, // 100KB
                    'min_ratio' => 0.10,
                    'image_max_width' => 1600,
                    'image_max_height' => 1200,
                    'image_quality' => 85,
                    'pdf_quality' => 'ebook',
                    'ghostscript_path' => 'gs'
                ];
            default:
                return '';
        }
    }
}

// Mock Lang class
class MockLang {
    public function load($file) {
        // Mock language file loading
        return true;
    }

    public function line($key) {
        // Return mock translation
        return $key;
    }
}

// Fonction de system/core/Common.php utilisée par la bibliothèque Email
if (!function_exists('is_php')) {
    function is_php($version = '5.0.0') {
        return version_compare(PHP_VERSION, (string) $version, '>=');
    }
}

// Mock Input class
class MockInput {
    /** Comme CI_Input : les tests s'exécutent en ligne de commande */
    public function is_cli_request() {
        return TRUE;
    }

    public function ip_address() {
        return '127.0.0.1';
    }

    public function post($key = NULL, $xss_clean = FALSE) {
        return isset($_POST[$key]) ? $_POST[$key] : NULL;
    }

    public function get($key = NULL, $xss_clean = FALSE) {
        return isset($_GET[$key]) ? $_GET[$key] : NULL;
    }

    public function cookie($key = NULL, $xss_clean = FALSE) {
        return isset($_COOKIE[$key]) ? $_COOKIE[$key] : NULL;
    }

    public function is_ajax_request() {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
               strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
    }
}

// Mock DX_Auth class for authentication
class MockDxAuth {
    public function get_username() {
        return 'test_user';
    }

    public function get_user_id() {
        return 1;
    }

    public function is_logged_in() {
        return TRUE;
    }

    public function is_admin() {
        return FALSE;
    }
}

// Create a mock CI instance
class MockCI {
    public $load;
    public $db;
    public $session;
    public $config;
    public $lang;
    public $input;
    public $dx_auth;

    public function __construct() {
        $this->load = new MockLoader();
        $this->db = new RealDatabase($GLOBALS['test_db_config']);
        $this->session = new MockSession();
        $this->config = new MockConfig();
        $this->lang = new MockLang();
        $this->input = new MockInput();
        $this->dx_auth = new MockDxAuth();
    }
}

// Set up the global CI instance
global $CI;
$CI = new MockCI();

// Ensure get_instance() function works
if (!function_exists('get_instance')) {
    function &get_instance() {
        global $CI;
        return $CI;
    }
}

// Create a mock CI_Model base class BEFORE loading models
if (!class_exists('CI_Model')) {
    class CI_Model {
        public function __construct() {
            // Mock constructor
        }
        
        public function __get($key) {
            $CI = get_instance();
            return $CI->$key;
        }
    }
}

// Load log_helper for gvv_debug, gvv_info, gvv_error functions
require_once APPPATH . 'helpers/log_helper.php';

// Load validation_helper for date_ht2db() function used by ecritures_model
require_once APPPATH . 'helpers/validation_helper.php';

// Chemins des fichiers du club (autoloadé par l'application)
require_once APPPATH . 'helpers/gvv_paths_helper.php';

// Critères de filtrage des listes (autoloadé par l'application)
require_once APPPATH . 'helpers/filtre_helper.php';

// Add log_message function for log_helper
if (!function_exists('log_message')) {
    function log_message($level, $message, $php_error = FALSE) {
        // Write to actual log file like CodeIgniter does, in the club's log
        // directory (created if missing)
        $log_path = gvv_log_path();

        $filepath = $log_path . 'log-' . date('Y-m-d') . '.php';

        // Create log file header if file doesn't exist
        if (!file_exists($filepath)) {
            $newfile = TRUE;
            $message_header = "<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>\n\n";
        } else {
            $newfile = FALSE;
            $message_header = '';
        }

        // Format log message
        $level = strtoupper($level);
        $log_line = $level . ' - ' . date('Y-m-d H:i:s') . ' --> ' . $message . "\n";

        // Write to log file
        if ($fp = @fopen($filepath, 'a')) {
            flock($fp, LOCK_EX);
            fwrite($fp, $message_header . $log_line);
            flock($fp, LOCK_UN);
            fclose($fp);

            // Comme CI_Log (FILE_WRITE_MODE) : le serveur web doit pouvoir
            // écrire dans le journal du jour, même créé par la suite de tests
            @chmod($filepath, 0666);
            return TRUE;
        }

        return FALSE;
    }
}

// Load the Common_model
require_once APPPATH . 'models/common_model.php';

// Load the Configuration_model (needed by ConfigurationModelMySqlTest)
require_once APPPATH . 'models/configuration_model.php';

// Create a mock Common_Model that works with our mock database
class TestCommonModel {
    public $table;
    protected $primary_key = 'id';
    protected $db;
    protected $gvvmetadata;
    private static $mock_data = [];
    private static $next_id = 1;
    
    public function __construct() {
        $this->db = get_instance()->db;
        $this->gvvmetadata = new MockGvvMetadata();
    }
    
    public function save($data) {
        if (isset($data['id']) && $data['id'] > 0) {
            // Update existing record
            $id = $data['id'];
            self::$mock_data[$id] = $data;
            return $id;
        } else {
            // Insert new record
            $id = self::$next_id++;
            $data['id'] = $id;
            self::$mock_data[$id] = $data;
            return $id;
        }
    }
    
    public function get_by_id($field, $value) {
        foreach (self::$mock_data as $record) {
            if ($record[$field] == $value) {
                return $record;
            }
        }
        return [];
    }
    
    public function delete($id) {
        if (isset(self::$mock_data[$id])) {
            unset(self::$mock_data[$id]);
            return true;
        }
        return false;
    }
    
    public function select_page($nb = 1000, $debut = 0) {
        $result = array_values(self::$mock_data);
        foreach ($result as &$row) {
            $row['image'] = $row['nom'];
            $row['nom_parent'] = 'Mock Parent';
        }
        return $result;
    }
    
    public static function clear_mock_data() {
        self::$mock_data = [];
        self::$next_id = 1;
    }
}

// Load and mock the Categorie_model
require_once APPPATH . 'models/categorie_model.php';

class TestCategorieModel extends TestCommonModel {
    public $table = 'categorie';
    
    public function image($key) {
        if ($key == "") return "";
        
        $vals = $this->get_by_id('id', $key);
        if (array_key_exists('nom', $vals)) {
            return $vals['nom'];
        } else {
            return "catégorie inconnu $key";
        }
    }
    
    public function select_page($nb = 1000, $debut = 0) {
        $result = parent::select_page($nb, $debut);
        
        // Add mock parent data for joined results
        foreach ($result as &$row) {
            $row['nom_parent'] = 'Root Category';
        }
        
        return $result;
    }
}

// Clean up temporary database config if we created it
if (isset($temp_db_config_created) && $temp_db_config_created) {
    register_shutdown_function(function() use ($db_config_file) {
        if (file_exists($db_config_file)) {
            unlink($db_config_file);
        }
    });
}

// Initialize test logger
require_once APPPATH . 'tests/integration/TestLogger.php';
TestLogger::init('integration_tests');
TestLogger::cleanup(10); // Keep only last 10 log files

/**
 * Protection CSRF : en-têtes à joindre aux requêtes HTTP POST envoyées à
 * gvv.net par les tests (connexion, formulaires). Le serveur compare le jeton
 * du cookie gvv_csrf_cookie à celui de l'en-tête X-CSRF-Token, comme pour le
 * navigateur (assets/javascript/csrf.js).
 *
 * @param string|null $cookie Cookies déjà envoyés (session), ou NULL
 * @return string Lignes d'en-tête terminées par \r\n
 */
if (!function_exists('gvv_test_csrf_headers')) {
    function gvv_test_csrf_headers($cookie = null)
    {
        $token = md5('gvv-phpunit-csrf');
        $cookies = trim((string) $cookie);
        $cookies = ($cookies === '' ? '' : rtrim($cookies, '; ') . '; ') . 'gvv_csrf_cookie=' . $token;
        return "Cookie: " . $cookies . "\r\nX-CSRF-Token: " . $token . "\r\n";
    }
}

// Client HTTP commun des tests qui interrogent gvv.net
require_once APPPATH . 'tests/GvvTestHttp.php';

// Relevé et remise de colonnes pour les tests de migration
require_once APPPATH . 'tests/GvvTestColonnes.php';
require_once APPPATH . 'tests/GvvTestLignes.php';

// Documents obligatoires des membres créés par les tests d'alarmes
require_once APPPATH . 'tests/GvvTestDocuments.php';

// Ce que le club testé a ou n'a pas (sections, données)
require_once APPPATH . 'tests/GvvTestClub.php';
