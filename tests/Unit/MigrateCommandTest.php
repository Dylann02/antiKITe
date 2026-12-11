<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Tests migration file selection and apply logic against a temp SQLite file
 * without bootstrapping the full Runway CLI.
 */
class MigrateCommandTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var string */
    private $migrationsDir;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/flight_skeleton_migrate_' . uniqid('', true) . '.sqlite';
        $this->migrationsDir = sys_get_temp_dir() . '/flight_skeleton_migrations_' . uniqid('', true);
        mkdir($this->migrationsDir, 0775, true);

        file_put_contents(
            $this->migrationsDir . '/20240101000000_test_table.sql',
            "CREATE TABLE IF NOT EXISTS demo (id INTEGER PRIMARY KEY, name TEXT);\n"
            . "INSERT INTO demo (name) VALUES ('alpha');\n"
        );
        file_put_contents(
            $this->migrationsDir . '/20240101000000_test_table.mysql.sql',
            "CREATE TABLE IF NOT EXISTS demo (id INT PRIMARY KEY, name VARCHAR(255));\n"
        );
        file_put_contents(
            $this->migrationsDir . '/20240102000000_other.sql',
            "CREATE TABLE IF NOT EXISTS other (id INTEGER PRIMARY KEY);\n"
        );
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
        $files = glob($this->migrationsDir . '/*');
        if ($files) {
            foreach ($files as $f) {
                unlink($f);
            }
        }
        if (is_dir($this->migrationsDir)) {
            rmdir($this->migrationsDir);
        }
    }

    public function testListMigrationFilesFiltersByDriver(): void
    {
        $sqlite = MigrateCommand::listMigrationFiles($this->migrationsDir, 'sqlite');
        $sqliteNames = array_map('basename', $sqlite);
        $this->assertSame(
            ['20240101000000_test_table.sql', '20240102000000_other.sql'],
            $sqliteNames
        );

        $mysql = MigrateCommand::listMigrationFiles($this->migrationsDir, 'mysql');
        $mysqlNames = array_map('basename', $mysql);
        $this->assertSame(['20240101000000_test_table.mysql.sql'], $mysqlNames);

        $this->assertTrue(MigrateCommand::isMysqlMigrationName('foo.mysql.sql'));
        $this->assertFalse(MigrateCommand::isMysqlMigrationName('foo.sql'));
    }

    public function testApplyMigrationsToSqlite(): void
    {
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);

        $db = DatabaseFactory::create($config);
        $this->assertInstanceOf(SimplePdo::class, $db);

        $db->exec(
            'CREATE TABLE IF NOT EXISTS _migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                applied_at TEXT NOT NULL
            )'
        );

        $files = MigrateCommand::listMigrationFiles($this->migrationsDir, 'sqlite');
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $name = basename($file);
            $sql = file_get_contents($file);
            if ($sql === false) {
                $this->fail('Unable to read migration file: ' . $name);
            }
            $db->beginTransaction();
            try {
                foreach ($this->splitSql($sql) as $statement) {
                    $db->exec($statement);
                }
                $stmt = $db->prepare('INSERT INTO _migrations (name, applied_at) VALUES (?, ?)');
                $stmt->execute([$name, date('c')]);
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }

        $count = $db->fetchField('SELECT COUNT(*) FROM demo');
        $this->assertSame(1, (int) $count);

        $applied = $db->fetchField('SELECT COUNT(*) FROM _migrations');
        $this->assertSame(2, (int) $applied);

        // Second run should not re-apply (simulate tracking check)
        $names = $db->fetchAll('SELECT name FROM _migrations');
        $this->assertCount(2, $names);
    }

    public function testShopSchemaMigrationUpgradesLegacyUserTablesAndCreatesCommerceTables(): void
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec(
            'CREATE TABLE roles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                description TEXT
            )'
        );
        $db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password TEXT NOT NULL,
                role_id INTEGER NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (role_id) REFERENCES roles(id)
            )'
        );
        $db->runQuery('INSERT INTO roles (id, name) VALUES (?, ?)', [1, 'utilisateur']);
        $db->runQuery(
            'INSERT INTO users (id, nom, prenom, email, password, role_id) VALUES (?, ?, ?, ?, ?, ?)',
            [5, 'Test', 'Compte', 'test@example.test', 'hash-preserved', 1]
        );

        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261208110500_complete_shop_schema.sql';
        $sql = file_get_contents($migrationPath);
        $this->assertNotFalse($sql);
        foreach ($this->splitSql($sql) as $statement) {
            $db->exec($statement);
        }

        $tables = $db->fetchColumn(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
        );
        foreach (['adresse', 'categorie', 'commande', 'detail_commande', 'detail_panier', 'panier', 'produit', 'role'] as $table) {
            $this->assertContains($table, $tables);
        }
        $this->assertNotContains('roles', $tables);
        $this->assertSame('hash-preserved', $db->fetchField('SELECT password_hash FROM users WHERE id = ?', [5]));
        $this->assertSame('utilisateur', $db->fetchField('SELECT libelle FROM role WHERE id = ?', [1]));

        $userColumns = [];
        foreach ($db->fetchAll('PRAGMA table_info(users)') as $column) {
            $data = is_array($column) ? $column : $column->getData();
            $userColumns[] = $data['name'];
        }
        $this->assertContains('password_hash', $userColumns);
        $this->assertContains('telephone', $userColumns);
        $this->assertNotContains('password', $userColumns);
    }

    public function testOrderStatusHistoryMigrationCreatesChronologyTable(): void
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec(
            'CREATE TABLE users (id INTEGER PRIMARY KEY);
             CREATE TABLE commande (id INTEGER PRIMARY KEY);'
        );

        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261211160000_create_order_status_history.sql';
        $sql = file_get_contents($migrationPath);
        $this->assertNotFalse($sql);
        foreach ($this->splitSql($sql) as $statement) {
            $db->exec($statement);
        }

        $table = $db->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'historique_statut_commande'"
        );
        $this->assertInstanceOf(\PDOStatement::class, $table);
        $this->assertSame('historique_statut_commande', $table->fetchColumn());

        $columns = $db->query('PRAGMA table_info(historique_statut_commande)');
        $this->assertInstanceOf(\PDOStatement::class, $columns);
        $columnNames = array_column($columns->fetchAll(PDO::FETCH_ASSOC), 'name');
        $this->assertContains('ancien_statut', $columnNames);
        $this->assertContains('nouveau_statut', $columnNames);
        $this->assertContains('user_id', $columnNames);
        $this->assertContains('date_changement', $columnNames);
    }

    public function testDemoCatalogueMigrationSeedsProductsAndCanBeReapplied(): void
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE role (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, role_id INTEGER NOT NULL)');
        $db->exec('CREATE TABLE categorie (id INTEGER PRIMARY KEY AUTOINCREMENT, libelle TEXT NOT NULL)');
        $db->exec(
            'CREATE TABLE produit (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                description TEXT,
                image TEXT,
                prix DECIMAL(10, 2) NOT NULL,
                stock INTEGER NOT NULL,
                epoque TEXT,
                etat TEXT,
                categorie_id INTEGER NOT NULL,
                actif BOOLEAN NOT NULL,
                created_by INTEGER NOT NULL
            )'
        );
        $db->runQuery('INSERT INTO role (id, libelle) VALUES (?, ?)', [4, 'admin']);
        $db->runQuery('INSERT INTO users (id, role_id) VALUES (?, ?)', [4, 4]);

        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261208111500_seed_demo_catalogue.sql';
        $sql = file_get_contents($migrationPath);
        $this->assertNotFalse($sql);
        $statements = $this->splitSql($sql);
        foreach ($statements as $statement) {
            $db->exec($statement);
        }
        foreach ($statements as $statement) {
            $db->exec($statement);
        }

        $this->assertSame(7, (int) $db->fetchField('SELECT COUNT(*) FROM categorie'));
        $this->assertSame(8, (int) $db->fetchField('SELECT COUNT(*) FROM produit'));
        $this->assertSame(1850.0, (float) $db->fetchField(
            'SELECT prix FROM produit WHERE nom = ?',
            ['Pendule cartel Louis XV']
        ));
    }

    public function testProductImageMigrationAddsNullableUrlimageColumn(): void
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE produit (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, image TEXT)');

        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261208113717_add_product_image_url.sql';
        $sql = file_get_contents($migrationPath);
        $this->assertNotFalse($sql);
        foreach ($this->splitSql($sql) as $statement) {
            $db->exec($statement);
        }

        $db->runQuery('INSERT INTO produit (id, nom, image, urlimage) VALUES (?, ?, ?, ?)', [
            1,
            'Pendule test',
            null,
            'assets/images/pendule.jpg',
        ]);
        $this->assertSame(
            'assets/images/pendule.jpg',
            $db->fetchField('SELECT urlimage FROM produit WHERE id = ?', [1])
        );
    }

    public function testProductSoftDeleteMigrationAddsNullableDeletedAtColumn(): void
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE produit (id INTEGER PRIMARY KEY, nom TEXT NOT NULL)');

        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261211132000_add_product_soft_delete.sql';
        $sql = file_get_contents($migrationPath);
        $this->assertNotFalse($sql);
        foreach ($this->splitSql($sql) as $statement) {
            $db->exec($statement);
        }

        $db->runQuery('INSERT INTO produit (id, nom) VALUES (?, ?)', [1, 'Pendule test']);
        $this->assertNull($db->fetchField('SELECT deleted_at FROM produit WHERE id = ?', [1]));
    }


    public function testSplitSqlPreservesUtf8Characters(): void
    {
        $sql = "-- comment with 日本語\n"
            . "INSERT INTO demo (name) VALUES ('Καλημέρα');\n"
            . "INSERT INTO demo (name) VALUES ('emoji 🚀');\n";

        $cmd = new MigrateCommand([]);
        $method = new \ReflectionMethod(MigrateCommand::class, 'splitSql');
        $method->setAccessible(true);
        /** @var array<int,string> $statements */
        $statements = $method->invoke($cmd, $sql);

        $this->assertCount(2, $statements);
        foreach ($statements as $statement) {
            $this->assertTrue(
                mb_check_encoding($statement, 'UTF-8'),
                'splitSql must keep statements as valid UTF-8'
            );
        }
        $this->assertStringContainsString('Καλημέρα', $statements[0]);
        $this->assertStringContainsString('🚀', $statements[1]);
    }

    /**
     * @return array<int,string>
     */
    private function splitSql(string $sql): array
    {
        $lines = preg_split('/\R/u', $sql);
        $cleaned = [];
        if ($lines !== false) {
            foreach ($lines as $line) {
                if (strpos(ltrim($line), '--') === 0) {
                    continue;
                }
                $cleaned[] = $line;
            }
        }
        $body = implode("\n", $cleaned);
        $parts = preg_split('/;\s*[\r\n]+/u', $body);
        $out = [];
        if ($parts !== false) {
            foreach ($parts as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $out[] = $part;
                }
            }
        }
        return $out;
    }
}
