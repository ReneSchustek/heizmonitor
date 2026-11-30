<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Die Bestätigung, dass die App den QR-Code übernommen hat.
 *
 * @extends AbstractType<null>
 */
final class TwoFactorSetupType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('code', TextType::class, [
            'label' => 'two_factor.totp.code',
            'mapped' => false,
            'attr' => [
                'autocomplete' => 'one-time-code',
                'inputmode' => 'numeric',
                'autofocus' => true,
            ],
            'constraints' => [
                new NotBlank(),
                new Regex(pattern: '/^\d{6}$/', message: 'two_factor.totp.code_format'),
            ],
        ]);
    }
}
