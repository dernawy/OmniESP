<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareInterfaceAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Enum\HardwareInterfaceType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Defines the administration form for hardware interfaces.
 *
 * Immutable interface properties are disabled during editing.
 * Mutable descriptive and technical properties remain editable.
 *
 * CSRF protection is enabled through Symfony form configuration.
 */
final class HardwareInterfaceAdminType extends AbstractType
{
    /**
     * Builds the hardware interface administration form.
     *
     * @param FormBuilderInterface $builder Form builder.
     * @param array<string, mixed> $options Form configuration options.
     */
    public function buildForm(FormBuilderInterface $builder, array $options,): void {

        $editMode = $options['edit_mode'];

        $builder
            ->add('hardwareModel', EntityType::class, [
                'class' => HardwareModel::class,
                'choice_label' => static fn (HardwareModel $model): string =>
                    $model->getManufacturer()->getName().' '.$model->getName(),
                'placeholder' => 'Select a hardware model',
                'disabled' => $editMode,
            ])
            ->add('code', TextType::class, [
                'disabled' => $editMode,
            ])
            ->add('type', EnumType::class, [
                'class' => HardwareInterfaceType::class,
                'choice_label' => static fn (HardwareInterfaceType $type): string =>
                $type->label(),
                'disabled' => $editMode,
            ])
            ->add('name', TextType::class)
            ->add('description', TextareaType::class, [
                'required' => false,
            ])
            ->add('maximumFrequencyHz', IntegerType::class, [
                'required' => false,
            ])
            ->add('hardwarePeripheral', CheckboxType::class, [
                'required' => false,
                'disabled' => $editMode,
            ])
            ->add('supportsMultipleDevices', CheckboxType::class, [
                'required' => false,
            ])
            ->add('active', CheckboxType::class, [
                'required' => false,
            ]);
    }

    /**
     * Configures the form data class and supported options.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => HardwareInterfaceAdminData::class, 'edit_mode' => false, 'csrf_protection' => true,]);

        $resolver->setAllowedTypes('edit_mode', 'bool');
    }
}
