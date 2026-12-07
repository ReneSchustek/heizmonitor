<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Property;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Ein Objekt.
 *
 * Zeitzone und Währung stehen hier und nicht nur global: Sie gehören zum Ort. Eine
 * Ferienwohnung im Ausland rechnet in einer anderen Währung ab, und ihre Messwerte gehören
 * in ihre Zeitzone.
 *
 * @extends AbstractType<Property>
 */
final class PropertyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'property.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('address', TextareaType::class, [
                'label' => 'property.address',
                'required' => false,
                'help' => 'property.address_help',
            ])
            // Von Hand und nie von selbst ermittelt: Der Standort einer Wohnung ist ein
            // persönliches Datum. Ein Textfeld und kein Zahlenfeld, aus demselben Grund wie
            // beim Betrag — ein `number` gäbe den Wert als Gleitkommazahl an den Server.
            ->add('latitude', TextType::class, [
                'label' => 'property.latitude',
                'required' => false,
                'help' => 'property.coordinates_help',
                'constraints' => [new Regex(pattern: '/^-?(90(\.0{1,6})?|[1-8]?\d(\.\d{1,6})?)$/', message: 'property.latitude_format')],
            ])
            ->add('longitude', TextType::class, [
                'label' => 'property.longitude',
                'required' => false,
                'constraints' => [new Regex(pattern: '/^-?(180(\.0{1,6})?|(1[0-7]\d|[1-9]?\d)(\.\d{1,6})?)$/', message: 'property.longitude_format')],
            ])
            ->add('timezone', TimezoneType::class, [
                'label' => 'property.timezone',
                'help' => 'property.timezone_help',
            ])
            // Ein Textfeld und keine Auswahlliste: Die fertige Liste des Rahmenwerks
            // brächte ein weiteres Paket mit, und eine selbst gepflegte wäre am Tag ihrer
            // Aufnahme veraltet. Das Kürzel steht in der Abrechnung und wird nicht
            // umgerechnet — geprüft wird deshalb die Form, nicht die Gültigkeit.
            ->add('currency', TextType::class, [
                'label' => 'property.currency',
                'help' => 'property.currency_help',
                'constraints' => [
                    new NotBlank(),
                    new Regex(pattern: '/^[A-Z]{3}$/', message: 'property.currency_format'),
                ],
            ])
            // Feste Auswahl statt freier Dauer: Die Zahl entscheidet über das Löschen von
            // Rohdaten, und eine krumme Frist brächte keinen Vorteil, wohl aber die
            // Möglichkeit, sich zu vertippen. Leer heißt: Es gilt die Einstellung der
            // Anwendung.
            ->add('retention', ChoiceType::class, [
                'label' => 'property.retention',
                'help' => 'property.retention_help',
                'required' => false,
                'placeholder' => 'property.retention_choice.default',
                'choices' => [
                    'property.retention_choice.P1Y' => 'P1Y',
                    'property.retention_choice.P2Y' => 'P2Y',
                    'property.retention_choice.P5Y' => 'P5Y',
                    'property.retention_choice.P10Y' => 'P10Y',
                    'property.retention_choice.unlimited' => Property::RETENTION_UNLIMITED,
                ],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'structure.active',
                'required' => false,
                'help' => 'property.active_help',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Property::class]);
    }
}
