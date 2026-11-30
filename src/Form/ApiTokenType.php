<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\ApiScope;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Ein Zugriffstoken anlegen.
 *
 * Der Rechteumfang wird ausgewählt und nicht vorgegeben. „Steuern" steht mit seiner
 * Warnung daneben: Ein Token, das Heizungen verstellt, soll niemand nebenbei vergeben.
 *
 * Der Name ist Pflicht. „Token 3" nützt niemandem, wenn in einem Jahr die Frage lautet,
 * welchen davon man widerrufen darf.
 *
 * Das Ablaufdatum darf leer bleiben: Ein Token für die eigene Hausautomation, das jedes Jahr
 * abliefe, wäre eine Störung mit Ansage. Wer eines für einen Versuch anlegt, setzt eines.
 *
 * @extends AbstractType<null>
 */
final class ApiTokenType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'api.token.name',
                'help' => 'api.token.name_help',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('umfang', EnumType::class, [
                'label' => 'api.token.scopes',
                'help' => 'api.token.scopes_help',
                'class' => ApiScope::class,
                'multiple' => true,
                'expanded' => true,
                'data' => [ApiScope::Read],
                'choice_label' => static fn (ApiScope $scope): string => $scope->label(),
                'help_html' => false,
                'constraints' => [new Count(min: 1)],
            ])
            ->add('ablauf', DateType::class, [
                'label' => 'api.token.expires',
                'help' => 'api.token.expires_help',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null]);
    }
}
