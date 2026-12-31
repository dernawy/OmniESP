<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

use InvalidArgumentException;

final readonly class FirmwarePartitionTableConfiguration
{
    public const MAX_CSV_BYTES = 131072;

    private const MODES = ['board_default', 'huge_app', 'custom_csv', 'visual',];

    private function __construct(public string $mode, public string $content, public ?string $sourceFilename, public string $sha256,) {

        if (!in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException('The partition table mode is invalid.');
        }

        if ($content === '' || strlen($content) > self::MAX_CSV_BYTES) {
            throw new InvalidArgumentException('Partition CSV content must contain between 1 byte and 128 KiB.',);
        }

        if (str_contains($content, "\0") || preg_match('//u', $content) !== 1) {
            throw new InvalidArgumentException('Partition CSV content must be valid UTF-8 without null bytes.',);
        }

        if ($sourceFilename !== null && (trim($sourceFilename) === '' || strlen($sourceFilename) > 255 || str_contains($sourceFilename, "\0") || str_contains($sourceFilename, '/') || str_contains($sourceFilename, '\\'))) {
            throw new InvalidArgumentException('The partition source filename is invalid.');
        }

        if (preg_match('/^[a-f0-9]{64}$/D', $sha256) !== 1) {
            throw new InvalidArgumentException('The partition CSV checksum is invalid.');
        }

        if (!hash_equals($sha256, hash('sha256', $content))) {
            throw new InvalidArgumentException('The partition CSV checksum does not match its content.');
        }
    }

    public static function boardDefault(string $content, string $sourceFilename,): self {
        return self::create('board_default', $content, $sourceFilename);
    }

    public static function hugeApplication(string $content, string $sourceFilename,): self {
        return self::create('huge_app', $content, $sourceFilename);
    }

    public static function customCsv(string $content, ?string $sourceFilename = null,): self {
        return self::create('custom_csv', $content, $sourceFilename);
    }

    public static function visualEditor(string $content,): self {
        return self::create('visual', $content, 'visual-editor.csv');
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $mode = $data['mode'] ?? null;
        $content = $data['content'] ?? null;
        $filename = $data['source_filename'] ?? null;
        $checksum = $data['sha256'] ?? null;

        if (!is_string($mode) || !is_string($content) || ($filename !== null && !is_string($filename)) || !is_string($checksum)) {
            throw new InvalidArgumentException('The persisted partition table configuration has an invalid structure.',);
        }

        return new self($mode, $content, $filename, $checksum);
    }

    /**
     * @return array{
     *     mode: string,
     *     content: string,
     *     source_filename: ?string,
     *     sha256: string
     * }
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'content' => $this->content,
            'source_filename' => $this->sourceFilename,
            'sha256' => $this->sha256,
        ];
    }

    private static function create(string $mode, string $content, ?string $sourceFilename,): self {
        return new self($mode, $content, $sourceFilename, hash('sha256', $content),);
    }
}
