<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareModelSpecificationAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Enum\HardwareConnectivity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Defines the administration form for hardware model specifications.
 *
 * Supports processor, memory, connectivity, GPIO, electrical,
 * temperature and additional feature specifications.
 *
 * Supported feature identifiers are entered one per line.
 * Voltage and temperature pairs are validated by the application
 * service and domain entity.
 */
final class HardwareModelSpecificationAdminType extends AbstractType
{
    /**
     * Builds the technical specification form.
     *
     * @param FormBuilderInterface $builder Form builder.
     * @param array<string, mixed> $options Form configuration options.
     */
    public function buildForm(
        FormBuilderInterface $builder,
        array $options,
    ): void {
        $editMode = $options['edit_mode'];

        $builder
            ->add('hardwareModel', EntityType::class, [
                'class' => HardwareModel::class,
                'choice_label' => static fn (HardwareModel $model): string =>
                    $model->getManufacturer()->getName().' '.$model->getName(),
                'placeholder' => 'Select a hardware model',
                'disabled' => $editMode,
                'constraints' => [
                    new Assert\NotNull(),
                ],
            ])
            ->add('architecture', TextType::class, [
                'required' => false,
                'empty_data' => '',
            ])
            ->add('processor', TextType::class, [
                'required' => false,
                'empty_data' => '',
            ])
            ->add('cpuFrequencyHz', IntegerType::class, [
                'required' => false,
            ])
            ->add('flashMemoryKb', IntegerType::class, [
                'required' => false,
            ])
            ->add('ramKb', IntegerType::class, [
                'required' => false,
            ])
            ->add('romKb', IntegerType::class, [
                'required' => false,
            ])
            ->add('connectivity', ChoiceType::class, [
                'choices' => array_combine(
                    array_map(
                        static fn (HardwareConnectivity $item): string =>
                        $item->label(),
                        HardwareConnectivity::cases()
                    ),
                    HardwareConnectivity::cases()
                ),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choice_label' => static fn (HardwareConnectivity $item): string =>
                $item->label(),
            ])
            ->add('gpioCount', IntegerType::class, [
                'required' => false,
            ])
            ->add('adcChannels', IntegerType::class, [
                'required' => false,
            ])
            ->add('dacChannels', IntegerType::class, [
                'required' => false,
            ])
            ->add('pwmChannels', IntegerType::class, [
                'required' => false,
            ])
            ->add('minimumOperatingTemperatureCelsius', IntegerType::class, [
                'required' => false,
                'label' => 'Minimum operating temperature (°C)',
            ])
            ->add('maximumOperatingTemperatureCelsius', IntegerType::class, [
                'required' => false,
                'label' => 'Maximum operating temperature (°C)',
            ])
            ->add('minimumOperatingVoltageMillivolts', IntegerType::class, [
                'required' => false,
                'label' => 'Minimum operating voltage (mV)',
            ])
            ->add('maximumOperatingVoltageMillivolts', IntegerType::class, [
                'required' => false,
                'label' => 'Maximum operating voltage (mV)',
            ])
            ->add('minimumLogicVoltageMillivolts', IntegerType::class, [
                'required' => false,
                'label' => 'Minimum logic voltage (mV)',
            ])
            ->add('maximumLogicVoltageMillivolts', IntegerType::class, [
                'required' => false,
                'label' => 'Maximum logic voltage (mV)',
            ])
            ->add('supportedFeatures', TextareaType::class, [
                'required' => false,
                'help' => 'Enter one feature identifier per line.',
                'attr' => [
                    'rows' => 5,
                    'placeholder' => "bluetooth_audio\nhardware_crypto\nlow_power",
                ],
            ])
            ->add('notes', TextareaType::class, [
                'required' => false,
            ]);

        /*
         * The DTO stores supportedFeatures as a list of strings,
         * while the form presents them as a multiline textarea.
         *
         * This transformer converts the list to newline-separated text
         * when displaying the form and converts submitted text back into
         * a normalized list of unique, non-empty feature identifiers.
         */
        $builder->get('supportedFeatures')->addModelTransformer(
            new CallbackTransformer(
                static fn (array $features): string =>
                implode("\n", $features),
                static function (?string $submittedFeatures): array {
                    $lines = preg_split(
                        '/\R/u',
                        $submittedFeatures ?? ''
                    ) ?: [];

                    $normalizedFeatures = array_map(
                        static fn (string $feature): string =>
                        trim($feature),
                        $lines
                    );

                    $normalizedFeatures = array_filter(
                        $normalizedFeatures,
                        static fn (string $feature): bool =>
                            $feature !== ''
                    );

                    return array_values(
                        array_unique($normalizedFeatures)
                    );
                }
            )
        );
    }

    /**
     * Configures the DTO and form options.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => HardwareModelSpecificationAdminData::class,
            'edit_mode' => false,
            'csrf_protection' => true,
        ]);

        $resolver->setAllowedTypes('edit_mode', 'bool');
    }
}
