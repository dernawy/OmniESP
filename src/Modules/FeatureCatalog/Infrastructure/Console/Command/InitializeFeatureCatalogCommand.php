<?php


declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Infrastructure\Console\Command;

use App\Modules\FeatureCatalog\Application\Service\FeatureCatalogInitializationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Initializes the standard FeatureCatalog records.
 *
 * This command can safely be executed more than once. Existing records
 * are preserved and only missing categories and feature definitions
 * are created.
 */
#[AsCommand(name: 'app:feature-catalog:initialize', description: 'Initializes the standard FeatureCatalog categories and features.',)]
final class InitializeFeatureCatalogCommand extends Command
{
    /**
     * Creates the initialization command.
     */
    public function __construct(private readonly FeatureCatalogInitializationService $initializationService,) {
        parent::__construct();
    }

    /**
     * Executes FeatureCatalog initialization.
     */
    protected function execute(InputInterface $input, OutputInterface $output,): int {

        $io = new SymfonyStyle($input, $output);

        try {
            $result = $this->initializationService->initialize();
        }
        catch (\Throwable $exception) {
            $io->error('FeatureCatalog initialization failed: ' . $exception->getMessage());

            return Command::FAILURE;
        }

        $io->success('FeatureCatalog initialization completed.');

        $io->table(
            ['Record type', 'Created', 'Already existed'],
            [
                [
                    'Categories',
                    $result['categories_created'],
                    $result['categories_existing'],
                ],
                [
                    'Feature definitions',
                    $result['features_created'],
                    $result['features_existing'],
                ],
            ],
        );

        $io->note('New feature definitions remain in DRAFT until their parameter definitions and compatibility requirements are configured.');

        return Command::SUCCESS;
    }
}
