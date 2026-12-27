<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Console;

use App\Modules\Deployment\Application\Contract\DeploymentRecoveryServiceInterface;
use App\Modules\Deployment\Application\Service\DeploymentRecoveryService;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:deployment:recover-stale', description: 'Recovers abandoned running deployment jobs.',)]
final class RecoverStaleDeploymentsCommand extends Command
{
    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT = 500;

    public function __construct(private readonly DeploymentRecoveryServiceInterface $recoveryService,) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of stale deployments to recover.', (string) self::DEFAULT_LIMIT,);
    }

    protected function execute(InputInterface $input, OutputInterface $output,): int {

        $io = new SymfonyStyle($input, $output);

        $limitValue = $input->getOption('limit');

        if (!is_string($limitValue) || !ctype_digit($limitValue)) {
            $io->error('The limit must be a positive integer.');

            return Command::INVALID;
        }

        $limit = (int) $limitValue;

        if ($limit < 1 || $limit > self::MAX_LIMIT) {

            $io->error(sprintf('The limit must be between 1 and %d.', self::MAX_LIMIT,));

            return Command::INVALID;
        }

        try {
            $recoveredIds = $this->recoveryService->recoverStaleDeployments($limit);
        }
        catch (\Throwable $exception) {

            $io->error('Deployment recovery failed: ' . $exception->getMessage(),);

            return Command::FAILURE;
        }

        if ($recoveredIds === []) {
            $io->success('No stale deployment jobs were found.');

            return Command::SUCCESS;
        }

        $io->success(sprintf('%d stale deployment(s) recovered.', count($recoveredIds),));

        $io->listing($recoveredIds);

        return Command::SUCCESS;
    }
}
