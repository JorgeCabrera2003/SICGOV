<?php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Database\Seeders\SecuritySeeder;
use App\Database\Seeders\BusinessSeeder;
use App\Database\Seeders\PermisosSeeder;
use Dotenv\Dotenv;

class TestDatabaseInstaller
{
    private PDO $rawDb;
    private PDO $dbBusiness;
    private PDO $dbSecurity;
    private string $dbSystem;
    private string $dbUsers;

    private static function env(string $key, string $default = ''): string
    {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        return ($val !== false && $val !== null && $val !== '') ? (string)$val : $default;
    }

    public function __construct()
    {
        $dotenv = Dotenv::createImmutable(__DIR__ . '/../');
        $dotenv->safeLoad();

        $host = self::env('DB_HOST', 'localhost');
        $port = self::env('DB_PORT', '3306');
        $user = self::env('DB_USER', 'root');
        $pass = $_ENV['DB_PASS'] ?? $_SERVER['DB_PASS'] ?? (getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '');

        $this->dbSystem = 'goobv-sistema-test';
        $this->dbUsers = 'goobv-usuarios-test';

        $this->rawDb = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);
    }

    public function run(): void
    {
        echo "=== Preparando Bases de Datos de Pruebas ===\n";

        // 1. Asegurar y limpiar esquemas de test (evitando DROP DATABASE que falla en MariaDB 10.4 Windows)
        echo "[1/4] Preparando bases de datos '{$this->dbSystem}' y '{$this->dbUsers}'...\n";
        $this->rawDb->exec("CREATE DATABASE IF NOT EXISTS `{$this->dbUsers}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;");
        $this->rawDb->exec("CREATE DATABASE IF NOT EXISTS `{$this->dbSystem}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;");

        // 2. Conectar a las bases de datos de prueba
        $host = self::env('DB_HOST', 'localhost');
        $port = self::env('DB_PORT', '3306');
        $user = self::env('DB_USER', 'root');
        $pass = $_ENV['DB_PASS'] ?? $_SERVER['DB_PASS'] ?? (getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '');

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $this->dbBusiness = new PDO("mysql:host=$host;port=$port;dbname={$this->dbSystem};charset=utf8mb4", $user, $pass, $options);
        $this->dbSecurity = new PDO("mysql:host=$host;port=$port;dbname={$this->dbUsers};charset=utf8mb4", $user, $pass, $options);

        $this->purgeSchemaObjects($this->dbSecurity, $this->dbUsers);
        $this->purgeSchemaObjects($this->dbBusiness, $this->dbSystem);

        // 3. Ejecutar Migraciones SQL
        echo "[2/4] Ejecutando migraciones SQL...\n";
        $this->executeSQLFile($this->dbBusiness, __DIR__ . '/migrations/goobv-sistema.sql', "Sistema");
        $this->executeSQLFile($this->dbSecurity, __DIR__ . '/migrations/goobv-usuarios.sql', "Usuarios");

        // 4. Ejecutar Seeders
        echo "[3/4] Ejecutando Seeder de Negocio...\n";
        $this->dbBusiness->beginTransaction();
        try {
            $businessSeeder = new BusinessSeeder($this->dbBusiness);
            $businessSeeder->run();
            $this->dbBusiness->commit();
        } catch (\Throwable $e) {
            $this->dbBusiness->rollBack();
            throw $e;
        }

        echo "[4/4] Ejecutando Seeders de Seguridad y Permisos...\n";
        $securitySeeder = new SecuritySeeder($this->dbSecurity);
        $securitySeeder->run();

        $permisosSeeder = new PermisosSeeder($this->dbSecurity);
        $permisosSeeder->run();

        echo "=== Bases de datos de prueba listas con exito ===\n";
    }

    private function purgeSchemaObjects(PDO $db, string $dbName): void
    {
        $db->exec('SET FOREIGN_KEY_CHECKS = 0');
        $stmt = $db->query('SHOW FULL TABLES');
        foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
            [$tableName, $tableType] = $row;
            $safeName = '`' . str_replace('`', '``', $tableName) . '`';
            if (strtoupper((string)$tableType) === 'VIEW') {
                $db->exec("DROP VIEW IF EXISTS {$safeName}");
            } else {
                $db->exec("DROP TABLE IF EXISTS {$safeName}");
            }
        }
        $procStmt = $db->prepare('SHOW PROCEDURE STATUS WHERE Db = ?');
        $procStmt->execute([$dbName]);
        foreach ($procStmt->fetchAll(PDO::FETCH_ASSOC) as $proc) {
            $safeProc = '`' . str_replace('`', '``', $proc['Name']) . '`';
            $db->exec("DROP PROCEDURE IF EXISTS {$safeProc}");
        }
        $funcStmt = $db->prepare('SHOW FUNCTION STATUS WHERE Db = ?');
        $funcStmt->execute([$dbName]);
        foreach ($funcStmt->fetchAll(PDO::FETCH_ASSOC) as $func) {
            $safeFunc = '`' . str_replace('`', '``', $func['Name']) . '`';
            $db->exec("DROP FUNCTION IF EXISTS {$safeFunc}");
        }
        $db->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function executeSQLFile(PDO $db, string $archivo, string $nombreModulo): void
    {
        if (!file_exists($archivo)) {
            throw new Exception("Archivo SQL no encontrado: $archivo");
        }

        $sql = file_get_contents($archivo);
        $sql = str_replace(['{{DB_SYSTEM}}', '{{DB_SECURITY}}'], [$this->dbSystem, $this->dbUsers], $sql);

        $statements = $this->splitSQLStatements($sql);

        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }

            $db->exec($statement);
        }
    }

    private function splitSQLStatements(string $sql): array
    {
        $delimiter = ';';
        $statements = [];
        $current = '';

        $lines = preg_split('/\r\n|\n|\r/', $sql);

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
                $current .= $line . "\n";
                continue;
            }

            if (stripos($trimmed, 'DELIMITER ') === 0) {
                $delimiter = trim(substr($trimmed, strlen('DELIMITER ')));
                continue;
            }

            $current .= $line . "\n";

            if ($delimiter !== '' && str_ends_with(rtrim($current), $delimiter)) {
                $statements[] = substr(trim($current), 0, -strlen($delimiter));
                $current = '';
            }
        }

        if (trim($current) !== '') {
            $statements[] = trim($current);
        }

        return $statements;
    }
}

if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $installer = new TestDatabaseInstaller();
    $installer->run();
}
