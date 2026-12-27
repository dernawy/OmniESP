<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Infrastructure\Console\Command;

use App\Modules\FeatureCatalog\Application\Service\FeatureParameterCatalogInitializationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Initializes the standard parameters for Internet Radio and MP3 Player.
 */
#[AsCommand(name: 'app:feature-catalog:initialize-parameters', description: 'Initializes standard parameters for the initial firmware features.',)]
final class InitializeFeatureParametersCommand extends Command
{
    public function __construct(private readonly FeatureParameterCatalogInitializationService $initializationService,) {
        parent::__construct();
    }

    /**
     * Executes the parameter catalog initialization.
     */
    protected function execute(InputInterface $input, OutputInterface $output,): int {
        $io = new SymfonyStyle($input, $output);

        try {
            $result = $this->initializationService->initialize();
        } catch (Throwable $exception) {
            $io->error('Feature parameter initialization failed: ' . $exception->getMessage());

            return Command::FAILURE;
        }

        $io->success('Feature parameter initialization completed.');

        $io->table(
            ['Result', 'Count'],
            [
                ['Parameters created', $result['parameters_created']],
                ['Parameters already existing', $result['parameters_existing']],
            ],
        );

        $io->note(
            'Feature definitions remain in DRAFT. They must be reviewed and configured before activation.',
        );

        return Command::SUCCESS;
    }
}
