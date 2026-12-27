<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Form\Admin;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Defines the administrative form for creating and editing categories.
 *
 * The form is intentionally not bound directly to the Doctrine entity.
 * Its submitted values are passed to FeatureCategoryManagementService,
 * which applies changes through the entity's domain methods.
 */
final class FeatureCategoryType extends AbstractType
{
    /**
     * Builds the category form fields.
     *
     * @param FormBuilderInterface $builder Form builder.
     * @param array<string, mixed> $options Form options.
     */
    public function buildForm(FormBuilderInterface $builder, array $options,): void {

        if ($options['include_code']) {
            $builder->add('code', TextType::class, [
                'label' => 'Category code',
                'help' => 'Unique identifier. Use uppercase letters, numbers and underscores.',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 80),
                    new Regex(pattern: '/^[A-Za-z][A-Za-z0-9_]*$/', message: 'Use a letter followed by letters, numbers or underscores.',),
                ],
                'attr' => [
                    'maxlength' => 80,
                    'autocomplete' => 'off',
                ],
            ]);
        }

        $builder
            ->add('name', TextType::class, [
                'label' => 'Category name',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 160),
                ],
                'attr' => [
                    'maxlength' => 160,
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'constraints' => [
                    new Length(max: 2000),
                ],
                'attr' => [
                    'rows' => 4,
                    'maxlength' => 2000,
                ],
            ])
            ->add('parent', ChoiceType::class, [
                'label' => 'Parent category',
                'required' => false,
                'placeholder' => 'No parent category',
                'choices' => $options['available_categories'],
                'choice_label' => static fn (FeatureCategory $category): string =>
                sprintf('%s (%s)', $category->getName(), $category->getCode()),
                'choice_value' => static fn (?FeatureCategory $category): string =>
                    $category?->getId() ?? '',
            ])
            ->add('position', IntegerType::class, [
                'label' => 'Display position',
                'constraints' => [
                    new \Symfony\Component\Validator\Constraints\GreaterThanOrEqual(0),
                ],
                'attr' => [
                    'min' => 0,
                    'step' => 1,
                ],
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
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
