<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\ExportFormat;
use App\Enum\ExportSubject;
use App\Repository\BillingPeriodRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Was ausgegeben werden soll.
 *
 * Der Umfang steht neben dem Gegenstand und nicht dahinter. Wer Messwerte ausgibt, muss
 * einschränken können; ohne Zeitraum entstünde eine Datei über Jahre, die niemand öffnet.
 *
 * Raum, Gerät und Periode bleiben freiwillig: Nicht jeder Gegenstand kennt alle drei, und
 * eine Pflichtangabe, die für die Hälfte der Fälle sinnlos ist, wird umgangen statt befolgt.
 *
 * @extends AbstractType<null>
 */
final class ExportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('subject', EnumType::class, [
                'label' => 'export.field.subject',
                'class' => ExportSubject::class,
                'data' => ExportSubject::Measurements,
                'choice_label' => static fn (ExportSubject $subject): string => $subject->label(),
            ])
            ->add('format', EnumType::class, [
                'label' => 'export.field.format',
                'help' => 'export.field.format_help',
                'class' => ExportFormat::class,
                'data' => ExportFormat::Csv,
                'choice_label' => static fn (ExportFormat $format): string => $format->label(),
            ])
            ->add('from', DateType::class, [
                'label' => 'export.field.from',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('until', DateType::class, [
                'label' => 'export.field.until',
                'help' => 'export.field.until_help',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('room', EntityType::class, [
                'label' => 'export.field.room',
                'class' => Room::class,
                'required' => false,
                'placeholder' => 'export.field.all',
                'choice_label' => static fn (Room $room): string => $room->getName(),
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
            ])
            ->add('device', EntityType::class, [
                'label' => 'export.field.device',
                'class' => SmartHomeDevice::class,
                'required' => false,
                'placeholder' => 'export.field.all',
                'choice_label' => static fn (SmartHomeDevice $device): string => $device->getName(),
                'query_builder' => static fn (SmartHomeDeviceRepository $devices) => $devices->createQueryBuilder('d')
                    ->join('d.connection', 'c')
                    ->andWhere('c.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('d.name', \SortDirection::Ascending),
            ])
            ->add('period', EntityType::class, [
                'label' => 'export.field.period',
                'class' => BillingPeriod::class,
                'required' => false,
                'placeholder' => 'export.field.all',
                'choice_label' => static fn (BillingPeriod $period): string => $period->getName(),
                'query_builder' => static fn (BillingPeriodRepository $periods) => $periods->createQueryBuilder('b')
                    ->join('b.unit', 'u')
                    ->andWhere('u.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('b.startsOn', \SortDirection::Descending),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }
}
