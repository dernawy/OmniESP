<?php


declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Form\Admin;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureProviderType;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureSupportLevel;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Defines the administrative form for feature implementation providers.
 *
 * Provider type is fixed after creation because changing the implementation
 * classification can alter how downstream catalog consumers interpret it.
 */
final class FeatureProviderFormType extends AbstractType
{
    /**
     * Builds the provider form fields.
     *
     * @param array<string, mixed> $options Form options.
     */
    public function buildForm(FormBuilderInterface $builder, array $options,): void {

        $builder
            ->add('code', TextType::class, [
                'label' => 'Provider code',
                'disabled' => $options['is_edit'],
                'attr' => [
                    'maxlength' => 100,
                    'placeholder' => 'ESP32_AUDIO_I2S',
                ],
                'help' => 'Unique uppercase identifier within this feature.',
            ])
            ->add('name', TextType::class, [
                'label' => 'Provider name',
                'attr' => [
                    'maxlength' => 150,
                ],
            ])
            ->add('providerType', ChoiceType::class, [
                'label' => 'Provider type',
                'choices' => [
                    'Native implementation' => FeatureProviderType::NATIVE,
                    'External library' => FeatureProviderType::LIBRARY,
                    'Framework integration' => FeatureProviderType::FRAMEWORK,
                    'Custom implementation' => FeatureProviderType::CUSTOM,
                ],
                'choice_value' => static fn (?FeatureProviderType $type): ?string =>
                $type?->value,
                'choice_label' => static fn (FeatureProviderType $type): string =>
                match ($type) {
                    FeatureProviderType::NATIVE => 'Native implementation',
                    FeatureProviderType::LIBRARY => 'External library',
                    FeatureProviderType::FRAMEWORK => 'Framework integration',
                    FeatureProviderType::CUSTOM => 'Custom implementation',
                },
                'disabled' => $options['is_edit'],
            ])
            ->add('platformCode', TextType::class, [
                'label' => 'Platform code',
                'attr' => [
                    'maxlength' => 100,
                    'placeholder' => 'ESP32',
                ],
                'help' => 'Use the platform catalog identifier, not a display name.',
            ])
            ->add('supportLevel', ChoiceType::class, [
                'label' => 'Support level',
                'choices' => [
                    'Catalogued' => FeatureSupportLevel::CATALOGUED,
                    'Supported' => FeatureSupportLevel::SUPPORTED,
                    'Experimental' => FeatureSupportLevel::EXPERIMENTAL,
                ],
                'choice_value' => static fn (?FeatureSupportLevel $level): ?string =>
                $level?->value,
                'choice_label' => static fn (FeatureSupportLevel $level): string =>
                match ($level) {
                    FeatureSupportLevel::CATALOGUED => 'Catalogued',
                    FeatureSupportLevel::SUPPORTED => 'Supported',
                    FeatureSupportLevel::EXPERIMENTAL => 'Experimental',
                },
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'empty_data' => '',
                'attr' => [
                    'rows' => 3,
                    'maxlength' => 5000,
                ],
            ])
            ->add('frameworkName', TextType::class, [
                'label' => 'Framework name',
                'required' => false,
                'empty_data' => '',
                'attr' => [
                    'maxlength' => 150,
                    'placeholder' => 'Arduino-ESP32',
                ],
            ])
            ->add('toolchainName', TextType::class, [
                'label' => 'Toolchain name',
                'required' => false,
                'empty_data' => '',
                'attr' => [
                    'maxlength' => 150,
                    'placeholder' => 'PlatformIO',
                ],
            ])
            ->add('versionConstraint', TextType::class, [
                'label' => 'Version constraint',
                'required' => false,
                'empty_data' => '',
                'attr' => [
                    'maxlength' => 100,
                    'placeholder' => '^3.0',
                ],
                'help' => 'Optional version range or compatibility expression.',
            ])
            ->add('metadataJson', TextareaType::class, [
                'label' => 'Provider metadata (JSON object)',
                'required' => false,
                'empty_data' => '{}',
                'attr' => [
                    'rows' => 8,
                    'spellcheck' => 'false',
                    'class' => 'font-monospace',
                ],
                'help' => 'Enter a JSON object. Maximum serialized size is 16 KB and nesting depth is limited by the domain value object.',
            ])
            ->add('isEnabled', CheckboxType::class, [
                'label' => 'Provider enabled',
                'required' => false,
            ]);
    }

    /**
     * Configures form options.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null, 'is_edit' => false,]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
