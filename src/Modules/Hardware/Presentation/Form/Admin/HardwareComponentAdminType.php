<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareComponentAdminData;
use App\Modules\Hardware\Domain\Enum\HardwareComponentCategory;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Defines the administration form for hardware components.
 */
final class HardwareComponentAdminType extends AbstractType
{
    /**
     * Builds the hardware component form.
     *
     * The component code is immutable and therefore disabled
     * when editing an existing component.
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
            ->add('code', TextType::class, [
                'label' => 'Component code',
                'disabled' => $isEdit,
                'attr' => [
                    'maxlength' => 40,
                    'autocomplete' => 'off',
                ],
            ])
            ->add('name', TextType::class, [
                'label' => 'Component name',
                'attr' => [
                    'maxlength' => 150,
                ],
            ])
            ->add('category', EnumType::class, [
                'class' => HardwareComponentCategory::class,
                'label' => 'Category',
                'placeholder' => 'Select a category',
            ])
            ->add('manufacturerName', TextType::class, [
                'label' => 'Manufacturer name',
                'required' => false,
                'attr' => [
                    'maxlength' => 150,
                ],
            ])
            ->add('modelReference', TextType::class, [
                'label' => 'Manufacturer model reference',
                'required' => false,
                'attr' => [
                    'maxlength' => 120,
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
            ])
            ->add('datasheetUrl', UrlType::class, [
                'label' => 'Datasheet URL',
                'required' => false,
                'attr' => [
                    'maxlength' => 2048,
                    'placeholder' => 'https://...',
                ],
            ])
            ->add('integratedComponent', CheckboxType::class, [
                'label' => 'Integrated component',
                'required' => false,
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ]);
    }

    /**
     * Configures the form DTO and custom options.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => HardwareComponentAdminData::class,
            'is_edit' => false,
            'csrf_protection' => true,
        ]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
