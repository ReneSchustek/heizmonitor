<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\SmartHomeConnection;
use App\Service\ProviderRegistry;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Der Zugang zu einer Anlage.
 *
 * Das Kennwort ist nicht abgebildet. Ein abgebildetes Feld müsste den gespeicherten
 * Wert in die Seite schreiben, um ihn beim Speichern unverändert zurückzubekommen — damit
 * stünde das Kennwort im Quelltext jeder Bearbeitungsseite. Leer gelassen bleibt es, wie
 * es war; das trägt der Controller ein.
 *
 * @extends AbstractType<SmartHomeConnection>
 */
final class SmartHomeConnectionType extends AbstractType
{
    /** Eine Dauer nach ISO 8601, wie sie auch die Einstellungen verwenden — aber nie null. */
    private const string DURATION_PATTERN = '/^P(?!$)(?=.*[1-9])(\d+Y)?(\d+M)?(\d+D)?(T(?=\d)(\d+H)?(\d+M)?(\d+S)?)?$/';

    public function __construct(
        private readonly ProviderRegistry $providers,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'connection.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('providerKind', ChoiceType::class, [
                'label' => 'connection.kind',
                'choices' => $this->providers->choices(),
                'constraints' => [new NotBlank()],
            ])
            ->add('address', TextType::class, [
                'label' => 'connection.address',
                'help' => 'connection.address_help',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 255),
                    new Regex(pattern: '#^https?://[^\s]+$#', message: 'connection.address_invalid'),
                ],
            ])
            ->add('username', TextType::class, [
                'label' => 'connection.username',
                'required' => false,
                'empty_data' => '',
                'constraints' => [new Length(max: 120)],
            ])
            ->add('password', PasswordType::class, [
                'label' => 'connection.password',
                'help' => 'connection.password_help',
                'required' => false,
                'mapped' => false,
                'always_empty' => true,
            ])
            ->add('pollInterval', TextType::class, [
                'label' => 'connection.poll_interval',
                'help' => 'connection.poll_interval_help',
                'required' => false,
                'constraints' => [new Regex(pattern: self::DURATION_PATTERN, message: 'connection.poll_interval_invalid')],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'connection.active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SmartHomeConnection::class]);
    }
}
