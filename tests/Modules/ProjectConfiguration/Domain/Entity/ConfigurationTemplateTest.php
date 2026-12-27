<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Domain\Entity;

use App\Modules\ProjectConfiguration\Domain\Entity\ConfigurationTemplate;
use App\Modules\ProjectConfiguration\Domain\Enum\ConfigurationTemplateStatus;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Tests configuration template creation, modification and lifecycle rules.
 */
final class ConfigurationTemplateTest extends TestCase
{
    /**
     * Ensures a new template starts as an empty draft.
     */
    public function testNewTemplateStartsAsDraft(): void
    {
        $template = new ConfigurationTemplate(
            'internet-radio',
            'Internet Radio',
            'Default Internet Radio configuration.',
        );

        self::assertSame('internet-radio', $template->getCode());
        self::assertSame('Internet Radio', $template->getName());
        self::assertSame(
            ConfigurationTemplateStatus::DRAFT,
            $template->getStatus(),
        );
        self::assertSame(1, $template->getVersion());
        self::assertSame([], $template->getFeatures());
    }

    /**
     * Ensures a feature and its parameter values can be added to a draft.
     */
    public function testAddFeature(): void
    {
        $template = $this->createTemplate();
        $featureId = Uuid::v7()->toRfc4122();

        $feature = $template->addFeature(
            $featureId,
            ['volume' => 70, 'station_url' => 'https://example.com/radio'],
            1,
        );

        self::assertCount(1, $template->getFeatures());
        self::assertSame(
            $featureId,
            $feature->getFeatureDefinitionId(),
        );
        self::assertSame(1, $feature->getPosition());
        self::assertSame(70, $feature->getParameterValues()['volume']);
    }

    /**
     * Ensures duplicate feature definitions are rejected.
     */
    public function testDuplicateFeatureIsRejected(): void
    {
        $template = $this->createTemplate();
        $featureId = Uuid::v7()->toRfc4122();

        $template->addFeature($featureId);

        $this->expectException(DomainException::class);

        $template->addFeature($featureId);
    }

    /**
     * Ensures a template without features cannot be activated.
     */
    public function testEmptyTemplateCannotBeActivated(): void
    {
        $template = $this->createTemplate();

        $this->expectException(DomainException::class);

        $template->activate();
    }

    /**
     * Ensures a template containing features can be activated.
     */
    public function testTemplateCanBeActivated(): void
    {
        $template = $this->createTemplate();
        $template->addFeature(Uuid::v7()->toRfc4122());

        $template->activate();

        self::assertSame(
            ConfigurationTemplateStatus::ACTIVE,
            $template->getStatus(),
        );
    }

    /**
     * Ensures an active template cannot be modified.
     */
    public function testActiveTemplateCannotBeModified(): void
    {
        $template = $this->createTemplate();
        $template->addFeature(Uuid::v7()->toRfc4122());
        $template->activate();

        $this->expectException(DomainException::class);

        $template->rename('Modified template');
    }

    /**
     * Ensures an active template can be archived.
     */
    public function testActiveTemplateCanBeArchived(): void
    {
        $template = $this->createTemplate();
        $template->addFeature(Uuid::v7()->toRfc4122());
        $template->activate();

        $template->archive();

        self::assertSame(
            ConfigurationTemplateStatus::ARCHIVED,
            $template->getStatus(),
        );
    }

    /**
     * Ensures a new draft version copies the original template entries.
     */
    public function testCreateNextDraftVersion(): void
    {
        $template = $this->createTemplate();
        $featureId = Uuid::v7()->toRfc4122();

        $template->addFeature(
            $featureId,
            ['volume' => 60],
            2,
        );
        $template->activate();

        $draft = $template->createNextDraftVersion();

        self::assertSame('internet-radio-v2', $draft->getCode());
        self::assertSame(2, $draft->getVersion());
        self::assertSame(
            ConfigurationTemplateStatus::DRAFT,
            $draft->getStatus(),
        );
        self::assertCount(1, $draft->getFeatures());
        self::assertSame(
            $featureId,
            $draft->getFeatures()[0]->getFeatureDefinitionId(),
        );
        self::assertSame(
            ['volume' => 60],
            $draft->getFeatures()[0]->getParameterValues(),
        );

        // Creating a new version must not modify the original.
        self::assertSame(
            ConfigurationTemplateStatus::ACTIVE,
            $template->getStatus(),
        );
    }

    /**
     * Ensures negative feature positions are rejected.
     */
    public function testNegativeFeaturePositionIsRejected(): void
    {
        $template = $this->createTemplate();

        $this->expectException(InvalidArgumentException::class);

        $template->addFeature(
            Uuid::v7()->toRfc4122(),
            [],
            -1,
        );
    }

    /**
     * Ensures invalid template codes are rejected.
     */
    public function testInvalidTemplateCodeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ConfigurationTemplate(
            'Invalid Code!',
            'Invalid template',
        );
    }

    /**
     * Ensures feature entries can be removed from a draft.
     */
    public function testRemoveFeature(): void
    {
        $template = $this->createTemplate();

        $feature = $template->addFeature(Uuid::v7()->toRfc4122());

        $template->removeFeature($feature->getId());

        self::assertCount(0, $template->getFeatures());
    }

    /**
     * Creates a fresh template for a test.
     */
    private function createTemplate(): ConfigurationTemplate
    {
        return new ConfigurationTemplate(
            'internet-radio',
            'Internet Radio',
        );
    }
}
