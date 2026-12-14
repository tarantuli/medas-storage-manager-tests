<?php

declare(strict_types=1);

namespace Medas\StorageManagerTests;

use Medas\EntityManager\EntityManager;
use Medas\MigrationBuilder\{
    MigrationFactory,
    MigrationFactory\MigrationStoreFileBuilder,
    MigrationFactory\Settings
};
use Medas\StorageManager\{
    Interfaces\Storage,
    Interfaces\StorageController,
    Interfaces\Store,
    Migrations\MigrationManager
};

trait TestStorage
{
    abstract protected function storage(): Storage;

    abstract protected function store(string $name): Store;

    abstract protected function controller(): StorageController;

    private EntityManager $entityManager;

    protected function entityManager(): EntityManager
    {
        if (!isset($this->entityManager)) {
            $this->entityManager = service(EntityManager::class);
        }

        return $this->entityManager;
    }

    protected function createMigrationClassContent(string $directory): string|null
    {
        $buildManager = service(MigrationFactory::class);
        $path = __DIR__ . '/Entities/' . $directory;
        $realDirectory = realpath($path);

        if ($realDirectory === false) {
            throw new Exceptions\DirectoryDoesNotExist($path);
        }

        $settings = new Settings([$realDirectory], $path);

        return $buildManager->createMigrationClassCode($settings)->classCode;
    }

    protected function executeMigration(string $migration): void
    {
        preg_match('/class (Migration\d+)/', $migration, $match);

        if (!array_key_exists(1, $match)) {
            throw new Exceptions\FailedToReadClassNameFromMigrationContent($migration);
        }

        // Inside the working directory, which file-system's allowed-base-paths permits by default
        $directory = getcwd()
            . DIRECTORY_SEPARATOR
            . 'var'
            . DIRECTORY_SEPARATOR
            . 'medas-test-migrations';

        $fileName = $directory . DIRECTORY_SEPARATOR . $match[1] . '.php';

        // Prepare the migration test directory
        if (!file_exists($directory)) {
            mkdir($directory, recursive: true);
        }
        else {
            foreach (glob($directory . DIRECTORY_SEPARATOR . '*') as $existingFile) {
                unlink($existingFile);
            }
        }

        // Execute the migration, without printing the executed migrations into the test output
        ob_start();

        try {
            file_put_contents($fileName, $migration);

            // Without it, a test that runs first on an empty storage fails, because there is
            // no migrations store to register the execution in; once the store exists, the
            // migration manager skips it
            service(MigrationStoreFileBuilder::class)->ensureFileExists($directory);

            $manager = service(MigrationManager::class);

            $manager->migrate($directory);
        }
        finally {
            ob_end_clean();

            foreach (glob($directory . DIRECTORY_SEPARATOR . '*') as $executedFile) {
                unlink($executedFile);
            }

            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }
}
