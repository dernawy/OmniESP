<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use InvalidArgumentException;

/**
 * Immutable configuration describing a firmware generation target.
 *
 * Contains platform and toolchain identifiers, not executable commands.
 */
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
     * @param array<string, scalar|null> $options
     *
     * @throws InvalidArgumentException When a configuration value is invalid.
     */
    public function __construct(public FirmwareTargetType $targetType, string $platformCode, string $targetCode, string $toolchainCode, string $frameworkCode, array $options = [],) {

        $this->platformCode = self::validateCode($platformCode, 'platform');
        $this->targetCode = self::validateCode($targetCode, 'target');
        $this->toolchainCode = self::validateCode($toolchainCode, 'toolchain');
        $this->frameworkCode = self::validateCode($frameworkCode, 'framework');
        $this->options = self::validateOptions($options);
    }

    /**
     * Validates a stable catalog identifier.
     */
    private static function validateCode(string $value, string $field): string
    {
        $value = strtolower(trim($value));

        if ($value === '' || strlen($value) > 64 || preg_match('/^[a-z][a-z0-9]*(?:[-_.][a-z0-9]+)*$/D', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid firmware %s code.', $field));
        }

        return $value;
    }

    /**
     * Validates generation options and prevents nested or executable values.
     *
     * @param array<string, scalar|null> $options
     * @return array<string, scalar|null>
     */
    private static function validateOptions(array $options): array
    {
        if (count($options) > 100) {
            throw new InvalidArgumentException('Firmware generation configuration cannot contain more than 100 options.');
        }

        $validated = [];

        foreach ($options as $key => $value) {

            if (!is_string($key) || preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,63}$/D', $key) !== 1) {
                throw new InvalidArgumentException('Firmware generation option contains an invalid key.');
            }

            if ($value !== null && !is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {
                throw new InvalidArgumentException(sprintf('Firmware generation option "%s" must be scalar.', $key));
            }

            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException(sprintf('Firmware generation option "%s" must be finite.', $key));
            }

            if (is_string($value) && strlen($value) > 4096) {
                throw new InvalidArgumentException(sprintf('Firmware generation option "%s" is too long.', $key));
            }

            $validated[$key] = $value;
        }

        ksort($validated, SORT_STRING);

        return $validated;
    }

    /**
     * Returns the canonical configuration representation.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'target_type' => $this->targetType->value,
            'platform_code' => $this->platformCode,
            'target_code' => $this->targetCode,
            'toolchain_code' => $this->toolchainCode,
            'framework_code' => $this->frameworkCode,
            'options' => $this->options,
        ];
    }
}
