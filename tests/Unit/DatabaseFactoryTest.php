<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use PDO;
use PHPUnit\Framework\TestCase;

class DatabaseFactoryTest extends TestCase
{
    public function testRelativeSqlitePathIsResolvedFromProjectRoot(): void
    {
        $relativePath = 'tests' . DIRECTORY_SEPARATOR . 'Unit' . DIRECTORY_SEPARATOR
            . 'database_factory_' . bin2hex(random_bytes(6)) . '.sqlite';
        $projectRoot = dirname(__DIR__, 2);
        $databasePath = $projectRoot . DIRECTORY_SEPARATOR . $relativePath;
        $workingDirectory = getcwd();

        if ($workingDirectory === false) {
            $this->fail('Unable to determine the current working directory.');
        }

        try {
            $this->assertTrue(chdir(sys_get_temp_dir()));

            $db = DatabaseFactory::create(new Config([
                'database' => [
                    'driver' => 'sqlite',
                    'file_path' => $relativePath,
                ],
            ]));

            $this->assertSame('sqlite', $db->getAttribute(PDO::ATTR_DRIVER_NAME));
            $this->assertFileExists($databasePath);
            unset($db);
        } finally {
            chdir($workingDirectory);
            if (is_file($databasePath)) {
                unlink($databasePath);
            }
        }
    }
}
