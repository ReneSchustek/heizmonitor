<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\AutomationCondition;
use App\Entity\Property;
use App\Entity\Room;
use App\Enum\AutomationConditionKind;
use App\Enum\Weekday;
use App\Repository\RoomRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PostSetDataEvent;
use Symfony\Component\Form\Event\SubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Eine zusätzliche Einschränkung.
 *
 * Alle Felder sind freiwillig, weil jede Art andere braucht. Ein Uhrzeitfenster braucht
 * zwei Stunden, ein Raumzustand einen Raum und einen Wert; ein Formular je Art wären fünf
 * Formulare für fünf Zeilen.
 *
 * @extends AbstractType<AutomationCondition>
 */
final class AutomationConditionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        // Die Art trägt der Konstruktor. Sie steht deshalb unverbunden im Formular: Eine
        // geänderte Art wäre ein anderer Eintrag und kein geänderter.
        $data = $builder->getData();
        $existing = $data instanceof AutomationCondition ? $data : null;

        $builder
            ->add('kind', EnumType::class, [
                'label' => 'automation.condition_kind',
                'class' => AutomationConditionKind::class,
                'choice_label' => static fn (AutomationConditionKind $kind): string => $kind->label(),
                'choice_translation_domain' => 'messages',
                'mapped' => false,
                'data' => $existing?->getKind(),
                'constraints' => [new NotNull()],
            ])
            ->add('room', EntityType::class, [
                'label' => 'automation.field.room',
                'class' => Room::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'automation.field.no_room',
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
            ])
            ->add('value', NumberType::class, [
                'label' => 'automation.field.value',
                'required' => false,
                'scale' => 1,
                'html5' => true,
            ])
            ->add('fromHour', IntegerType::class, [
                'label' => 'automation.field.from_hour',
                'required' => false,
                'constraints' => [new Range(min: 0, max: 23)],
            ])
            ->add('untilHour', IntegerType::class, [
                'label' => 'automation.field.until_hour',
                'required' => false,
                'constraints' => [new Range(min: 0, max: 23)],
            ])
            ->add('weekdays', EnumType::class, [
                'label' => 'automation.field.weekdays',
                'class' => Weekday::class,
                'choice_label' => static fn (Weekday $day): string => $day->label(),
                'choice_translation_domain' => 'messages',
                'choice_value' => static fn (?Weekday $day): string => (string) $day?->value,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'mapped' => false,
            ]);

        // Die Wochentage stehen als Zahlen an der Bedingung; die Auswahl arbeitet mit der
        // Aufzählung. Übersetzt wird mit `Weekday::of()` und `Weekday::numbers()`.
        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (PostSetDataEvent $event): void {
            $condition = $event->getData();

            if ($condition instanceof AutomationCondition) {
                $event->getForm()->get('weekdays')->setData(Weekday::of($condition->getWeekdays()));
            }
        });

        $builder->addEventListener(FormEvents::SUBMIT, static function (SubmitEvent $event): void {
            $condition = $event->getData();

            if ($condition instanceof AutomationCondition) {
                $condition->setWeekdays(Weekday::numbers($event->getForm()->get('weekdays')->getData()));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AutomationCondition::class,
            'empty_data' => static fn (FormInterface $form): AutomationCondition => self::conditionFrom($form),
        ]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }

    /**
     * Baut die Bedingung aus der gewählten Art.
     *
     * Auch ohne Art entsteht eine. Sie wird nie gespeichert — das Feld ist Pflicht, und
     * das Formular trägt den Fehler daran. Ohne dieses Zugeständnis ergäbe eine verstellte
     * Anfrage einen Serverfehler statt einer Meldung am Feld.
     *
     * @param FormInterface<AutomationCondition> $form
     */
    private static function conditionFrom(FormInterface $form): AutomationCondition
    {
        $kind = $form->get('kind')->getData();

        return new AutomationCondition($kind instanceof AutomationConditionKind ? $kind : AutomationConditionKind::TimeWindow);
    }
}
