<?php

declare(strict_types=1);

namespace App\Tests\Modules\FeatureCatalog\Application\Service;

use App\Modules\FeatureCatalog\Application\Service\FeatureProviderManagementService;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureProvider;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureProviderType;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureSupportLevel;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureProviderRepositoryInterface;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;
use PHPUnit\Framework\TestCase;

final class FeatureProviderManagementServiceTest extends TestCase
{
    public function testItCreatesAProviderForASelectablePlatform(): void
    {
        $feature = $this->createMock(FeatureDefinition::class);

        $repository = $this->createMock(FeatureProviderRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByFeatureAndCode')
            ->with($feature, 'ESP32_PROVIDER')
            ->willReturn(null);

        $repository->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (FeatureProvider $provider): bool =>
                    $provider->getCode() === 'ESP32_PROVIDER'
                    && $provider->getPlatformCode() === 'ESP32'
                    && $provider->getName() === 'ESP32 provider',
            ));

        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $platformLookup->expects(self::once())
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(true);

        $service = new FeatureProviderManagementService($repository, $platformLookup);

        $provider = $service->create($feature, [
            'code' => 'esp32_provider',
            'name' => 'ESP32 provider',
            'providerType' => FeatureProviderType::cases()[0]->value,
            'platformCode' => 'esp32',
            'supportLevel' => FeatureSupportLevel::cases()[0]->value,
            'metadataJson' => '{}',
        ]);

        self::assertSame('ESP32_PROVIDER', $provider->getCode());
        self::assertSame('ESP32', $provider->getPlatformCode());
    }

    public function testItRejectsCreatingAProviderForANonSelectablePlatform(): void
    {
        $feature = $this->createMock(FeatureDefinition::class);

        $repository = $this->createMock(FeatureProviderRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByFeatureAndCode')
            ->with($feature, 'ESP32_PROVIDER')
            ->willReturn(null);
        $repository->expects(self::never())->method('save');

        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $platformLookup->expects(self::once())
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(false);

        $service = new FeatureProviderManagementService($repository, $platformLookup);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Platform "ESP32" does not exist or is not currently selectable.',
        );

        $service->create($feature, [
            'code' => 'ESP32_PROVIDER',
            'name' => 'ESP32 provider',
            'providerType' => FeatureProviderType::cases()[0]->value,
            'platformCode' => 'ESP32',
            'supportLevel' => FeatureSupportLevel::cases()[0]->value,
            'metadataJson' => '{}',
        ]);
    }

    public function testItDoesNotRevalidateAnUnchangedPlatformDuringUpdate(): void
    {
        $feature = $this->createMock(FeatureDefinition::class);

        $provider = new FeatureProvider(
            $feature,
            'ESP32_PROVIDER',
            'Original provider',
            FeatureProviderType::cases()[0],
            'ESP32',
            FeatureSupportLevel::cases()[0],
        );

        $repository = $this->createMock(FeatureProviderRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('save')
            ->with($provider);

        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $platformLookup->expects(self::never())->method('isSelectable');

        $service = new FeatureProviderManagementService($repository, $platformLookup);

        $service->update($provider, [
            'code' => 'ESP32_PROVIDER',
            'name' => 'Updated provider',
            'platformCode' => 'ESP32',
            'supportLevel' => FeatureSupportLevel::cases()[0]->value,
            'metadataJson' => '{}',
            'isEnabled' => true,
        ]);

        self::assertSame('ESP32', $provider->getPlatformCode());
        self::assertSame('Updated provider', $provider->getName());
        self::assertTrue($provider->isEnabled());
    }

    public function testItRequiresASelectablePlatformWhenChangingPlatform(): void
    {
        $feature = $this->createMock(FeatureDefinition::class);

        $provider = new FeatureProvider(
            $feature,
            'ESP32_PROVIDER',
            'Original provider',
            FeatureProviderType::cases()[0],
            'ESP32',
            FeatureSupportLevel::cases()[0],
        );

        $repository = $this->createMock(FeatureProviderRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $platformLookup->expects(self::once())
            ->method('isSelectable')
            ->with('STM32')
            ->willReturn(false);

        $service = new FeatureProviderManagementService($repository, $platformLookup);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Platform "STM32" does not exist or is not currently selectable.',
        );

        $service->update($provider, [
            'code' => 'ESP32_PROVIDER',
            'name' => 'Updated provider',
            'platformCode' => 'STM32',
            'supportLevel' => FeatureSupportLevel::cases()[0]->value,
            'metadataJson' => '{}',
            'isEnabled' => true,
        ]);
    }

    public function testItRejectsDuplicateProviderCodes(): void
    {
        $feature = $this->createMock(FeatureDefinition::class);
        $existingProvider = $this->createMock(FeatureProvider::class);

        $repository = $this->createMock(FeatureProviderRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByFeatureAndCode')
            ->with($feature, 'ESP32_PROVIDER')
            ->willReturn($existingProvider);
        $repository->expects(self::never())->method('save');

        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $platformLookup->expects(self::never())->method('isSelectable');

        $service = new FeatureProviderManagementService($repository, $platformLookup);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'A provider with this code already exists for this feature.',
        );

        $service->create($feature, [
            'code' => 'ESP32_PROVIDER',
            'name' => 'ESP32 provider',
            'providerType' => FeatureProviderType::cases()[0]->value,
            'platformCode' => 'ESP32',
            'supportLevel' => FeatureSupportLevel::cases()[0]->value,
            'metadataJson' => '{}',
        ]);
    }

    public function testItRejectsMetadataThatIsNotAJsonObject(): void
    {
        $feature = $this->createMock(FeatureDefinition::class);

        $repository = $this->createMock(FeatureProviderRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findByFeatureAndCode')
            ->willReturn(null);
        $repository->expects(self::never())->method('save');

        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $platformLookup->expects(self::once())
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(true);

        $service = new FeatureProviderManagementService($repository, $platformLookup);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Provider metadata must be a JSON object');

        $service->create($feature, [
            'code' => 'ESP32_PROVIDER',
            'name' => 'ESP32 provider',
            'providerType' => FeatureProviderType::cases()[0]->value,
            'platformCode' => 'ESP32',
            'supportLevel' => FeatureSupportLevel::cases()[0]->value,
            'metadataJson' => '[]',
        ]);
    }
}
