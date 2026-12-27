<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Form\Admin;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureParameterDataType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Administration form for feature parameter definitions.
 *
 * The form uses an array instead of binding directly to the Doctrine entity.
 * This keeps the domain entity responsible for validation and mutations.
 */
final class FeatureParameterDefinitionType extends AbstractType
{
    /**
     * Builds the feature parameter administration form.
     *
     * @param array<string, mixed> $options Form options.
     */
    public function buildForm(
        FormBuilderInterface $builder,
        array $options,
    ): void {
        $isEdit = (bool) $options['is_edit'];

        $builder
            ->add('code', TextType::class, [
                'label' => 'Parameter code',
                'disabled' => $isEdit,
                'attr' => [
                    'placeholder' => 'e.g. BUFFER_SIZE',
                    'maxlength' => 100,
                ],
            ])
            ->add('name', TextType::class, [
                'label' => 'Name',
                'attr' => [
                    'maxlength' => 160,
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'maxlength' => 10000,
                ],
            ])
            ->add('dataType', ChoiceType::class, [
                'label' => 'Data type',
                'choices' => [
                    'String' => FeatureParameterDataType::STRING,
                    'Integer' => FeatureParameterDataType::INTEGER,
                    'Decimal' => FeatureParameterDataType::DECIMAL,
                    'Boolean' => FeatureParameterDataType::BOOLEAN,
                    'URL' => FeatureParameterDataType::URL,
                    'Enumeration' => FeatureParameterDataType::ENUM,
                    'JSON' => FeatureParameterDataType::JSON,
                ],
                'choice_value' => static fn (?FeatureParameterDataType $type): ?string => $type?->value,
                'choice_label' => static fn (FeatureParameterDataType $type): string => ucfirst(strtolower($type->name)),
                'disabled' => $isEdit,
            ])
            ->add('isRequired', CheckboxType::class, [
                'label' => 'Required parameter',
                'required' => false,
            ])
            ->add('defaultValueJson', TextareaType::class, [
                'label' => 'Default value (JSON)',
                'required' => false,
                'help' => 'Enter a valid JSON value. Leave empty to remove the default.',
                'attr' => [
                    'rows' => 3,
                    'placeholder' => '"https://example.com/stream.mp3"',
                ],
            ])
            ->add('validationRulesJson', TextareaType::class, [
                'label' => 'Validation rules (JSON object)',
                'required' => false,
                'help' => 'Examples: {"min": 4, "max": 256} or {"minLength": 1, "maxLength": 100}.',
                'attr' => [
                    'rows' => 5,
                    'spellcheck' => 'false',
                ],
            ])
            ->add('allowedValuesJson', TextareaType::class, [
                'label' => 'Allowed values (JSON array)',
                'required' => false,
                'help' => 'Required for ENUM parameters. Example: ["MP3", "AAC"].',
                'attr' => [
                    'rows' => 3,
                    'spellcheck' => 'false',
                ],
            ])
            ->add('unit', TextType::class, [
                'label' => 'Unit',
                'required' => false,
                'attr' => [
                    'maxlength' => 40,
                    'placeholder' => 'e.g. KB, ms, Hz',
                ],
            ])
            ->add('position', IntegerType::class, [
                'label' => 'Display position',
                'attr' => [
                    'min' => 0,
                ],
            ])
            ->add('isAdvanced', CheckboxType::class, [
                'label' => 'Advanced configuration',
                'required' => false,
            ]);
    }

    /**
     * Configures the form options.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null, 'is_edit' => false, 'csrf_protection' => true,]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
