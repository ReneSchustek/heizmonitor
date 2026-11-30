<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Property;
use App\Entity\TemporaryOverride;
use App\Enum\OverrideEnding;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Der Handgriff zwischendurch: ein abweichender Wert mit Ablaufdatum.
 *
 * Das Ende lässt sich auf drei Wegen angeben — als Dauer, als Zeitpunkt oder als
 * „morgen früh". Eine einzige Eingabeart zwänge in den anderen Fällen zum Rechnen.
 *
 * Der Wert kann fest oder relativ sein. „Alle Zimmer für zwei Stunden ein Grad wärmer"
 * bezieht sich auf den jeweiligen Wert; ein gemeinsamer fester Wert wäre etwas anderes und
 * in einer Wohnung mit verschieden temperierten Zimmern selten das Gemeinte.
 *
 * Die drei Angaben zum Ende und der Bezug stehen unverknüpft im Formular: Sie ergeben
 * zusammen erst Beginn und Ende, und die rechnet der Controller aus, sobald er die Zeitzone
 * des Objekts kennt.
 *
 * @extends AbstractType<TemporaryOverride>
 */
final class TemporaryChangeType extends AbstractType
{
    use AddsDeviceSelection;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('name', TextType::class, [
                'label' => 'override.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('bezug', ChoiceType::class, [
                'label' => 'override.reference',
                'mapped' => false,
                'expanded' => true,
                'data' => 'absolute',
                'choices' => [
                    'override.reference_absolute' => 'absolute',
                    'override.reference_relative' => 'relative',
                ],
            ])
            // Eine Zahl mit zwei Bedeutungen: bei festem Bezug der Sollwert, bei relativem die
            // Verschiebung in Grad. Der Bereich muss beides zulassen.
            ->add('betrag', NumberType::class, [
                'label' => 'override.amount',
                'help' => 'override.amount_help',
                'mapped' => false,
                'scale' => 1,
                'html5' => true,
                'data' => 20.0,
                'attr' => ['step' => '0.5'],
                // Der Bereich beider Bedeutungen. Gewählter Richtwert, nicht gemessen.
                'constraints' => [new Range(min: -10.0, max: 30.0)],
            ])
            ->add('ende', EnumType::class, [
                'label' => 'override.ending_label',
                'mapped' => false,
                'class' => OverrideEnding::class,
                'data' => OverrideEnding::Duration,
                'choice_label' => static fn (OverrideEnding $ending): string => $ending->label(),
            ])
            // In Minuten; die Obergrenze sind dreißig Tage.
            ->add('dauer', IntegerType::class, [
                'label' => 'override.minutes',
                'help' => 'override.minutes_help',
                'mapped' => false,
                'required' => false,
                // Vorgabe, einstellbar.
                'data' => 120,
                'constraints' => [new Range(min: 1, max: 60 * 24 * 30)],
            ])
            ->add('zeitpunkt', DateTimeType::class, [
                'label' => 'override.moment',
                'mapped' => false,
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'view_timezone' => $property->getTimezone(),
                'model_timezone' => 'UTC',
            ]);

        $this->addDeviceSelection($builder, $property);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TemporaryOverride::class]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }
}
