<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ForgotPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'Adres e-mail',
            'attr' => ['autocomplete' => 'email', 'maxlength' => 254],
            'constraints' => [
                new Assert\NotBlank(message: 'Podaj adres e-mail.'),
                new Assert\Email(message: 'Podaj poprawny adres e-mail.'),
                new Assert\Length(max: 254, maxMessage: 'Adres e-mail jest zbyt długi.'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'forgot_password']);
    }
}
