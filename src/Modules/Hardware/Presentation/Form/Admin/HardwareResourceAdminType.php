<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareResourceAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Enum\HardwareResourceSharingPolicy;
use App\Modules\Hardware\Domain\Enum\HardwareResourceType;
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
 * Defines the administration form for hardware resources.
 */
final class HardwareResourceAdminType extends AbstractType
{
    /**
     * Builds the hardware resource form.
     *
     * The resource code, model, type and physical associations are
     * treated as immutable after creation.
     *
     * @param FormBuilderInterface<array<string, mixed>> $builder
     * @param array<string, mixed> $options
     */
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $isEdit = $options['is_edit'];

        $builder
            ->add('hardwareModel', EntityType::class, [
                'class' => HardwareModel::class,
                'label' => 'Hardware model',
                'placeholder' => 'Select a hardware model',
                'disabled' => $isEdit,
            ])
            ->add('hardwarePin', EntityType::class, [
                'class' => HardwarePin::class,
                'label' => 'Hardware pin',
                'placeholder' => 'No specific pin',
                'required' => false,
                'disabled' => $isEdit,
            ])
            ->add('hardwareInterface', EntityType::class, [
                'class' => HardwareInterface::class,
                'label' => 'Hardware interface',
                'placeholder' => 'No specific interface',
                'required' => false,
                'disabled' => $isEdit,
            ])
            ->add('code', TextType::class, [
                'label' => 'Resource code',
                'disabled' => $isEdit,
                'attr' => [
                    'maxlength' => 40,
                    'autocomplete' => 'off',
                ],
            ])
            ->add('name', TextType::class, [
                'label' => 'Resource name',
            ])
            ->add('type', EnumType::class, [
                'class' => HardwareResourceType::class,
                'label' => 'Resource type',
                'placeholder' => 'Select a resource type',
                'disabled' => $isEdit,
            ])
            ->add('sharingPolicy', EnumType::class, [
                'class' => HardwareResourceSharingPolicy::class,
                'label' => 'Sharing policy',
                'placeholder' => 'Select a sharing policy',
            ])
            ->add('capacity', IntegerType::class, [
                'label' => 'Capacity',
                'required' => false,
            ])
            ->add('capacityUnit', TextType::class, [
                'label' => 'Capacity unit',
                'required' => false,
                'attr' => [
                    'maxlength' => 40,
                ],
            ])
            ->add('unit', TextType::class, [
                'label' => 'Unit',
                'required' => false,
                'attr' => [
                    'maxlength' => 50,
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ]);
    }

    /**
     * Configures the resource DTO and custom options.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => HardwareResourceAdminData::class,
            'is_edit' => false,
            'csrf_protection' => true,
        ]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
