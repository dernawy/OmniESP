<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareManufacturerAdminData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Form used to create and edit hardware manufacturers.
 */
final class HardwareManufacturerAdminType extends AbstractType
{
    /**
     * Builds the manufacturer form.
     *
     * @param FormBuilderInterface $builder Form builder.
     * @param array<string, mixed> $options Form options.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void {

        $isEdit = $options['is_edit'];

        $builder
            ->add('code', TextType::class, [
                'label' => 'Manufacturer code',
                'disabled' => $isEdit,
                'attr' => ['maxlength' => 64, 'autocomplete' => 'off'],
            ])
            ->add('name', TextType::class, [
                'label' => 'Manufacturer name',
                'attr' => ['maxlength' => 160],
            ])
            ->add('websiteUrl', TextType::class, [
                'label' => 'Website URL',
                'required' => false,
                'attr' => [
                    'maxlength' => 2048,
                    'placeholder' => 'https://example.com',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 5, 'maxlength' => 10000],
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ]);
    }

    /**
     * Configures the DTO and editing mode.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => HardwareManufacturerAdminData::class, 'is_edit' => false,]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
