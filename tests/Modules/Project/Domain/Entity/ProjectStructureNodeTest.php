<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Entity\ProjectStructureNode;
use App\Modules\Project\Domain\Enum\ProjectStructureNodeType;
use PHPUnit\Framework\TestCase;

/**
 * Tests the behavior and hierarchical relationships of project structure nodes.
 */
final class ProjectStructureNodeTest extends TestCase
{
    public function testItCreatesANodeWithDefaultValues(): void
    {
        $node = new ProjectStructureNode('Main Device');

        self::assertNotEmpty($node->getId());
        self::assertSame('Main Device', $node->getName());
        self::assertNull($node->getDescription());
        self::assertSame(ProjectStructureNodeType::GROUP, $node->getType());
        self::assertNull($node->getParent());
        self::assertSame([], $node->getChildren());
        self::assertSame(0, $node->getPosition());
    }

    public function testItCreatesANodeWithCustomValues(): void
    {
        $node = new ProjectStructureNode('Audio Receiver', ProjectStructureNodeType::GROUP, 'The audio receiver device.', 3);

        self::assertSame('Audio Receiver', $node->getName());
        self::assertSame('The audio receiver device.', $node->getDescription());
        self::assertSame(3, $node->getPosition());
    }

    public function testItTrimsTheNodeName(): void
    {
        $node = new ProjectStructureNode('  Audio Receiver  ');

        self::assertSame('Audio Receiver', $node->getName());
    }

    public function testItRenamesTheNode(): void
    {
        $node = new ProjectStructureNode('Old Name');

        $node->rename('  New Name  ');

        self::assertSame('New Name', $node->getName());
    }

    public function testItChangesTheDescription(): void
    {
        $node = new ProjectStructureNode('Audio Receiver');

        $node->changeDescription('Updated description');

        self::assertSame('Updated description', $node->getDescription());
    }

    public function testItCanClearTheDescription(): void
    {
        $node = new ProjectStructureNode('Audio Receiver', ProjectStructureNodeType::GROUP, 'Initial description');

        $node->changeDescription(null);

        self::assertNull($node->getDescription());
    }

    public function testItChangesThePosition(): void
    {
        $node = new ProjectStructureNode('Audio Receiver');

        $node->changePosition(5);

        self::assertSame(5, $node->getPosition());
    }

    public function testItAddsAChildNode(): void
    {
        $parent = new ProjectStructureNode('Main Device');
        $child = new ProjectStructureNode('Audio Receiver');

        $parent->addChild($child);

        self::assertCount(1, $parent->getChildren());
        self::assertSame($child, $parent->getChildren()[0]);
        self::assertSame($parent, $child->getParent());
        self::assertTrue($parent->containsChild($child->getId()));
    }

    public function testItAddsMultipleChildNodes(): void
    {
        $parent = new ProjectStructureNode('Main Device');
        $firstChild = new ProjectStructureNode('Audio Receiver');
        $secondChild = new ProjectStructureNode('Display');

        $parent->addChild($firstChild);
        $parent->addChild($secondChild);

        self::assertCount(2, $parent->getChildren());
        self::assertSame($parent, $firstChild->getParent());
        self::assertSame($parent, $secondChild->getParent());
        self::assertTrue($parent->containsChild($firstChild->getId()));
        self::assertTrue($parent->containsChild($secondChild->getId()));
    }

    public function testItRemovesAChildNode(): void
    {
        $parent = new ProjectStructureNode('Main Device');
        $child = new ProjectStructureNode('Audio Receiver');

        $parent->addChild($child);
        $parent->removeChild($child);

        self::assertSame([], $parent->getChildren());
        self::assertNull($child->getParent());
        self::assertFalse($parent->containsChild($child->getId()));
    }

    public function testItSupportsNestedStructureNodes(): void
    {
        $root = new ProjectStructureNode('Project');
        $device = new ProjectStructureNode('Main Device');
        $component = new ProjectStructureNode('Audio Receiver');

        $root->addChild($device);
        $device->addChild($component);

        self::assertSame($device, $root->getChildren()[0]);
        self::assertSame($component, $device->getChildren()[0]);
        self::assertSame($root, $device->getParent());
        self::assertSame($device, $component->getParent());
    }

    public function testItAcceptsANameWith120Characters(): void
    {
        $name = str_repeat('a', 120);

        $node = new ProjectStructureNode($name);

        self::assertSame($name, $node->getName());
    }
}
