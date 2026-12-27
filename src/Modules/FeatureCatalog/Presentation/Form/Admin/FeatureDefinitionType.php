<?php


declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Form\Admin;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Defines the administrative form for feature definitions.
 *
 * The form is not mapped directly to FeatureDefinition. The application
 * service applies the submitted values through domain methods.
 */
final class FeatureDefinitionType extends AbstractType
{
    /**
     * Builds the feature definition form.
     *
     * @param FormBuilderInterface $builder Form builder.
     * @param array<string, mixed> $options Form options.
     */
    public function buildForm(
        FormBuilderInterface $builder,
        array $options,
    ): void {
        if ($options['include_code']) {
            $builder->add('code', TextType::class, [
                'label' => 'Feature code',
                'help' => 'Unique, permanent identifier. Use uppercase letters, numbers and underscores.',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 100),
                    new Regex(
                        pattern: '/^[A-Za-z][A-Za-z0-9_]*$/',
                        message: 'Use a letter followed by letters, numbers or underscores.',
                    ),
                ],
                'attr' => [
                    'maxlength' => 100,
                    'autocomplete' => 'off',
                ],
            ]);
        }

        $builder
            ->add('name', TextType::class, [
                'label' => 'Feature name',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 180),
                ],
                'attr' => [
                    'maxlength' => 180,
                ],
            ])
            ->add('category', ChoiceType::class, [
                'label' => 'Category',
                'placeholder' => 'Select a category',
                'choices' => $options['available_categories'],
                'choice_label' => static fn (FeatureCategory $category): string =>
                sprintf('%s (%s)', $category->getName(), $category->getCode()),
                'choice_value' => static fn (?FeatureCategory $category): string =>
                    $category?->getId() ?? '',
                'constraints' => [
                    new NotBlank(message: 'Select a category.'),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'constraints' => [
                    new Length(max: 20000),
                ],
                'attr' => [
                    'rows' => 5,
                    'maxlength' => 20000,
                ],
            ])
            ->add('metadataJson', TextareaType::class, [
                'label' => 'Feature metadata (JSON object)',
                'help' => 'Enter a valid JSON object. Use {} when no additional metadata is required.',
                'required' => false,
                'attr' => [
                    'rows' => 8,
                    'spellcheck' => 'false',
                    'class' => 'font-monospace',
                ],
            ]);
    }

    /**
     * Configures form options.
     *
     * @param OptionsResolver $resolver Form options resolver.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null, 'include_code' => true, 'available_categories' => [],]);

        $resolver->setAllowedTypes('include_code', 'bool');
        $resolver->setAllowedTypes('available_categories', 'array');
    }
}
