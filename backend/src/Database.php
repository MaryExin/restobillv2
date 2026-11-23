<?php

class Database
{
    /**
     * Added for PHP 8.2+ compatibility (avoid dynamic properties deprecation).
     */
    protected $host;
    protected $name;
    protected $password;
    protected $user;
    protected $port;
    protected $driver;
    protected $sqlitePath;


    private $conn = null;

    public function __construct(
        $host,
        $name,
        $user,
        $password,
        $driver = 'mysql',
        $sqlitePath = '',
        $port = null
    ) {
        $this->host = $host;
        $this->name = $name;
        $this->user = $user;
        $this->password = $password;
        // Keep legacy driver/sqlite arguments; the earlier installer also used
        // a numeric fifth argument for port, which remains accepted.
        if (is_int($driver) || (is_string($driver) && ctype_digit($driver))) {
            $port ??= $driver;
            $driver = 'mysql';
        }
        $this->driver = $driver;
        $this->sqlitePath = $sqlitePath;
        $localHost = $_ENV['DB_HOST'] ?? getenv('DB_HOST');
        $localUser = $_ENV['DB_USER'] ?? getenv('DB_USER');
        $configured = $port ?? ((string)$host === (string)$localHost && (string)$user === (string)$localUser
            ? ($_ENV['DB_PORT'] ?? (getenv('DB_PORT') ?: 3306)) : 3306);
        $this->port = filter_var($configured, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($this->port === false) throw new InvalidArgumentException('Invalid database port.');
    }

    public function getConnection(): PDO
    {
        if ($this->conn === null) {
            $dsn = $this->driver === 'sqlite' && $this->sqlitePath !== ''
                ? 'sqlite:' . $this->sqlitePath
                : "mysql:host={$this->host};port={$this->port};dbname={$this->name};charset=utf8";

            $this->conn = new PDO($dsn, $this->user, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        }

        return $this->conn;
    }
}
