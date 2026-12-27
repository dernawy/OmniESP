<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Entity\ProjectDraft;
use App\Modules\Project\Domain\Entity\ProjectStructureNode;
use App\Modules\Project\Domain\Enum\ProjectDraftStatus;
use App\Modules\Project\Domain\Enum\ProjectStructureNodeType;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Tests the ProjectDraft aggregate and its hierarchical structure operations.
 */
final class ProjectDraftTest extends TestCase
{
    private function createDraft(): ProjectDraft
    {
        return new ProjectDraft(Uuid::v7()->toRfc4122(), new ProjectName('My ESP Project'), new ProjectDescription('An ESP32 project.'), new ProjectTypeCode('internet-radio'), new ProjectMetadata(['platform' => 'esp32']));
    }

    public function testItCreatesAnActiveDraft(): void
    {
        $draft = $this->createDraft();

        self::assertNotEmpty($draft->getId());
        self::assertNotEmpty($draft->getProjectId());
        self::assertSame('My ESP Project', $draft->getName()->value());
        self::assertSame('An ESP32 project.', $draft->getDescription()->value());
        self::assertSame('internet-radio', $draft->getTypeCode()->value());
        self::assertSame(['platform' => 'esp32'], $draft->getMetadata()->toArray());
        self::assertSame(ProjectDraftStatus::ACTIVE, $draft->getStatus());
        self::assertTrue($draft->isEditable());
        self::assertSame([], $draft->getRootNodes());
    }

    public function testItStartsWithCreationAndUpdateTimestamps(): void
    {
        $draft = $this->createDraft();

        self::assertInstanceOf(\DateTimeImmutable::class, $draft->getCreatedAt());
        self::assertInstanceOf(\DateTimeImmutable::class, $draft->getUpdatedAt());
    }

    public function testItRenamesTheDraft(): void
    {
        $draft = $this->createDraft();

        $draft->rename(new ProjectName('Updated Project'));

        self::assertSame('Updated Project', $draft->getName()->value());
    }

    public function testItChangesTheDescription(): void
    {
        $draft = $this->createDraft();

        $draft->changeDescription(new ProjectDescription('Updated description.'));

        self::assertSame('Updated description.', $draft->getDescription()->value());
    }

    public function testItChangesTheProjectType(): void
    {
        $draft = $this->createDraft();

        $draft->changeType(new ProjectTypeCode('mp3-player'));

        self::assertSame('mp3-player', $draft->getTypeCode()->value());
    }

    public function testItChangesTheMetadata(): void
    {
        $draft = $this->createDraft();

        $draft->changeMetadata(new ProjectMetadata(['platform' => 'esp32-s3', 'version' => 2,]));

        self::assertSame(['platform' => 'esp32-s3', 'version' => 2,], $draft->getMetadata()->toArray());
    }

    public function testItAddsARootNode(): void
    {
        $draft = $this->createDraft();
        $node = new ProjectStructureNode('Main Device');

        $draft->addRootNode($node);

        self::assertCount(1, $draft->getRootNodes());
        self::assertSame($node, $draft->getRootNodes()[0]);
        self::assertSame($node, $draft->findStructureNode($node->getId()));
    }

    public function testItRejectsAddingANodeThatAlreadyHasAParentAsRoot(): void
    {
        $draft = $this->createDraft();

        $parent = new ProjectStructureNode('Main Device');
        $child = new ProjectStructureNode('Audio Receiver');

        $parent->addChild($child);

        $this->expectException(ProjectDomainException::class);

        $draft->addRootNode($child);
    }

    public function testItAddsAChildNodeToARootNode(): void
    {
        $draft = $this->createDraft();
        $parent = new ProjectStructureNode('Main Device');
        $child = new ProjectStructureNode('Audio Receiver');

        $draft->addRootNode($parent);
        $draft->addChildNode($parent->getId(), $child);

        self::assertSame($parent, $child->getParent());
        self::assertSame($child, $draft->findStructureNode($child->getId()));
        self::assertCount(1, $parent->getChildren());
    }

