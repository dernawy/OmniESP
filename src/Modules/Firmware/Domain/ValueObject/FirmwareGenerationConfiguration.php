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

    public function __construct(
        public FirmwareTargetType $targetType,
        string $platformCode,
        string $targetCode,
        string $toolchainCode,
        string $frameworkCode,
        array $options = [],
        public ?FirmwarePartitionTableConfiguration $partitionTable = null,
    ) {
        $this->platformCode = self::validateCode($platformCode, 'platform');
        $this->targetCode = self::validateCode($targetCode, 'target');
        $this->toolchainCode = self::validateCode($toolchainCode, 'toolchain');
        $this->frameworkCode = self::validateCode($frameworkCode, 'framework');
        $this->options = self::validateOptions($options);
    }

    /**
     * Reconstructs a configuration while remaining compatible with
     * revisions created before partition configuration was introduced.
     *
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

        if (!is_string($targetType) || !is_string($platformCode) || !is_string($targetCode) || !is_string($toolchainCode) || !is_string($frameworkCode) || !is_array($options) || ($partitionData !== null && !is_array($partitionData))) {
            throw new InvalidArgumentException('The persisted firmware generation configuration has an invalid structure.',);
        }

        return new self(FirmwareTargetType::from($targetType), $platformCode, $targetCode, $toolchainCode, $frameworkCode, $options, $partitionData !== null ? FirmwarePartitionTableConfiguration::fromArray($partitionData) : null,);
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
                throw new InvalidArgumentException('Firmware generation option contains an invalid key.',);
            }

            if ($value !== null && !is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {
                throw new InvalidArgumentException(sprintf('Firmware generation option "%s" must be scalar.', $key),);
            }

            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException(sprintf('Firmware generation option "%s" must be finite.', $key),);
            }

            if (is_string($value) && strlen($value) > 4096) {
                throw new InvalidArgumentException(sprintf('Firmware generation option "%s" is too long.', $key),);
            }

            $validated[$key] = $value;
        }

        ksort($validated, SORT_STRING);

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

        // Keep the old canonical representation unchanged when no
        // partition configuration has been selected.
        if ($this->partitionTable !== null) {
            $data['partition_table'] = $this->partitionTable->toArray();
        }

        return $data;
    }
}
