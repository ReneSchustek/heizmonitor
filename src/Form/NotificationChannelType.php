<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\NotificationChannel;
use App\Entity\Property;
use App\Enum\NotificationChannelKind;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Ein Versandweg.
 *
 * Das Feld für den Schlüssel ist immer leer. Ein hinterlegter Schlüssel wird nie
 * angezeigt — auch nicht als Sternchenkette, denn dann müsste er dafür entschlüsselt werden.
 * Wer ihn ändern will, trägt einen neuen ein; wer ihn loswerden will, entfernt ihn eigens.
 *
 * Die Art steht nach dem Anlegen fest. Ein Weg, der von E-Mail zu Gotify wechselt, ist
 * ein anderer Weg — mit anderer Adresse und anderem Schlüssel.
 *
 * @extends AbstractType<NotificationChannel>
 */
final class NotificationChannelType extends AbstractType
{
    /**
     * @param list<string> $availableLocales
     */
    public function __construct(
        #[Autowire('%app.available_locales%')]
        private readonly array $availableLocales,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $data = $builder->getData();
        $existing = $data instanceof NotificationChannel ? $data : null;

        $builder
            ->add('name', TextType::class, [
                'label' => 'notification.channel.name',
                'help' => 'notification.channel.name_help',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('kind', EnumType::class, [
                'label' => 'notification.channel.kind',
                'class' => NotificationChannelKind::class,
                'choice_label' => static fn (NotificationChannelKind $kind): string => $kind->label(),
                'choice_translation_domain' => 'messages',
                'disabled' => null !== $existing?->getId(),
                'mapped' => false,
                'data' => $existing?->getKind(),
            ])
            ->add('endpoint', TextType::class, [
                'label' => 'notification.channel.endpoint',
                'required' => false,
                'constraints' => [new Length(max: 255)],
            ])
            ->add('recipient', TextType::class, [
                'label' => 'notification.channel.recipient_field',
                'required' => false,
                'empty_data' => '',
                'constraints' => [new Length(max: 255)],
            ])
            ->add('secret', PasswordType::class, [
                'label' => 'notification.channel.secret',
                'help' => 'notification.channel.secret_help',
                'required' => false,
                // Nie vorbelegt: Ein Feld, das den Schlüssel zurückspielt, ist ein Feld, aus
                // dem er wieder herauskommt.
                'always_empty' => true,
            ])
            // Die Sprache hängt am Weg und nicht am Konto: Ein Empfänger ist eine Adresse
            // oder ein Thema und muss kein Konto dieser Anwendung sein.
            ->add('locale', ChoiceType::class, [
                'label' => 'notification.channel.locale',
                'help' => 'notification.channel.locale_help',
                'choices' => $this->localeChoices(),
                'required' => false,
                'placeholder' => 'notification.channel.locale_default',
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'notification.channel.active',
                'help' => 'notification.channel.active_help',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => NotificationChannel::class,
            'empty_data' => static fn (FormInterface $form): ?NotificationChannel => self::channelFrom($form),
        ]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }

    /**
     * Baut den Weg aus Name und Art — beides trägt der Konstruktor.
     *
     * @param FormInterface<NotificationChannel> $form
     */
    private static function channelFrom(FormInterface $form): ?NotificationChannel
    {
        $property = $form->getConfig()->getOption('property');
        \assert($property instanceof Property);

        $name = $form->get('name')->getData();
        $kind = $form->get('kind')->getData();

        if (!\is_string($name) || '' === trim($name) || !$kind instanceof NotificationChannelKind) {
            return null;
        }

        return new NotificationChannel($property, $name, $kind);
    }

    /**
     * Jede Sprache steht in ihrer eigenen Sprache da: Wer Englisch sucht, sucht nicht nach
     * „Englisch".
     *
     * @return array<string, string>
     */
    private function localeChoices(): array
    {
        $choices = [];

        foreach ($this->availableLocales as $locale) {
            $choices[\Locale::getDisplayLanguage($locale, $locale)] = $locale;
        }

        return $choices;
    }
}