    public function testItFindsNestedStructureNodes(): void
    {
        $draft = $this->createDraft();

        $root = new ProjectStructureNode('Main Device');
        $child = new ProjectStructureNode('Audio Receiver');
        $grandchild = new ProjectStructureNode('Audio Output', ProjectStructureNodeType::SECTION);

        $draft->addRootNode($root);
        $draft->addChildNode($root->getId(), $child);
        $draft->addChildNode($child->getId(), $grandchild);

        self::assertSame($root, $draft->findStructureNode($root->getId()));
        self::assertSame($child, $draft->findStructureNode($child->getId()));
        self::assertSame($grandchild, $draft->findStructureNode($grandchild->getId()));
    }

    public function testItRenamesAStructureNode(): void
    {
        $draft = $this->createDraft();
        $node = new ProjectStructureNode('Old Name');

        $draft->addRootNode($node);
        $draft->renameStructureNode($node->getId(), 'New Name');

        self::assertSame('New Name', $node->getName());
    }

    public function testItChangesAStructureNodeDescription(): void
    {
        $draft = $this->createDraft();
        $node = new ProjectStructureNode('Main Device');

        $draft->addRootNode($node);
        $draft->changeStructureNodeDescription($node->getId(), 'Main ESP32 device.');

        self::assertSame('Main ESP32 device.', $node->getDescription());
    }

    public function testItChangesAStructureNodePosition(): void
    {
        $draft = $this->createDraft();
        $node = new ProjectStructureNode('Main Device');

        $draft->addRootNode($node);
        $draft->changeStructureNodePosition($node->getId(), 4);

        self::assertSame(4, $node->getPosition());
    }

    public function testItRemovesAChildNode(): void
    {
        $draft = $this->createDraft();
        $parent = new ProjectStructureNode('Main Device');
        $child = new ProjectStructureNode('Audio Receiver');

        $draft->addRootNode($parent);
        $draft->addChildNode($parent->getId(), $child);
        $draft->removeChildNode($parent->getId(), $child->getId());

        self::assertSame([], $parent->getChildren());
        self::assertNull($child->getParent());
        self::assertNull($draft->findStructureNode($child->getId()));
    }

    public function testItRemovesARootNodeAndItsDescendants(): void
    {
        $draft = $this->createDraft();

        $root = new ProjectStructureNode('Main Device');
        $child = new ProjectStructureNode('Audio Receiver');
        $grandchild = new ProjectStructureNode('Audio Output');

        $draft->addRootNode($root);
        $draft->addChildNode($root->getId(), $child);
        $draft->addChildNode($child->getId(), $grandchild);

        $draft->removeRootNode($root);

        self::assertSame([], $draft->getRootNodes());
        self::assertNull($draft->findStructureNode($root->getId()));
        self::assertNull($draft->findStructureNode($child->getId()));
        self::assertNull($draft->findStructureNode($grandchild->getId()));
    }

    public function testItDiscardsTheDraft(): void
    {
        $draft = $this->createDraft();

        $draft->discard();

        self::assertSame(ProjectDraftStatus::DISCARDED, $draft->getStatus());
        self::assertFalse($draft->isEditable());
    }

    public function testItRejectsMutationsAfterDiscarding(): void
    {
        $draft = $this->createDraft();
        $draft->discard();

        $this->expectException(ProjectDomainException::class);

        $draft->rename(new ProjectName('Changed Project'));
    }

    public function testItRejectsAddingRootNodesAfterDiscarding(): void
    {
        $draft = $this->createDraft();
        $draft->discard();

        $this->expectException(ProjectDomainException::class);

        $draft->addRootNode(new ProjectStructureNode('Main Device'));
    }

    public function testItReturnsNullForAnUnknownNode(): void
    {
        $draft = $this->createDraft();

        self::assertNull($draft->findStructureNode(Uuid::v7()->toRfc4122()));
    }
}
