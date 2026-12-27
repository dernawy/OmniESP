<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Form\Admin;

use App\Modules\Hardware\Application\DTO\HardwareInterfacePinAssignmentAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class HardwareInterfacePinAssignmentAdminType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void {
        /** @var HardwareInterface $hardwareInterface */
        $hardwareInterface = $options['hardware_interface'];

        $builder
            ->add('hardwarePin', EntityType::class, [
                'class' => HardwarePin::class,
                'label' => 'Hardware pin',
                'choice_label' => static function (HardwarePin $pin): string {
                    $label = $pin->getLabel();
                    return $pin->getIdentifier() .($label !== null && $label !== '' ? ' — '.$label : '');
                },
                'query_builder' => static function (EntityRepository $repository) use ($hardwareInterface) {
                    return $repository->createQueryBuilder('pin')
                        ->where('pin.hardwareModel = :hardwareModel')
                        ->andWhere('pin.active = :active')
                        ->setParameter('hardwareModel', $hardwareInterface->getHardwareModel())
                        ->setParameter('active', true)
                        ->orderBy('pin.identifier', 'ASC');
                },
                'placeholder' => 'Select a pin',
                'disabled' => $options['edit_mode'],
                'constraints' => [new Assert\NotNull()],
                'help' => 'Only active pins belonging to this interface hardware model are available.',
            ])
            ->add('signalName', TextType::class, [
                'label' => 'Signal name',
                'attr' => [
                    'placeholder' => 'For example: TX, RX, SDA, SCL, SCK, MOSI',
                    'maxlength' => 64,
                ],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 64),
                    new Assert\Regex(
                        pattern: '/^[A-Za-z][A-Za-z0-9_-]*$/',
                        message: 'Use a signal name starting with a letter and containing only letters, numbers, underscores or hyphens.'
                    ),
                ],
            ])
            ->add('required', CheckboxType::class, [
                'label' => 'Required signal',
                'required' => false,
            ])
            ->add('default', CheckboxType::class, [
                'label' => 'Default assignment',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => HardwareInterfacePinAssignmentAdminData::class, 'edit_mode' => false, 'csrf_protection' => true,]);

        $resolver->setRequired('hardware_interface');
        $resolver->setAllowedTypes('hardware_interface', HardwareInterface::class);
        $resolver->setAllowedTypes('edit_mode', 'bool');
    }
}
