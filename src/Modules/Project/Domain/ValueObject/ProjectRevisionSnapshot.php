<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\ValueObject;

use App\Modules\Project\Domain\Entity\ProjectDraft;
use App\Modules\Project\Domain\Entity\ProjectStructureNode;
use InvalidArgumentException;
use JsonException;

/**
 * Represents an immutable snapshot of a published project.
 *
 * The snapshot contains project-owned data and may include a configuration
 * snapshot supplied by the ProjectConfiguration module.
 *
 * It must not contain Doctrine entities or live references to mutable
 * domain objects.
 */
final readonly class ProjectRevisionSnapshot
{
    private const MAX_DEPTH = 16;

    private const MAX_SIZE_BYTES = 1048576;

    /**
     * @var array<string, mixed>
     */
    private array $data;

    /**
     * Creates a validated revision snapshot.
     *
     * @param array<string, mixed> $data Snapshot data.
     *
     * @throws InvalidArgumentException When the snapshot is invalid or too large.
     */
    public function __construct(array $data)
    {
        if (!isset($data['schema_version']) || !is_int($data['schema_version']) || $data['schema_version'] < 1) {
            throw new InvalidArgumentException('A revision snapshot must contain a positive schema_version.');
        }

        $this->assertJsonCompatible($data, 1);

        try {
            $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException('The project revision snapshot cannot be encoded as JSON.', previous: $exception);
        }

        if (strlen($encoded) > self::MAX_SIZE_BYTES) {
            throw new InvalidArgumentException('A project revision snapshot cannot exceed 1 MB.');
        }

        $this->data = $data;
    }

    /**
     * Builds a project snapshot from a working draft.
     *
     * The optional configuration snapshot is supplied by an application
     * service through the ProjectConfiguration integration contract.
     *
     * @param ProjectDraft       $draft                 The draft being published.
     * @param array<string,mixed> $configurationSnapshot Configuration snapshot.
     */
    public static function fromDraft(ProjectDraft $draft, array $configurationSnapshot = []): self {

        $draft->assertEditable();

        $structure = [];

        foreach ($draft->getRootNodes() as $rootNode) {
            $structure[] = self::serializeNode($rootNode);
        }

        return new self([
            'schema_version' => 1,
            'project' => [
                'name' => $draft->getName()->value(),
                'description' => $draft->getDescription()->value(),
                'type_code' => $draft->getTypeCode()->value(),
                'metadata' => $draft->getMetadata()->toArray(),
            ],
            'structure' => $structure,
            'configuration' => $configurationSnapshot,
        ]);
    }

    /**
     * Reconstructs a snapshot from persisted JSON data.
     *
     * @param array<string,mixed> $data Persisted snapshot data.
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * Returns the complete snapshot data.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Returns the snapshot schema version.
     */
    public function getSchemaVersion(): int
    {
        return $this->data['schema_version'];
    }

    /**
     * Returns the canonical JSON representation used for hashing.
     *
     * @throws InvalidArgumentException When JSON encoding fails.
     */
    public function toCanonicalJson(): string
    {
        try {
            return json_encode($this->sortRecursively($this->data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException(
                'The project revision snapshot cannot be serialized.',
                previous: $exception
            );
        }
    }

    /**
     * Serializes a structure node and its descendants into plain data.
     *
     * @return array<string, mixed>
     */
    private static function serializeNode(ProjectStructureNode $node): array
    {
        $children = [];

        foreach ($node->getChildren() as $child) {
            $children[] = self::serializeNode($child);
        }

        return [
            'name' => $node->getName(),
            'description' => $node->getDescription(),
            'type' => $node->getType()->value,
            'position' => $node->getPosition(),
            'children' => $children,
        ];
    }

    /**
     * Recursively validates JSON-compatible values.
     */
    private function assertJsonCompatible(mixed $value, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('The revision snapshot exceeds the maximum nesting depth.');
        }

        if ($value === null || is_string($value) || is_int($value) || is_bool($value)) {
            return;
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Revision snapshots cannot contain infinite or NaN numbers.');
            }

            return;
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException('Revision snapshots may contain only JSON-compatible values.');
        }

        foreach ($value as $key => $nestedValue) {
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidArgumentException('Revision snapshot array keys must be strings or integers.');
            }

            $this->assertJsonCompatible($nestedValue, $depth + 1);
        }
    }

    /**
     * Sorts associative arrays recursively to produce deterministic JSON.
     */
    private function sortRecursively(array $data): array
    {
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = $this->sortRecursively($value);
            }
        }

        unset($value);

        if (!array_is_list($data)) {
            ksort($data);
        }

        return $data;
    }
}
