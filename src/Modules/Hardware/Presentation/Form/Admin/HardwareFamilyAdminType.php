<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareFamilyAdminData;
use App\Modules\Hardware\Domain\Enum\HardwarePlatformType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Administration form for creating and editing hardware families.
 *
 * The code and platform type become immutable when a family is created.
 * Consequently, both fields are disabled when editing an existing family.
 */
final class HardwareFamilyAdminType extends AbstractType
{
    /**
     * Builds the hardware family form.
     *
     * @param FormBuilderInterface $builder Form builder.
     * @param array<string, mixed> $options Form configuration options.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void {

        $isEdit = $options['is_edit'];

        $builder
            ->add('code', TextType::class, [
                'label' => 'Family code',
                'disabled' => $isEdit,
                'attr' => [
                    'maxlength' => 64,
                    'autocomplete' => 'off',
                ],
            ])
            ->add('name', TextType::class, [
                'label' => 'Family name',
                'attr' => [
                    'maxlength' => 120,
                ],
            ])
            ->add('platformType', EnumType::class, [
                'class' => HardwarePlatformType::class,
                'choice_label' => static fn (
                    HardwarePlatformType $choice
                ): string => $choice->label(),
                'label' => 'Hardware platform',
                'disabled' => $isEdit,
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'rows' => 5,
                    'maxlength' => 10000,
                ],
            ])
            ->add('sortOrder', IntegerType::class, [
                'label' => 'Display order',
                'attr' => [
                    'min' => 0,
                ],
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ]);
    }

    /**
     * Configures the form data class and editing mode.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => HardwareFamilyAdminData::class, 'is_edit' => false,]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
