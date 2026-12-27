<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Defines the public user registration form.
 *
 * This form collects the identity information and credentials
 * required to create a new OmniESP user account.
 *
 * It does not persist entities directly. Registration is delegated
 * to UserRegistrationService.
 *
 * Password confirmation is handled by Symfony's RepeatedType.
 * CSRF protection is enabled through Symfony's form framework.
 */
final class RegistrationFormType extends AbstractType
{
    /**
     * Builds the registration form fields and validation constraints.
     *
     * @param FormBuilderInterface $builder Form builder.
     * @param array<string, mixed> $options Resolved form options.
     *
     * @return void
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void {
        $builder

            /*
             * User's first name.
             */
            ->add('firstName', TextType::class, [
                'label' => 'First name',
                'trim' => true,
                'attr' => [
                    'autocomplete' => 'given-name',
                    'placeholder' => 'Enter your first name',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Please enter your first name.'),
                    new Assert\Length(max: 100, maxMessage: 'Your first name cannot exceed {{ limit }} characters.'),
                ],
            ])

            /*
             * User's last name.
             */
            ->add('lastName', TextType::class, [
                'label' => 'Last name',
                'trim' => true,
                'attr' => [
                    'autocomplete' => 'family-name',
                    'placeholder' => 'Enter your last name',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Please enter your last name.'),
                    new Assert\Length(max: 100, maxMessage: 'Your last name cannot exceed {{ limit }} characters.'),
                ],
            ])

            /*
             * Username used as an alternative login identifier.
             *
             * Uppercase characters are accepted here because the
             * User entity normalizes usernames to lowercase.
             */
            ->add('username', TextType::class, [
                'label' => 'Username',
                'trim' => true,
                'attr' => [
                    'autocomplete' => 'username',
                    'placeholder' => 'Choose a username',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Please choose a username.'),
                    new Assert\Length(min: 3, max: 50, minMessage: 'Your username must contain at least {{ limit }} characters.', maxMessage: 'Your username cannot exceed {{ limit }} characters.'),
                    new Assert\Regex(pattern: '/^[a-zA-Z0-9_-]+$/', message: 'Use only letters, numbers, underscores and hyphens.'),
                ],
            ])

            /*
             * Email address used as the canonical security identifier.
             */
            ->add('email', EmailType::class, [
                'label' => 'Email address',
                'trim' => true,
                'attr' => [
                    'autocomplete' => 'email',
                    'placeholder' => 'Enter your email address',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Please enter your email address.'),
                    new Assert\Email(message: 'Please enter a valid email address.'),
                    new Assert\Length(max: 180, maxMessage: 'Your email address cannot exceed {{ limit }} characters.'),
                ],
            ])

            /*
             * Password and password confirmation.
             *
             * RepeatedType ensures both values match before the form
             * can be considered valid.
             *
             * Password whitespace is deliberately preserved.
             */
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'invalid_message' => 'The password confirmation does not match.',
                'required' => true,
                'first_options' => [
                    'label' => 'Password',
                    'attr' => [
                        'autocomplete' => 'new-password',
                        'placeholder' => 'Create a strong password',
                    ],
                ],
                'second_options' => [
                    'label' => 'Confirm password',
                    'attr' => [
                        'autocomplete' => 'new-password',
                        'placeholder' => 'Enter your password again',
                    ],
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Please create a password.'),
                    new Assert\Length(min: 12, max: 4096, minMessage: 'Your password must contain at least {{ limit }} characters.', maxMessage: 'Your password is too long.'),
                ],
            ]);
    }

    /**
     * Configures the registration form options.
     *
     * The form uses an array as its data structure because registration
     * is handled by an application service rather than directly mapping
     * submitted data onto a Doctrine entity.
     *
     * @param OptionsResolver $resolver Form options resolver.
     *
     * @return void
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'registration',
        ]);
    }
}
