<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureParameterDefinition;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureParameterDataType;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use InvalidArgumentException;
use JsonException;

/**
 * Manages feature parameter definitions through their domain API.
 *
 * This service deliberately avoids direct property manipulation. Existing
 * defaults are temporarily removed before changing validation constraints
 * or enumeration values, then the submitted default is validated again.
 */
final readonly class FeatureParameterDefinitionManagementService
{
    public function __construct(private FeatureParameterDefinitionRepositoryInterface $repository,) {
    }

    /**
     * Creates and persists a parameter definition.
     *
     * @param array<string, mixed> $data Validated administration form data.
     */
    public function create(FeatureDefinition $feature, array $data,): FeatureParameterDefinition {

        $code = $this->requiredString($data, 'code');
        $name = $this->requiredString($data, 'name');

        if ($this->repository->findByFeatureAndCode($feature, $code) !== null) {
            throw new InvalidArgumentException(sprintf('Parameter code "%s" already exists for this feature.', $code),);
        }

        $dataType = $this->resolveDataType($data);
        $validationRules = $this->decodeObject($data['validationRulesJson'] ?? '', 'Validation rules');
        $allowedValues = $this->decodeList($data['allowedValuesJson'] ?? '', 'Allowed values');
        $defaultValue = $this->decodeValue($data['defaultValueJson'] ?? '');

        $parameter = new FeatureParameterDefinition(
            $feature,
            $code,
            $name,
            $dataType,
            (bool) ($data['isRequired'] ?? false),
            $defaultValue,
            $validationRules,
            $allowedValues,
            $this->nullableString($data['description'] ?? null),
            $this->nullableString($data['unit'] ?? null),
            (int) ($data['position'] ?? 0),
            (bool) ($data['isAdvanced'] ?? false),
        );

        $this->repository->save($parameter);

        return $parameter;
    }

    /**
     * Updates an existing parameter without changing its code or data type.
     *
     * @param array<string, mixed> $data Validated administration form data.
     */
    public function update(FeatureParameterDefinition $parameter, array $data,): void {

        $newName = $this->requiredString($data, 'name');
        $newDescription = $this->nullableString($data['description'] ?? null);
        $newUnit = $this->nullableString($data['unit'] ?? null);
        $newPosition = (int) ($data['position'] ?? 0);
        $newRequiredness = (bool) ($data['isRequired'] ?? false);
        $newAdvancedStatus = (bool) ($data['isAdvanced'] ?? false);

        $validationRules = $this->decodeObject($data['validationRulesJson'] ?? '', 'Validation rules',);

        $allowedValues = $this->decodeList($data['allowedValuesJson'] ?? '', 'Allowed values',);

        $defaultValue = $this->decodeValue($data['defaultValueJson'] ?? '',);

        /*
         * Remove the current default first. This permits administrators
         * to change an enumeration's allowed values and default together.
         * The submitted default is validated again after the new rules
         * and allowed values have been applied.
         */
        $parameter->changeDefaultValue(null);
        $parameter->changeAllowedValues($allowedValues);
        $parameter->changeValidationRules($validationRules);
        $parameter->changeDefaultValue($defaultValue);

        $parameter->rename($newName);
        $parameter->updateDescription($newDescription);
        $parameter->changeRequiredness($newRequiredness);
        $parameter->changeUnit($newUnit);
        $parameter->changePosition($newPosition);
        $parameter->changeAdvancedStatus($newAdvancedStatus);

        $this->repository->save($parameter);
    }

    /**
     * Removes a parameter definition.
     *
     * The database foreign-key restriction remains responsible for
     * preventing removal when another record references this parameter.
     */
    public function delete(FeatureParameterDefinition $parameter): void
    {
        $this->repository->remove($parameter);
    }

    /**
     * Resolves the submitted backed enum value.
     *
     * @param array<string, mixed> $data Form data.
     */
    private function resolveDataType(array $data): FeatureParameterDataType
    {
        $value = $data['dataType'] ?? null;

        if ($value instanceof FeatureParameterDataType) {
            return $value;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException('A valid parameter data type is required.');
        }

        return FeatureParameterDataType::tryFrom($value) ?? throw new InvalidArgumentException('The selected parameter data type is invalid.');
    }

    /**
     * Decodes a JSON value. An empty input represents null.
     */
    private function decodeValue(mixed $json): mixed
    {
        if (!is_string($json) || trim($json) === '') {
            return null;
        }

        try {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException('The default value must contain valid JSON.', previous: $exception,);
        }
    }

    /**
     * Decodes a JSON object into an associative array.
     *
     * Empty input represents an empty object of validation rules.
     *
     * @return array<string, mixed>
     */
    private function decodeObject(mixed $json, string $label): array
    {
        if (!is_string($json) || trim($json) === '') {
            return [];
        }

        try {
            $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException(sprintf('%s must contain valid JSON.', $label), previous: $exception,);
        }

        if (!$decoded instanceof \stdClass) {
            throw new InvalidArgumentException(sprintf('%s must be a JSON object.', $label),);
        }

        return get_object_vars($decoded);
    }

    /**
     * Decodes a JSON array of permitted enumeration values.
     *
     * @return list<string|int|float|bool>|null
     */
    private function decodeList(mixed $json, string $label): ?array
    {
        if (!is_string($json) || trim($json) === '') {
            return null;
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(sprintf('%s must contain valid JSON.', $label), previous: $exception,);
        }

        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new InvalidArgumentException(sprintf('%s must be a JSON array.', $label),);
        }

        foreach ($decoded as $value) {
            if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {

                throw new InvalidArgumentException(sprintf('%s can contain only scalar values.', $label),);
            }
        }

        return $decoded;
    }

    /**
     * Reads a required non-empty string from submitted form data.
     *
     * @param array<string, mixed> $data Form data.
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
     * Normalizes an optional string value.
     */
    private function nullableString(mixed $value): ?string
    {
        if ($value === null || !is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
