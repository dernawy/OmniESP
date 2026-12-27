<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureProvider;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureProviderType;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureSupportLevel;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureProviderRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\ValueObject\FeatureProviderMetadata;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;
use InvalidArgumentException;
use JsonException;
use stdClass;

final class FeatureProviderManagementService
{
    public function __construct(private readonly FeatureProviderRepositoryInterface $providerRepository, private readonly PlatformLookupInterface $platformLookup,) {
    }

    /**
     * Creates a provider for a feature.
     *
     * @param array<string, mixed> $data Validated form data.
     *
     * @throws InvalidArgumentException When submitted values are invalid.
     * @throws DomainException When a provider code already exists or its platform is not selectable.
     */
    public function create(FeatureDefinition $feature, array $data,): FeatureProvider {
        $code = strtoupper($this->requiredString($data, 'code'));
        $this->assertCodeAvailable($feature, $code);

        $platformCode = strtoupper($this->requiredString($data, 'platformCode'));
        $this->assertPlatformSelectable($platformCode);

        $metadata = new FeatureProviderMetadata($this->decodeMetadata($data['metadataJson'] ?? '{}'),);

        $provider = new FeatureProvider(
            $feature,
            $code,
            $this->requiredString($data, 'name'),
            $this->resolveProviderType($data['providerType'] ?? null),
            $platformCode,
            $this->resolveSupportLevel($data['supportLevel'] ?? null),
            $this->nullableString($data['description'] ?? null),
            $this->nullableString($data['frameworkName'] ?? null),
            $this->nullableString($data['toolchainName'] ?? null),
            $this->nullableString($data['versionConstraint'] ?? null),
            $metadata,
        );

        if (($data['isEnabled'] ?? true) === false) {
            $provider->disable();
        }

        $this->providerRepository->save($provider);

        return $provider;
    }

    /**
     * Updates the mutable properties of an existing provider.
     *
     * The owning feature and provider type are intentionally immutable
     * through this administrative update operation.
     *
     * @param array<string, mixed> $data Validated form data.
     *
     * @throws InvalidArgumentException When submitted values are invalid.
     * @throws DomainException When the provider code is already in use or a new platform is not selectable.
     */
    public function update(FeatureProvider $provider, array $data,): void {
        $code = strtoupper($this->requiredString($data, 'code'));

        if ($code !== $provider->getCode()) {
            $this->assertCodeAvailable($provider->getFeatureDefinition(), $code,);

            $provider->changeCode($code);
        }

        $platformCode = strtoupper($this->requiredString($data, 'platformCode'));
        $currentPlatformCode = strtoupper($provider->getPlatformCode());

        if ($platformCode !== $currentPlatformCode) {
            $this->assertPlatformSelectable($platformCode);
            $provider->changePlatformCode($platformCode);
        }

        $provider->rename($this->requiredString($data, 'name'));
        $provider->changeDescription($this->nullableString($data['description'] ?? null),);
        $provider->changeFrameworkName($this->nullableString($data['frameworkName'] ?? null),);
        $provider->changeToolchainName($this->nullableString($data['toolchainName'] ?? null),);
        $provider->changeVersionConstraint($this->nullableString($data['versionConstraint'] ?? null),);
        $provider->changeSupportLevel($this->resolveSupportLevel($data['supportLevel'] ?? null),);
        $provider->changeMetadata(new FeatureProviderMetadata($this->decodeMetadata($data['metadataJson'] ?? '{}'),),);

        if (($data['isEnabled'] ?? false) === true) {
            $provider->enable();
        }
        else
        {
            $provider->disable();
        }

        $this->providerRepository->save($provider);
    }

    /**
     * Deletes a provider record.
     *
     * Disabling should normally be preferred when a provider has historical
     * significance and should remain visible in the catalog.
     */
    public function delete(FeatureProvider $provider): void
    {
        $this->providerRepository->remove($provider);
    }

    /**
     * Ensures that a provider code is unique within its feature.
     *
     * @throws DomainException When the code is already registered.
     */
    private function assertCodeAvailable(FeatureDefinition $feature, string $code,): void {
        if ($this->providerRepository->findByFeatureAndCode($feature, $code) !== null) {
            throw new DomainException('A provider with this code already exists for this feature.',);
        }
    }

    /**
     * Ensures that a platform exists and is currently selectable.
     *
     * @throws DomainException When the platform is not selectable.
     */
    private function assertPlatformSelectable(string $platformCode): void
    {
        if (!$this->platformLookup->isSelectable($platformCode)) {
            throw new DomainException(sprintf('Platform "%s" does not exist or is not currently selectable.', $platformCode,));
        }
    }

    /**
     * Reads a required non-empty string from submitted form data.
     *
     * @param array<string, mixed> $data Submitted form data.
     *
     * @throws InvalidArgumentException When the value is missing or invalid.
     */
    private function requiredString(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('The "%s" field is required.', $key),);
        }

        return trim($value);
    }

    /**
     * Normalizes an optional string.
     *
     * @throws InvalidArgumentException When the value is not a string.
     */
    private function nullableString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException('An optional text field is invalid.',);
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Converts submitted provider type data into its enum.
     *
     * @throws InvalidArgumentException When the type is unsupported.
     */
    private function resolveProviderType(mixed $value): FeatureProviderType
    {
        if ($value instanceof FeatureProviderType) {
            return $value;
        }

        if (is_string($value)) {
            $type = FeatureProviderType::tryFrom($value);

            if ($type !== null) {
                return $type;
            }
        }

        throw new InvalidArgumentException('Select a valid provider type.');
    }

    /**
     * Converts submitted support level data into its enum.
     *
     * @throws InvalidArgumentException When the support level is unsupported.
     */
    private function resolveSupportLevel(mixed $value): FeatureSupportLevel
    {
        if ($value instanceof FeatureSupportLevel) {
            return $value;
        }

        if (is_string($value)) {
            $level = FeatureSupportLevel::tryFrom($value);

            if ($level !== null) {
                return $level;
            }
        }

        throw new InvalidArgumentException('Select a valid support level.');
    }

    /**
     * Decodes a JSON object into an associative array for provider metadata.
     *
     * The root value must be a JSON object, not a scalar or JSON list.
     * The FeatureProviderMetadata value object performs the authoritative
     * recursive validation, including depth and serialized-size limits.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException When the JSON is invalid or not an object.
     */
    private function decodeMetadata(mixed $json): array
    {
        if (!is_string($json) || trim($json) === '') {
            return [];
        }

        try {
            $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR,);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException(
                'Provider metadata must contain valid JSON.',
                previous: $exception,
            );
        }

        if (!$decoded instanceof stdClass) {
            throw new InvalidArgumentException('Provider metadata must be a JSON object, for example {"key":"value"}.',);
        }

        return $this->convertJsonObject($decoded);
    }

    /**
     * Converts a decoded JSON object recursively into a PHP associative array.
     *
     * @return array<string, mixed>
     */
    private function convertJsonObject(stdClass $object): array
    {
        $result = [];

        foreach (get_object_vars($object) as $key => $value) {
            $result[$key] = $this->convertJsonValue($value);
        }

        return $result;
    }

    /**
     * Converts nested JSON objects and arrays into metadata-compatible values.
     */
    private function convertJsonValue(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            return $this->convertJsonObject($value);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->convertJsonValue($item), $value,);
        }

        return $value;
    }
}
