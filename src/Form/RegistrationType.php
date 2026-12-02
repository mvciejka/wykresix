<?php

namespace App\Form;

use App\Entity\Uzytkownik;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\IsTrue;

final class RegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('imie', TextType::class, ['label' => 'Imię', 'attr' => ['autocomplete' => 'given-name', 'maxlength' => 255]])
            ->add('email', EmailType::class, ['label' => 'Adres e-mail', 'attr' => ['autocomplete' => 'email', 'maxlength' => 254]])
            ->add('plainPassword', RepeatedType::class, PasswordField::options())
            ->add('acceptTerms', CheckboxType::class, [
                'mapped' => false,
                'label' => 'Akceptuję regulamin aplikacji.',
                'constraints' => [new IsTrue(message: 'Zaakceptuj regulamin, aby utworzyć konto.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Uzytkownik::class, 'csrf_token_id' => 'registration']);
    }
}
