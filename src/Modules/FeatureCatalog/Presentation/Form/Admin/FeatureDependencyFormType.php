<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Form\Admin;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureDependencyType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Defines the administrative form for FeatureCatalog relationships.
 *
 * Source and target features are selectable only when creating a relationship.
 * Existing relationship endpoints remain immutable during editing.
 */
final class FeatureDependencyFormType extends AbstractType
{
    /**
     * Builds the dependency form fields.
     *
     * @param array<string, mixed> $options Form options.
     */
    public function buildForm(
        FormBuilderInterface $builder,
        array $options,
    ): void {
        $includeEndpoints = (bool) $options['include_endpoints'];
        $features = $options['available_features'];

        if ($includeEndpoints) {
            $builder
                ->add('sourceFeature', ChoiceType::class, [
                    'label' => 'Source feature',
                    'choices' => $features,
                    'choice_label' => static fn (FeatureDefinition $feature): string =>
                    sprintf('%s (%s)', $feature->getName(), $feature->getCode()),
                    'choice_value' => static fn (?FeatureDefinition $feature): ?string =>
                    $feature?->getId(),
                    'placeholder' => 'Select the source feature',
                    'required' => true,
                ])
                ->add('targetFeature', ChoiceType::class, [
                    'label' => 'Target feature',
                    'choices' => $features,
                    'choice_label' => static fn (FeatureDefinition $feature): string =>
                    sprintf('%s (%s)', $feature->getName(), $feature->getCode()),
                    'choice_value' => static fn (?FeatureDefinition $feature): ?string =>
                    $feature?->getId(),
                    'placeholder' => 'Select the target feature',
                    'required' => true,
                ]);
        }

        $builder
            ->add('type', ChoiceType::class, [
                'label' => 'Relationship type',
                'choices' => [
                    'Required dependency' => FeatureDependencyType::REQUIRED,
                    'Incompatibility' => FeatureDependencyType::INCOMPATIBLE,
                    'Recommendation' => FeatureDependencyType::RECOMMENDED,
                ],
                'choice_value' => static fn (?FeatureDependencyType $type): ?string =>
                $type?->value,
                'choice_label' => static fn (FeatureDependencyType $type): string =>
                match ($type) {
                    FeatureDependencyType::REQUIRED => 'Required dependency',
                    FeatureDependencyType::INCOMPATIBLE => 'Incompatibility',
                    FeatureDependencyType::RECOMMENDED => 'Recommendation',
                },
                'required' => true,
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'empty_data' => '',
                'attr' => [
                    'rows' => 4,
                    'maxlength' => 2000,
                ],
                'help' => 'Optional explanation of this relationship.',
            ]);
    }

    /**
     * Configures the form options.
     *
     * @param OptionsResolver $resolver Form option resolver.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null, 'include_endpoints' => true, 'available_features' => [],]);

        $resolver->setAllowedTypes('include_endpoints', 'bool');
        $resolver->setAllowedTypes('available_features', 'array');
    }
}
