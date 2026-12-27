<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Infrastructure\Console\Command;

use App\Modules\ProjectType\Application\Service\ProjectTypeCatalogInitializationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(name: 'app:project-type:initialize', description: 'Initializes the standard selectable project types.',)]
final class InitializeProjectTypeCatalogCommand extends Command
{
    public function __construct(private readonly ProjectTypeCatalogInitializationService $initializationService,) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output,): int {

        $io = new SymfonyStyle($input, $output);

        try {
            $result = $this->initializationService->initialize();
        }
        catch (Throwable $exception) {
            $io->error('Project type initialization failed: ' . $exception->getMessage());

            return Command::FAILURE;
        }

        $io->success('Project type catalog initialization completed.');

        $io->table(
            ['Result', 'Count'],
            [
                ['Project types created', $result['created']],
                ['Project types activated', $result['activated']],
                ['Project types already existing', $result['existing']],
                ['Selectable project types', $result['selectable']],
            ],
        );

        $io->note('Deprecated and archived project types are preserved and are not reactivated.');

        return Command::SUCCESS;
    }
}
