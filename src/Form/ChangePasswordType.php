<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Kennwortwechsel.
 *
 * Bewusst ohne `NotCompromisedPassword`: Diese Prüfung fragt einen fremden Dienst im
 * Internet. Eine Anwendung, die verspricht, nichts nach außen zu geben, darf beim
 * Kennwortwechsel keine Ausnahme machen — auch nicht für eine gute Sache.
 *
 * @extends AbstractType<null>
 */
final class ChangePasswordType extends AbstractType
{
    /**
     * Zwölf Zeichen. Länge trägt bei einem Kennwort mehr als Zeichenklassen: Eine Vorschrift
     * „Ziffer und Sonderzeichen" erzeugt vorhersagbare Muster, Länge nicht.
     */
    public const int MINIMUM_LENGTH = 12;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'profile.password.current',
                'mapped' => false,
                'constraints' => [
                    new NotBlank(),
                    new UserPassword(message: 'profile.password.wrong'),
                ],
            ])
            ->add('newPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'invalid_message' => 'profile.password.mismatch',
                'first_options' => ['label' => 'profile.password.new'],
                'second_options' => ['label' => 'profile.password.repeat'],
                'constraints' => [
                    new NotBlank(),
                    new Length(min: self::MINIMUM_LENGTH, minMessage: 'profile.password.too_short'),
                ],
            ]);
    }
}
