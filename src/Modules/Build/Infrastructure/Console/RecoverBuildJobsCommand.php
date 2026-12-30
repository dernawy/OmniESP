<?php

declare(strict_types=1);

namespace App\Modules\Build\Infrastructure\Console;

use App\Modules\Build\Application\Service\BuildJobRecoveryService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(
    name: 'app:build:recover',
    description: 'Recovers interrupted build jobs and redispatches queued jobs.',
)]
final class RecoverBuildJobsCommand extends Command
{
    public function __construct(private readonly BuildJobRecoveryService $recoveryService,) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output,): int {

        $io = new SymfonyStyle($input, $output);

        try {
            $result = $this->recoveryService->recoverAndDispatch();
        }
        catch (Throwable $exception) {

            $io->error('Build job recovery failed: ' . $exception->getMessage(),);

            return Command::FAILURE;
        }

        $io->success('Build job recovery completed.');

        $io->table(['Metric', 'Count'], [['Stale jobs marked failed', $result['recovered']], ['Jobs dispatched', $result['dispatched']], ['Dispatch failures', $result['dispatch_failed']],],);

        return $result['dispatch_failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
