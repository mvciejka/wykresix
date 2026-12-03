<?php

namespace App\Form;

use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Validator\Constraints as Assert;

final class PasswordField
{
    public static function options(): array
    {
        return [
            'type' => PasswordType::class,
            'mapped' => false,
            'invalid_message' => 'Podane hasła muszą być takie same.',
            'first_options' => [
                'label' => 'Hasło',
                'help' => 'Minimum 6 znaków, w tym co najmniej jedna cyfra.',
                'attr' => ['autocomplete' => 'new-password', 'minlength' => 6, 'maxlength' => 72, 'pattern' => '.*[0-9].*'],
            ],
            'second_options' => [
                'label' => 'Powtórz hasło',
                'attr' => ['autocomplete' => 'new-password', 'minlength' => 6, 'maxlength' => 72],
            ],
            'constraints' => [
                new Assert\NotBlank(message: 'Podaj hasło.'),
                new Assert\Length(min: 6, minMessage: 'Hasło musi mieć co najmniej 6 znaków.'),
                new Assert\Regex(pattern: '/[0-9]/', message: 'Hasło musi zawierać co najmniej jedną cyfrę.'),
                new Assert\Length(max: 72, countUnit: Assert\Length::COUNT_BYTES, maxMessage: 'Hasło jest zbyt długie.'),
                new Assert\Regex(pattern: '/\x00/', match: false, message: 'Hasło zawiera niedozwolony znak.'),
            ],
        ];
    }
}
