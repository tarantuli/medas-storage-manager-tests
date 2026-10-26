<?php

declare(strict_types=1);

namespace Medas\StorageManagerTests\Integration;

use Medas\ConfigOptions\OptionController;
use Medas\Console\Commands\CommandInput;
use Medas\Core\Interfaces\ConfigManager;
use Medas\EntityManager\ConfigOptions\EntityDirectories;
use Medas\MigrationBuilder\ConsoleCommands\MakeMigrationCommand;
use Medas\StorageManager\{
    ConfigOptions\MigrationDirectory,
    ConsoleCommands\MigrateCommand,
    Migrations\MigrationManager
};
use Medas\StorageManagerTests\TestStorage;

trait ConsoleCommandsTest
{
    use TestStorage;

    private mixed $originalEntityDirectories;

    public function testMakeMigrationCommand(): void
    {
        $this->controller()->deleteStore($this->store('new_stored_entities'));

        $initialCount = count($this->migrationFiles());

        try {
            $this->makeMigration();

            self::assertCount($initialCount + 1, $this->migrationFiles());
        }
        finally {
            $this->cleanUp();
        }
    }

    public function testMigrateCommand(): void
    {
        $aPriori = service(MigrationManager::class)->processedMigrations();

        try {
            $this->makeMigration();

            // Without printing the executed migrations into the test output
            ob_start();

            try {
                service(MigrateCommand::class)->process(new CommandInput([], []));
            }
            finally {
                ob_end_clean();
            }

            $processed = array_filter(
                array_diff(service(MigrationManager::class)->processedMigrations(), $aPriori),
                fn(string $migration) => !$this->isMigrationStoreMigration($migration)
            );

            self::assertCount(1, $processed);
        }
        finally {
            $this->cleanUp();
        }
    }

    /**
     * The migration files, without the one creating the migrations store: it is generated
     * along with the first migration in a directory and only runs while the store is missing
     *
     * @return string[]
     */
    private function migrationFiles(): array
    {
        return array_filter(
            glob($this->getDirectory() . '/*'),
            fn(string $file) => !$this->isMigrationStoreMigration(basename($file, '.php'))
        );
    }

    private function isMigrationStoreMigration(string $migration): bool
    {
        return str_ends_with($migration, 'Migration00000000000000000000');
    }

    private function makeMigration(): void
    {
        $this->setMigrationEntityDirectory();

        ob_start();

        service(MakeMigrationCommand::class)->process(new CommandInput([], []));

        ob_end_clean();
    }

    private function setMigrationEntityDirectory(): void
    {
        $configManager = service(ConfigManager::class);
        $optionController = service(OptionController::class);
        $path = $optionController->getPath(service(EntityDirectories::class));

        $this->originalEntityDirectories = $configManager->hasValue($path)
            ? $configManager->getValue($path)
            : null;

        $configManager->setValue($path, [realpath(__DIR__ . '/../Entities/Migrations')]);
    }

    private function cleanUp(): void
    {
        $path = service(OptionController::class)->getPath(service(EntityDirectories::class));

        if ($this->originalEntityDirectories) {
            service(ConfigManager::class)->setValue($path, $this->originalEntityDirectories);
        }

        foreach (glob($this->getDirectory() . '/*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function getDirectory(): string
    {
        return service(OptionController::class)->getValue(service(MigrationDirectory::class));
    }
}
