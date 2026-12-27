<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Infrastructure\Console\Command;

use App\Modules\PlatformCatalog\Application\Service\PlatformDefinitionManagementService;
use App\Modules\PlatformCatalog\Application\Service\PlatformDefinitionQuery;
use App\Modules\PlatformCatalog\Domain\Enum\PlatformStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:platform-catalog:initialize-esp32', description: 'Registers and activates the ESP32 platform in PlatformCatalog.',)]
final class InitializeEsp32PlatformCommand extends Command
{
    public function __construct(private readonly PlatformDefinitionManagementService $managementService, private readonly PlatformDefinitionQuery $platformQuery,) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output,): int {

        $io = new SymfonyStyle($input, $output);

        try {

            $platform = $this->platformQuery->findByCode('ESP32');

            if ($platform === null) {
                $platform = $this->managementService->create('ESP32', 'Espressif ESP32', 'Xtensa / RISC-V', 'Espressif ESP32 microcontroller platform. ' . 'Initial firmware target: ESP32 with PlatformIO and Arduino.',);

                $io->text('ESP32 platform registered.');
            }
            else
            {
                $io->text('ESP32 platform already exists.');
            }

            if ($platform->getStatus() === PlatformStatus::DRAFT || $platform->getStatus() === PlatformStatus::DISABLED) {
                $platform = $this->managementService->activate($platform->getId(),);

                $io->text('ESP32 platform activated.');
            }

            if ($platform->getStatus() !== PlatformStatus::ACTIVE) {

                $io->error(sprintf('ESP32 exists but is not selectable. Current status: %s.', $platform->getStatus()->value,));

                return Command::FAILURE;
            }
        }
        catch (\Throwable $exception) {
            $io->error('ESP32 platform initialization failed: ' . $exception->getMessage(),);

            return Command::FAILURE;
        }

        $io->success('ESP32 is registered and active in PlatformCatalog.',);

        return Command::SUCCESS;
    }
}
