<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Form used to request an account email-address change.
 *
 * The email field is intentionally unmapped. The application service
 * performs the actual domain operation after the form is validated.
 */
final class ChangeEmailFormType extends AbstractType
{
    /**
     * Builds the new-email and confirmation fields.
     *
     * @param FormBuilderInterface $builder The form builder.
     * @param array<string, mixed> $options Form configuration options.
     */
    public function buildForm(
        FormBuilderInterface $builder,
        array $options,
    ): void {
        $builder->add('email', RepeatedType::class, [
            'type' => EmailType::class,
            'mapped' => false,
            'invalid_message' => 'The email addresses do not match.',
            'first_options' => [
                'label' => 'New email address',
                'attr' => [
                    'autocomplete' => 'email',
                    'placeholder' => 'Enter your new email address',
                ],
            ],
            'second_options' => [
                'label' => 'Confirm new email address',
                'attr' => [
                    'autocomplete' => 'off',
                    'placeholder' => 'Enter your new email address again',
                ],
            ],
            'constraints' => [
                new Assert\NotBlank(
                    message: 'Please enter your new email address.',
                ),
                new Assert\Email(
                    message: 'Please enter a valid email address.',
                ),
                new Assert\Length(
                    max: 180,
                    maxMessage: 'The email address cannot exceed {{ limit }} characters.',
                ),
            ],
        ]);
    }

    /**
     * Configures the form's data class.
     *
     * No entity is mapped because the email change must be verified first.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
