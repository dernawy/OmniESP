<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwarePinAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Enum\HardwarePinType;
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
 * Defines the Symfony form for hardware pin administration.
 *
 * The owning hardware model, pin identifier and pin type are immutable
 * after creation and are disabled when editing an existing pin.
 *
 * Capabilities are represented by HardwarePinCapability enum values.
 * Symfony CSRF protection is enabled by default.
 */
final class HardwarePinAdminType extends AbstractType
{
    /**
     * Builds the hardware pin administration form.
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
            ->add('identifier', TextType::class, [
                'label' => 'Pin identifier',
                'disabled' => $editMode,
            ])
            ->add('label', TextType::class, [
                'required' => false,
            ])
            ->add('physicalNumber', IntegerType::class, [
                'required' => false,
            ])
            ->add('type', EnumType::class, [
                'class' => HardwarePinType::class,
                'choice_label' => static fn (HardwarePinType $type): string =>
                $type->label(),
                'disabled' => $editMode,
            ])
            ->add('capabilities', EnumType::class, [
                'class' => HardwarePinCapability::class,
                'choice_label' => static fn (HardwarePinCapability $capability): string =>
                $capability->label(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('maximumVoltageMillivolts', IntegerType::class, [
                'required' => false,
            ])
            ->add('bootStrapping', CheckboxType::class, [
                'required' => false,
            ])
            ->add('reserved', CheckboxType::class, [
                'required' => false,
            ])
            ->add('active', CheckboxType::class, [
                'required' => false,
            ])
            ->add('notes', TextareaType::class, [
                'required' => false,
            ]);
    }

    /**
     * Configures the DTO and supported form options.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => HardwarePinAdminData::class, 'edit_mode' => false, 'csrf_protection' => true,]);

        $resolver->setAllowedTypes('edit_mode', 'bool');
    }
}
