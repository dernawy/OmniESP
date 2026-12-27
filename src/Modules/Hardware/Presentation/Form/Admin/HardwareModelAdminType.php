<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareModelAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Enum\HardwareSupportLevel;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Provides the administration form for hardware models.
 *
 * Manufacturer, family and model code are disabled during editing
 * because the corresponding domain relationships are immutable.
 */
final class HardwareModelAdminType extends AbstractType
{
    /**
     * Builds the hardware model form.
     *
     * @param FormBuilderInterface $builder Form builder.
     * @param array<string, mixed> $options Form options.
     */
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $isEdit = $options['is_edit'];

        $builder
            ->add('manufacturer', EntityType::class, [
                'class' => HardwareManufacturer::class,
                'choice_label' => 'name',
                'label' => 'Manufacturer',
                'placeholder' => 'Select a manufacturer',
                'disabled' => $isEdit,
                'query_builder' => static function (
                    EntityRepository $repository
                ) use ($isEdit): QueryBuilder {
                    $queryBuilder = $repository->createQueryBuilder('manufacturer');

                    if (!$isEdit) {
                        $queryBuilder
                            ->andWhere('manufacturer.isActive = :active')
                            ->setParameter('active', true);
                    }

                    return $queryBuilder->orderBy('manufacturer.name', 'ASC');
                },
            ])
            ->add('family', EntityType::class, [
                'class' => HardwareFamily::class,
                'choice_label' => 'name',
                'label' => 'Hardware family',
                'placeholder' => 'Select a hardware family',
                'disabled' => $isEdit,
                'query_builder' => static function (EntityRepository $repository) use ($isEdit): QueryBuilder {
                    $queryBuilder = $repository->createQueryBuilder('family');

                    if (!$isEdit) {
                        $queryBuilder
                            ->andWhere('family.isActive = :active')
                            ->setParameter('active', true);
                    }

                    return $queryBuilder->orderBy('family.sortOrder', 'ASC')
                        ->addOrderBy('family.name', 'ASC');
                },
            ])
            ->add('modelCode', TextType::class, [
                'label' => 'Manufacturer model code',
                'disabled' => $isEdit,
                'attr' => [
                    'maxlength' => 100,
                    'autocomplete' => 'off',
                ],
            ])
            ->add('name', TextType::class, [
                'label' => 'Hardware model name',
                'attr' => ['maxlength' => 160],
            ])
            ->add('supportLevel', EnumType::class, [
                'class' => HardwareSupportLevel::class,
                'choice_label' => static fn (HardwareSupportLevel $level): string => match ($level) {
                    HardwareSupportLevel::CATALOGUED => 'Catalogued',
                    HardwareSupportLevel::SUPPORTED => 'Supported',
                    HardwareSupportLevel::EXPERIMENTAL => 'Experimental',
                },
                'label' => 'OmniESP support level',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'rows' => 5,
                    'maxlength' => 10000,
                ],
            ])
            ->add('datasheetUrl', TextType::class, [
                'label' => 'Manufacturer datasheet URL',
                'required' => false,
                'attr' => ['maxlength' => 2048],
            ])
            ->add('documentationUrl', TextType::class, [
                'label' => 'Official documentation URL',
                'required' => false,
                'attr' => ['maxlength' => 2048],
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ]);
    }

    /**
     * Configures the form DTO and editing mode.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => HardwareModelAdminData::class, 'is_edit' => false,]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
