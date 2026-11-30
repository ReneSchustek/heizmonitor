<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Das eigene Profil: Anzeigename, Sprache und Zeitzone.
 *
 * Die Zeitzone bestimmt nur die Anzeige; gespeichert wird in UTC, gleich was hier steht.
 *
 * @extends AbstractType<User>
 */
final class ProfileType extends AbstractType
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
        $builder
            ->add('displayName', TextType::class, [
                'label' => 'profile.display_name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('locale', ChoiceType::class, [
                'label' => 'profile.locale',
                'choices' => $this->localeChoices(),
            ])
            ->add('timezone', TimezoneType::class, [
                'label' => 'profile.timezone',
                // Die Anzeige rechnet aus UTC in diese Zeitzone um. Ein falscher Wert
                // verschiebt Messwerte über Tagesgrenzen.
                'help' => 'profile.timezone_help',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }

    /**
     * Angeboten wird, wofür es einen Übersetzungskatalog gibt. Die Liste wächst von selbst,
     * sobald eine Sprache hinzukommt — eine hier eingetragene Sprache ohne Katalog wäre ein
     * Versprechen, das die Anwendung nicht hält.
     *
     * @return array<string, string>
     */
    private function localeChoices(): array
    {
        $choices = [];

        foreach ($this->availableLocales as $locale) {
            // Jede Sprache steht in ihrer eigenen Sprache da: Wer Englisch sucht, sucht
            // nicht nach „Englisch".
            $choices[\Locale::getDisplayLanguage($locale, $locale)] = $locale;
        }

        return $choices;
    }
}
