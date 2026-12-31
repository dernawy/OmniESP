<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use InvalidArgumentException;

final readonly class FirmwareGenerationConfiguration
{
    public string $platformCode;

    public string $targetCode;

    public string $toolchainCode;

    public string $frameworkCode;

    /**
     * @var array<string, scalar|null>
     */
    public array $options;

    /**
     * @var list<string>
     */
    public array $buildFlags;

    /**
     * @var list<array{name: string, has_value: bool, value: ?string}>
     */
    public array $customBuildFlags;

    public function __construct(
        public FirmwareTargetType $targetType,
        string $platformCode,
        string $targetCode,
        string $toolchainCode,
        string $frameworkCode,
        array $options = [],
        public ?FirmwarePartitionTableConfiguration $partitionTable = null,
        array $buildFlags = [],
        array $customBuildFlags = [],
    ) {
        $this->platformCode = self::validateCode($platformCode, 'platform');
        $this->targetCode = self::validateCode($targetCode, 'target');
        $this->toolchainCode = self::validateCode($toolchainCode, 'toolchain');
        $this->frameworkCode = self::validateCode($frameworkCode, 'framework');
        $this->options = self::validateOptions($options);
        $this->buildFlags = self::validateBuildFlags($buildFlags);
        $this->customBuildFlags = self::validateCustomBuildFlags($customBuildFlags);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $targetType = $data['target_type'] ?? null;
        $platformCode = $data['platform_code'] ?? null;
        $targetCode = $data['target_code'] ?? null;
        $toolchainCode = $data['toolchain_code'] ?? null;
        $frameworkCode = $data['framework_code'] ?? null;
        $options = $data['options'] ?? [];
        $partitionData = $data['partition_table'] ?? null;
        $buildFlags = $data['build_flags'] ?? [];
        $customBuildFlags = $data['custom_build_flags'] ?? [];

        if (!is_string($targetType) || !is_string($platformCode) || !is_string($targetCode) || !is_string($toolchainCode) || !is_string($frameworkCode) || !is_array($options) || ($partitionData !== null && !is_array($partitionData)) || !is_array($buildFlags) || !is_array($customBuildFlags)) {
            throw new InvalidArgumentException('The persisted firmware generation configuration has an invalid structure.',);
        }

        return new self(
            FirmwareTargetType::from($targetType),
            $platformCode,
            $targetCode,
            $toolchainCode,
            $frameworkCode,
            $options,
            $partitionData !== null ? FirmwarePartitionTableConfiguration::fromArray($partitionData) : null,
            $buildFlags,
            $customBuildFlags,
        );
    }

    private static function validateCode(string $value, string $field): string
    {
        $value = strtolower(trim($value));

        if ($value === '' || strlen($value) > 64 || preg_match('/^[a-z][a-z0-9]*(?:[-_.][a-z0-9]+)*$/D', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid firmware %s code.', $field));
        }

        return $value;
    }

    /**
     * @param array<string, scalar|null> $options
     * @return array<string, scalar|null>
     */
    private static function validateOptions(array $options): array
    {
        if (count($options) > 100) {
            throw new InvalidArgumentException('Firmware generation configuration cannot contain more than 100 options.',);
        }

        $validated = [];

        foreach ($options as $key => $value) {

            if (!is_string($key) || preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,63}$/D', $key) !== 1) {
                throw new InvalidArgumentException('Firmware generation option contains an invalid key.');
            }

            if (
                $value !== null
                && !is_string($value)
                && !is_int($value)
                && !is_float($value)
                && !is_bool($value)
            ) {
                throw new InvalidArgumentException(sprintf(
                    'Firmware generation option "%s" must be scalar.',
                    $key,
                ));
            }

            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException(sprintf(
                    'Firmware generation option "%s" must be finite.',
                    $key,
                ));
            }

            if (is_string($value) && strlen($value) > 4096) {
                throw new InvalidArgumentException(sprintf(
                    'Firmware generation option "%s" is too long.',
                    $key,
                ));
            }

            $validated[$key] = $value;
        }

        ksort($validated, SORT_STRING);

        return $validated;
    }

    /**
     * @param array<mixed> $buildFlags
     * @return list<string>
     */
    private static function validateBuildFlags(array $buildFlags): array
    {
        if (!array_is_list($buildFlags) || count($buildFlags) > 20) {
            throw new InvalidArgumentException('Firmware configuration contains an invalid build flag list.');
        }

        $validated = [];

        foreach ($buildFlags as $flag) {

            if (!is_string($flag) || preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $flag) !== 1 || in_array($flag, $validated, true)) {
                throw new InvalidArgumentException('Firmware configuration contains an invalid or duplicate build flag.');
            }

            $validated[] = $flag;
        }

        sort($validated, SORT_STRING);

        return $validated;
    }

    /**
     * @param array<mixed> $customBuildFlags
     * @return list<array{name: string, has_value: bool, value: ?string}>
     */
    private static function validateCustomBuildFlags(array $customBuildFlags): array
    {
        if (!array_is_list($customBuildFlags) || count($customBuildFlags) > 20) {
            throw new InvalidArgumentException('Firmware configuration cannot contain more than 20 custom build flags.',);
        }

        $validated = [];
        $names = [];

        foreach ($customBuildFlags as $flag) {

            if (!is_array($flag)) {
                throw new InvalidArgumentException('A custom build flag has an invalid structure.');
            }

            $name = $flag['name'] ?? null;
            $hasValue = $flag['has_value'] ?? null;
            $value = $flag['value'] ?? null;

            if (!is_string($name) || preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $name) !== 1 || !is_bool($hasValue) || ($hasValue && !is_string($value)) || (!$hasValue && $value !== null) || isset($names[$name])) {
                throw new InvalidArgumentException('Firmware configuration contains an invalid or duplicate custom build flag.',);
            }

            if ($hasValue && (strlen($value) > 128 || preg_match('/^[A-Za-z0-9_.+-]*$/D', $value) !== 1)) {
                throw new InvalidArgumentException(sprintf('The custom build flag "%s" has an invalid value.', $name),);
            }

            $names[$name] = true;

            $validated[] = [
                'name' => $name,
                'has_value' => $hasValue,
                'value' => $hasValue ? $value : null,
            ];
        }

        usort($validated, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']),);

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'target_type' => $this->targetType->value,
            'platform_code' => $this->platformCode,
            'target_code' => $this->targetCode,
            'toolchain_code' => $this->toolchainCode,
            'framework_code' => $this->frameworkCode,
            'options' => $this->options,
        ];

        if ($this->partitionTable !== null) {
            $data['partition_table'] = $this->partitionTable->toArray();
        }

        // Preserve the canonical representation of revisions created before
        // build flag selection was introduced.
        if ($this->buildFlags !== []) {
            $data['build_flags'] = $this->buildFlags;
        }

        if ($this->customBuildFlags !== []) {
            $data['custom_build_flags'] = $this->customBuildFlags;
        }

        return $data;
    }
}
