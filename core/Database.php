<?php

class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        $conn = DB_CONNECTION;
        try {
            if ($conn === 'sqlite') {
                $dbPath = DB_DATABASE;
                // Se o caminho não for absoluto, transforma em absoluto a partir da raiz
                if (strpos($dbPath, '/') !== 0 && strpos($dbPath, ':\\') !== 1) {
                    $dbPath = ROOT . '/' . $dbPath;
                }
                
                // Garantir que a pasta exista
                $dir = dirname($dbPath);
                if (!is_dir($dir)) {
                    mkdir($dir, 0777, true);
                }

                $this->pdo = new PDO("sqlite:" . $dbPath);
            } else {
                $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_DATABASE . ";charset=utf8mb4";
                $this->pdo = new PDO($dsn, DB_USERNAME, DB_PASSWORD);
            }
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            self::ensureSchema($this->pdo);
            self::ensureAdmin($this->pdo);
        } catch (PDOException $e) {
            error_log("Database Error: " . $e->getMessage());
            die("Erro de conexão com o banco de dados. Verifique os logs.");
        }
    }

    // O SQLite de produção nasce vazio: o arquivo não vai no Git e o deploy não roda os SQL.
    public static function ensureSchema(PDO $pdo): void {
        $id = DB_CONNECTION === 'sqlite'
            ? 'INTEGER PRIMARY KEY AUTOINCREMENT'
            : 'INT AUTO_INCREMENT PRIMARY KEY';

        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id $id,
            username VARCHAR(191) NOT NULL UNIQUE,
            password_hash TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS posts (
            id $id,
            slug VARCHAR(191) NOT NULL UNIQUE,
            title TEXT NOT NULL,
            date TEXT NOT NULL,
            date_iso DATE,
            category TEXT,
            excerpt TEXT,
            content TEXT,
            reading_time INTEGER,
            status TEXT DEFAULT 'draft',
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS projects (
            id $id,
            slug VARCHAR(191) NOT NULL UNIQUE,
            title TEXT NOT NULL,
            category TEXT,
            year TEXT,
            image TEXT,
            description TEXT,
            long_description TEXT,
            technologies TEXT,
            url TEXT,
            status TEXT DEFAULT 'draft',
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_galleries (
            project_id INT NOT NULL PRIMARY KEY,
            mode VARCHAR(10) NOT NULL DEFAULT 'grid',
            images TEXT
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (name VARCHAR(191) NOT NULL PRIMARY KEY, value TEXT)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (ip VARCHAR(64) NOT NULL, attempted_at INTEGER NOT NULL)");
    }

    // Só cria o admin se a tabela estiver vazia e as duas variáveis existirem no .env.
    public static function ensureAdmin(PDO $pdo): void {
        $user = trim((string)(getenv('ADMIN_USERNAME') ?: ''));
        $pass = (string)(getenv('ADMIN_PASSWORD') ?: '');
        if ($user === '' || $pass === '') return;
        if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) return;
        $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)')
            ->execute([$user, password_hash($pass, PASSWORD_ARGON2ID)]);
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance->pdo;
    }
}
