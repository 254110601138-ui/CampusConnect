<?php
/**
 * Database class - lecturer-provided interface (all 8 original methods preserved).
 * Hardened for CampusConnect. Technical errors are logged privately, never shown.
 */
class Database
{
    private $db = null;
    private $servername;
    private $username;
    private $password;
    private $dbname;
    private $port;
    private $charset = 'utf8mb4';
    private $connected = false;

    /** Explicit allow-list of CampusConnect tables */
    private static $allowedTables = [
        'users', 'categories', 'events', 'registrations',
    ];

    /** Explicit allow-list of columns per table */
    private static $allowedColumns = [
        'users'         => ['id','full_name','email','password','role','created_at'],
        'categories'    => ['id','category_name'],
        'events'        => ['id','title','description','event_date','event_time',
                            'end_time','location','capacity','image','status',
                            'attendance_closed_at','category_id','created_by','created_at'],
        'registrations' => ['id','user_id','event_id','qr_code',
                            'attendance_status','registered_at'],
    ];

    public function __construct(
        $dbname = null,
        $username = null,
        $password = null,
        $servername = null,
        $port = null
    ) {
        // Explicit arguments take precedence; otherwise read environment
        // variables with safe local fallbacks (getenv(), never $_ENV).
        $envPassword = getenv('DB_PASS');

        $this->dbname     = $dbname     !== null ? $dbname
            : (getenv('DB_NAME') ?: 'campusconnect_db');
        $this->username   = $username   !== null ? $username
            : (getenv('DB_USER') ?: 'root');
        $this->password   = $password   !== null ? $password
            : ($envPassword !== false ? $envPassword : '');
        $this->servername = $servername !== null ? $servername
            : (getenv('DB_HOST') ?: '127.0.0.1');
        $this->port       = $port       !== null ? $port
            : (getenv('DB_PORT') ?: '3309');

        $dsn = "mysql:host={$this->servername};port={$this->port};"
             . "dbname={$this->dbname};charset={$this->charset}";

        try {
            $this->db = new PDO($dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $this->connected = true;
        } catch (PDOException $e) {
            $this->logError('connection', $e->getMessage());
            $this->db = null;
            $this->connected = false;
        }
    }

    /** Private logging only - never echoed to the browser */
    private function logError($context, $message)
    {
        @error_log(
            '[' . date('Y-m-d H:i:s') . "] [$context] $message" . PHP_EOL,
            0
        );
    }

    /** Log full technical detail, throw a safe generic message */
    private function fail($publicMessage, $context, $technical)
    {
        $this->logError($context, $technical);
        throw new RuntimeException($publicMessage);
    }

    private function requireConnection()
    {
        if (!$this->connected || $this->db === null) {
            throw new RuntimeException('Database connection is unavailable.');
        }
    }

    private function validateIdentifier($name, $table = null)
    {
        if (!is_string($name) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name)) {
            $this->fail('Invalid database identifier.', 'identifier',
                'Rejected: ' . (is_scalar($name) ? (string)$name : gettype($name)));
        }

        if ($table !== null) {
            if (!isset(self::$allowedColumns[$table])
                || !in_array($name, self::$allowedColumns[$table], true)) {
                $this->fail('Invalid column name.', 'identifier',
                    "Column '$name' not allowed in '$table'");
            }
        } elseif (!in_array($name, self::$allowedTables, true)) {
            $this->fail('Invalid table name.', 'identifier',
                "Table '$name' not in allow-list");
        }

        return $name;
    }

    private function buildConditions(array $where, array &$params, $table, $prefix = 'p')
    {
        if (empty($where)) {
            $this->fail('A filter condition is required.', 'condition',
                'Empty condition for table ' . $table);
        }

        $parts = [];
        $i = 0;

        foreach ($where as $key => $value) {
            $column = $this->validateIdentifier($key, $table);

            if ($value === null) {
                $parts[] = "`{$column}` IS NULL";
                continue;
            }

            $placeholder = ':' . $prefix . $i++;
            $parts[] = "`{$column}` = {$placeholder}";
            $params[$placeholder] = $value;
        }

        return implode(' AND ', $parts);
    }

