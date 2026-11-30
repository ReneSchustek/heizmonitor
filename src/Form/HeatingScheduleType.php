<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\DeviceGroup;
use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Repository\DeviceGroupRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Ein Zeitplan mit seinen Umschaltpunkten.
 *
 * Höchstens eine Zuordnung. Ein Plan gilt für ein Gerät, ein Zimmer, eine Gruppe — oder,
 * ohne jede Zuordnung, für das ganze Objekt. Zwei gesetzte Zuordnungen wären zwei
 * Geltungsbereiche in einem Plan, und die Regel „der speziellste gewinnt" hätte keinen
 * eindeutigen Rang mehr.
 *
 * @extends AbstractType<HeatingSchedule>
 */
final class HeatingScheduleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('name', TextType::class, [
                'label' => 'schedule.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'schedule.active',
                'help' => 'schedule.active_help',
                'required' => false,
            ])
            ->add('device', EntityType::class, [
                'label' => 'schedule.device',
                'class' => SmartHomeDevice::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'schedule.scope.none',
                'query_builder' => static fn (SmartHomeDeviceRepository $devices) => $devices->createQueryBuilder('d')
                    ->join('d.connection', 'c')
                    ->andWhere('c.property = :property')
                    ->andWhere('d.active = true')
                    ->setParameter('property', $property)
                    ->orderBy('d.name', \SortDirection::Ascending),
            ])
            ->add('room', EntityType::class, [
                'label' => 'schedule.room',
                'class' => Room::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'schedule.scope.none',
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->andWhere('r.active = true')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
            ])
            ->add('group', EntityType::class, [
                'label' => 'schedule.group',
                'class' => DeviceGroup::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'schedule.scope.none',
                'query_builder' => static fn (DeviceGroupRepository $groups) => $groups->createQueryBuilder('g')
                    ->andWhere('g.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('g.name', \SortDirection::Ascending),
            ])
            ->add('entries', CollectionType::class, [
                'label' => 'schedule.entries',
                'entry_type' => ScheduleEntryType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'required' => false,
                'prototype_name' => '__punkt__',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => HeatingSchedule::class,
            'constraints' => [new Callback($this->onlyOneScope(...))],
        ]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }

    /**
     * Der Fehler steht am ersten der drei Felder, nicht über dem Formular: Dort sucht ihn,
     * wer gerade zwei Auswahlen getroffen hat.
     */
    private function onlyOneScope(?HeatingSchedule $schedule, ExecutionContextInterface $context): void
    {
        if (null === $schedule) {
            return;
        }

        $set = \count(array_filter([$schedule->getDevice(), $schedule->getRoom(), $schedule->getGroup()]));

        if ($set > 1) {
            $context->buildViolation('schedule.one_scope_only')->atPath('device')->addViolation();
        }
    }
}
