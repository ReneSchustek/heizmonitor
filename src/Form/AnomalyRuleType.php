<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\AnomalyRule;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

/**
 * Eine Ausnahme vom Regelwerk der Auffälligkeiten.
 *
 * Leere Felder sind die Vorgabe, nicht die Null. Eine leere Schwelle heißt „die
 * Einstellung gilt"; eine Null hieße „ab dem ersten Messwert" und meldete täglich.
 *
 * Raum und Gerät grenzen ein, sie sind nicht Pflicht. Ohne beides gilt die Regel für das
 * ganze Objekt — der häufigste Fall, und deshalb der ohne Auswahl.
 *
 * @extends AbstractType<AnomalyRule>
 */
final class AnomalyRuleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        // Die Art trägt der Konstruktor. Sie steht deshalb unverbunden im Formular und ist,
        // sobald die Regel existiert, nicht mehr wählbar: Eine geänderte Art wäre eine
        // andere Regel und keine geänderte.
        $data = $builder->getData();
        $existing = $data instanceof AnomalyRule ? $data : null;

        $builder
            ->add('kind', EnumType::class, [
                'label' => 'anomaly.rule.kind',
                'class' => AnomalyKind::class,
                'choice_label' => static fn (AnomalyKind $kind): string => $kind->label(),
                'choice_translation_domain' => 'messages',
                'disabled' => null !== $existing?->getId(),
                'mapped' => false,
                'data' => $existing?->getKind(),
            ])
            ->add('room', EntityType::class, [
                'label' => 'anomaly.rule.room',
                'help' => 'anomaly.rule.room_help',
                'class' => Room::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'anomaly.rule.whole_property',
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
            ])
            ->add('device', EntityType::class, [
                'label' => 'anomaly.rule.device',
                'help' => 'anomaly.rule.device_help',
                'class' => SmartHomeDevice::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'anomaly.rule.any_device',
                'query_builder' => static fn (SmartHomeDeviceRepository $devices) => $devices->createQueryBuilder('d')
                    ->join('d.connection', 'c')
                    ->andWhere('c.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('d.name', \SortDirection::Ascending),
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'anomaly.rule.active',
                'help' => 'anomaly.rule.active_help',
                'required' => false,
            ])
            ->add('threshold', NumberType::class, [
                'label' => 'anomaly.rule.threshold',
                'help' => 'anomaly.rule.threshold_help',
                'required' => false,
                'scale' => 2,
                'html5' => true,
                'constraints' => [new PositiveOrZero()],
            ])
            ->add('severity', EnumType::class, [
                'label' => 'anomaly.rule.severity',
                'help' => 'anomaly.rule.severity_help',
                'class' => FindingSeverity::class,
                'choice_label' => static fn (FindingSeverity $severity): string => $severity->anomalyLabel(),
                'choice_translation_domain' => 'messages',
                'required' => false,
                'placeholder' => 'anomaly.rule.default_severity',
            ])
            ->add('note', TextareaType::class, [
                'label' => 'anomaly.rule.note',
                'help' => 'anomaly.rule.note_help',
                'required' => false,
                'attr' => ['rows' => 3],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AnomalyRule::class,
            'empty_data' => static fn (FormInterface $form): ?AnomalyRule => self::ruleFrom($form),
        ]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }

    /**
     * Baut die Regel aus der gewählten Art — die Art trägt der Konstruktor, nicht ein Setter.
     *
     * Eine Regel ohne Art gibt es nicht: Sie wäre eine Ausnahme von nichts.
     *
     * @param FormInterface<AnomalyRule> $form
     */
    private static function ruleFrom(FormInterface $form): ?AnomalyRule
    {
        $property = $form->getConfig()->getOption('property');
        \assert($property instanceof Property);

        $kind = $form->get('kind')->getData();

        return $kind instanceof AnomalyKind ? new AnomalyRule($property, $kind) : null;
    }
}