    /**
     * sql() accepts ONLY a trusted, hard-coded template.
     * Enforced rules:
     *  - no quoted string literals  -> all strings must be bound
     *  - no numeric literals        -> all numbers (including LIMIT) must be bound
     *  - no comments or stacked statements
     *  - placeholder count must equal parameter count
     */
    private function assertSafeSqlTemplate($sql, array $params)
    {
        if (!is_string($sql) || trim($sql) === '') {
            $this->fail('Invalid query.', 'sql', 'Empty or non-string SQL template');
        }
        if (strpos($sql, "'") !== false || strpos($sql, '"') !== false) {
            $this->fail('Invalid query template.', 'sql',
                'Quoted literal found in SQL template');
        }
        if (preg_match('/(?<![\w:])\d+(?![\w])/', $sql)) {
            $this->fail('Invalid query template.', 'sql',
                'Numeric literal found in SQL template');
        }
        if (preg_match('/;|--|\/\*|#/', $sql)) {
            $this->fail('Invalid query template.', 'sql',
                'Statement separator or comment found');
        }
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $sql, $matches);
        if (count($matches[0]) !== count($params)) {
            $this->fail('Invalid query parameters.', 'sql',
                'Placeholder / parameter count mismatch');
        }
    }

    private function run($sql, array $params = [])
    {
        $this->requireConnection();

        try {
            $stmt = $this->db->prepare($sql);

            foreach ($params as $key => $value) {
                $type = PDO::PARAM_STR;
                if (is_int($value))       $type = PDO::PARAM_INT;
                elseif ($value === null)  $type = PDO::PARAM_NULL;
                elseif (is_bool($value))  $type = PDO::PARAM_BOOL;
                $stmt->bindValue($key, $value, $type);
            }

            $stmt->execute();
            return $stmt;
        } catch (PDOException $e) {
            $this->fail('Database operation failed.', 'query',
                $e->getMessage() . ' | template: ' . $sql);
        }
    }

    // ---------------- ORIGINAL 8 METHODS ----------------

    public function show($tabel)
    {
        $table = $this->validateIdentifier($tabel);
        return $this->run("SELECT * FROM `{$table}`")->fetchAll();
    }

    public function getWhere($tabel, $where)
    {
        $table = $this->validateIdentifier($tabel);
        $params = [];
        $conditions = $this->buildConditions($where, $params, $table);

        return $this->run("SELECT * FROM `{$table}` WHERE {$conditions}", $params)
                    ->fetchAll();
    }

    public function get($tabel, $where)
    {
        $table = $this->validateIdentifier($tabel);
        $params = [];
        $conditions = $this->buildConditions($where, $params, $table);

        return $this->run(
            "SELECT * FROM `{$table}` WHERE {$conditions} LIMIT 1",
            $params
        )->fetch();
    }

    /**
     * IMPORTANT: countWhere() with an EMPTY condition array counts ALL rows.
     * Example: countWhere('events', []) returns the total number of events.
     */
    public function countWhere($tabel, $where)
    {
        $table = $this->validateIdentifier($tabel);
        $params = [];
        $sql = "SELECT COUNT(*) FROM `{$table}`";

        if (!empty($where)) {
            $sql .= ' WHERE ' . $this->buildConditions($where, $params, $table);
        }

        return (int)$this->run($sql, $params)->fetchColumn();
    }

    public function del($tabel, $where)
    {
        $table = $this->validateIdentifier($tabel);
        $params = [];
        // Empty condition is rejected - "delete all rows" is impossible.
        $conditions = $this->buildConditions($where, $params, $table);

        return $this->run("DELETE FROM `{$table}` WHERE {$conditions}", $params)
                    ->rowCount();
    }

    public function insert($table, $data = [])
    {
        $table = $this->validateIdentifier($table);

        if (empty($data)) {
            $this->fail('No data supplied.', 'insert', 'Empty insert data');
        }

        $columns = [];
        $placeholders = [];
        $params = [];
        $i = 0;

        foreach ($data as $column => $value) {
            $col = $this->validateIdentifier($column, $table);
            $ph = ':v' . $i++;
            $columns[] = "`{$col}`";
            $placeholders[] = $ph;
            $params[$ph] = $value;
        }

        $sql = 'INSERT INTO `' . $table . '` ('
             . implode(', ', $columns) . ') VALUES ('
             . implode(', ', $placeholders) . ')';

        $this->run($sql, $params);
        return $this->db->lastInsertId();
    }

    public function save($tabel, $setvals = [], $condition = [])
    {
        $table = $this->validateIdentifier($tabel);

        if (empty($setvals)) {
            $this->fail('No values supplied.', 'save', 'Empty SET array');
        }
        // Empty condition is rejected - "update all rows" is impossible.
        if (empty($condition)) {
            $this->fail('A filter condition is required.', 'save',
                'Empty WHERE array');
        }

        $params = [];
        $setParts = [];
        $i = 0;

        foreach ($setvals as $column => $value) {
            $col = $this->validateIdentifier($column, $table);
            $ph = ':s' . $i++;
            $setParts[] = "`{$col}` = {$ph}";
            $params[$ph] = $value;
        }

        $where = $this->buildConditions($condition, $params, $table, 'w');
        $sql = "UPDATE `{$table}` SET " . implode(', ', $setParts)
             . " WHERE {$where}";

        return $this->run($sql, $params)->rowCount();
    }

    public function sql($sql, $params = [])
    {
        $this->assertSafeSqlTemplate($sql, $params);
        return $this->run($sql, $params)->fetchAll();
    }

    // ---------------- OPTIONAL HELPERS ----------------
    public function beginTransaction() { $this->requireConnection(); $this->db->beginTransaction(); }
    public function commit()          { $this->requireConnection(); $this->db->commit(); }
    public function rollBack()        { $this->requireConnection(); $this->db->rollBack(); }
    public function lastInsertId()    { $this->requireConnection(); return $this->db->lastInsertId(); }
    public function isConnected()     { return $this->connected; }
}
?>
