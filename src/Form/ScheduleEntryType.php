<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ScheduleEntry;
use App\Enum\DayPattern;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Ein Umschaltpunkt: an diesen Tagen, zu dieser Uhrzeit, auf diesen Sollwert.
 *
 * Die Uhrzeit wird als reine Uhrzeit geführt, ohne Zeitzone. Sie meint jeden Tag
 * dieselbe Uhrzeit dort, wo das Objekt steht; Modell und Anzeige stehen deshalb beide auf
 * UTC, damit das Formular keine Verschiebung hineinrechnet, die es nicht geben soll.
 *
 * Der Wertebereich hier ist der eines Wohnraums, nicht der eines Geräts. Ob ein
 * bestimmtes Thermostat 4,5 Grad annimmt, entscheidet das Gerät bei der Ausführung — hier
 * steht nur, was als Wohnraumtemperatur überhaupt sinnvoll ist.
 *
 * @extends AbstractType<ScheduleEntry>
 */
final class ScheduleEntryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('days', EnumType::class, [
                'label' => 'schedule.entry.days',
                'class' => DayPattern::class,
                'choice_label' => static fn (DayPattern $pattern): string => $pattern->label(),
                'constraints' => [new NotNull()],
            ])
            ->add('time', TimeType::class, [
                'label' => 'schedule.entry.time',
                'widget' => 'single_text',
                'with_seconds' => false,
                'input' => 'string',
                'input_format' => 'H:i',
                'model_timezone' => 'UTC',
                'view_timezone' => 'UTC',
            ])
            ->add('celsius', NumberType::class, [
                'label' => 'schedule.entry.celsius',
                'scale' => 1,
                'html5' => true,
                'attr' => ['step' => '0.5'],
                'constraints' => [new Range(min: 4.0, max: 30.0)],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ScheduleEntry::class]);
    }
}
