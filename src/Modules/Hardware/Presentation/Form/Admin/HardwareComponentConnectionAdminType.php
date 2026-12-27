<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareComponentConnectionAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareComponent;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Enum\HardwareConnectionType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Defines the administration form for hardware component connections.
 */
final class HardwareComponentConnectionAdminType extends AbstractType
{
    /**
     * Builds the connection form.
     *
     * Signals are represented as a collection of text values.
     * Domain-level validation remains responsible for validating
     * the compatibility of the selected connection and signals.
     *
     * @param FormBuilderInterface<array<string, mixed>> $builder
     * @param array<string, mixed> $options
     */
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('component', EntityType::class, [
                'class' => HardwareComponent::class,
                'label' => 'Hardware component',
                'placeholder' => 'Select a component',
            ])
            ->add('hardwareModel', EntityType::class, [
                'class' => HardwareModel::class,
                'label' => 'Hardware model',
                'placeholder' => 'Select a hardware model',
            ])
            ->add('hardwareInterface', EntityType::class, [
                'class' => HardwareInterface::class,
                'label' => 'Hardware interface',
                'placeholder' => 'No specific interface',
                'required' => false,
            ])
            ->add('connectionType', EnumType::class, [
                'class' => HardwareConnectionType::class,
                'label' => 'Connection type',
                'placeholder' => 'Select a connection type',
            ])
            ->add('signals', CollectionType::class, [
                'label' => 'Connection signals',
                'entry_type' => \Symfony\Component\Form\Extension\Core\Type\TextType::class,
                'entry_options' => [
                    'required' => false,
                ],
                'allow_add' => true,
                'allow_delete' => true,
                'prototype' => true,
                'required' => false,
            ])
            ->add('requiresPhysicalPins', CheckboxType::class, [
                'label' => 'Requires physical pins',
                'required' => false,
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ]);
    }

    /**
     * Configures the connection DTO and custom options.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => HardwareComponentConnectionAdminData::class,
            'is_edit' => false,
            'csrf_protection' => true,
        ]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
