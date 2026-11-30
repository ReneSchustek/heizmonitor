<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Property;
use App\Entity\Room;
use App\Enum\SimulationHorizon;
use App\Repository\RoomRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Die Frage an die Simulation: welche Räume, welcher Sollwert, über welchen Zeitraum.
 *
 * Der Ausgangswert steht nicht im Formular. Er ist der gemessene Sollwert des Raums; wer
 * ihn frei wählen dürfte, verglicht zwei erfundene Zustände miteinander.
 *
 * Die angenommene Außentemperatur darf leer bleiben. Dann gilt das Mittel desselben
 * Zeitraums im Vorjahr — die einzige Annahme, die auf eigenen Daten beruht.
 *
 * Nichts hier ist einer Entität zugeordnet: Eine Simulation wird nicht abgelegt.
 *
 * @extends AbstractType<null>
 */
final class SimulationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);
        $horizons = SimulationHorizon::selectable((bool) $options['hasBillingPeriod']);

        $builder
            ->add('zimmer', EntityType::class, [
                'label' => 'simulation.field.rooms',
                'help' => 'simulation.field.rooms_help',
                'class' => Room::class,
                'multiple' => true,
                'expanded' => true,
                'choice_label' => static fn (Room $room): string => $room->getName(),
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->andWhere('r.active = true')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
                'constraints' => [new Count(min: 1)],
            ])
            ->add('sollwert', NumberType::class, [
                'label' => 'simulation.field.target',
                'help' => 'simulation.field.target_help',
                'scale' => 1,
                'html5' => true,
                'attr' => ['step' => '0.5'],
                // Der Bereich des Sollwerts. Gewählter Richtwert, nicht gemessen.
                'constraints' => [new Range(min: 5.0, max: 30.0)],
            ])
            ->add('zeitraum', EnumType::class, [
                'label' => 'simulation.field.horizon',
                'class' => SimulationHorizon::class,
                'choices' => $horizons,
                'data' => $horizons[0],
                'choice_label' => static fn (SimulationHorizon $horizon): string => $horizon->label(),
            ])
            ->add('von', DateType::class, [
                'label' => 'simulation.field.from',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('bis', DateType::class, [
                'label' => 'simulation.field.until',
                'help' => 'simulation.field.until_help',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('temperatur', NumberType::class, [
                'label' => 'simulation.field.outside',
                'help' => 'simulation.field.outside_help',
                'required' => false,
                'scale' => 1,
                'html5' => true,
                'attr' => ['step' => '0.1'],
                // Der Bereich der Außentemperatur. Gewählter Richtwert, nicht gemessen.
                'constraints' => [new Range(min: -30.0, max: 30.0)],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null]);
        $resolver->setRequired(['property', 'hasBillingPeriod']);
        $resolver->setAllowedTypes('property', Property::class);
        $resolver->setAllowedTypes('hasBillingPeriod', 'bool');
    }
}
