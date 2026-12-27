<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Form;

use App\Modules\User\Domain\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

final class ProfileFormType extends AbstractType
{
    /**
     * Builds the form used to update a user's personal profile.
     *
     * The email address is deliberately excluded because changing it
     * requires a separate email-verification process.
     *
     * @param FormBuilderInterface $builder The form builder.
     * @param array<string, mixed> $options The configured form options.
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void {

        $builder
            ->add('firstName', TextType::class, [
                'label' => 'First name',
                'constraints' => [
                    new NotBlank(message: 'Please enter your first name.'),
                    new Length(max: 100, maxMessage: 'Your first name cannot exceed {{ limit }} characters.'),
                ],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Last name',
                'constraints' => [
                    new NotBlank(message: 'Please enter your last name.'),
                    new Length(max: 100, maxMessage: 'Your last name cannot exceed {{ limit }} characters.'),
                ],
            ])
            ->add('username', TextType::class, [
                'label' => 'Username',
                'constraints' => [
                    new NotBlank(message: 'Please enter a username.'),
                    new Length(min: 3, max: 50, minMessage: 'Your username must contain at least {{ limit }} characters.', maxMessage: 'Your username cannot exceed {{ limit }} characters.'),
                    new Regex(pattern: '/^[a-zA-Z0-9_.-]+$/', message: 'Your username can contain only letters, numbers, dots, underscores and hyphens.'),
                ],
            ]);
    }

    /**
     * Configures the form's underlying data class.
     *
     * @param OptionsResolver $resolver The form options resolver.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class,]);
    }
}

