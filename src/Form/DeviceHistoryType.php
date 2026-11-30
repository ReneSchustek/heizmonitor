<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\Room;
use App\Entity\Unit;
use App\Repository\MeterDeviceRepository;
use App\Repository\RoomRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Ein Gerätewechsel als Tauschprotokoll.
 *
 * Die Zeiträume der Geräte werden hier nicht mitgesetzt. Wer den Wechsel einträgt, sagt
 * damit, dass das eine das andere ersetzt hat — nicht, dass Ausbau- und Einbaudatum stimmen.
 * Passen sie nicht zusammen, meldet die Anwendung den Widerspruch; ihn hier stillschweigend
 * zu glätten nähme genau den Hinweis weg, der auf einen falsch übertragenen Termin zeigt.
 *
 * @extends AbstractType<DeviceHistory>
 */
final class DeviceHistoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $unit = $options['unit'];
        \assert($unit instanceof Unit);

        $devices = static fn (MeterDeviceRepository $repository) => $repository->createQueryBuilder('d')
            ->andWhere('d.unit = :unit')
            ->setParameter('unit', $unit)
            ->addOrderBy('d.number', \SortDirection::Ascending);

        $builder
            ->add('removedDevice', EntityType::class, [
                'label' => 'meter.change.removed_device',
                'class' => MeterDevice::class,
                'choice_label' => 'number',
                'query_builder' => $devices,
                'constraints' => [new NotNull()],
            ])
            ->add('installedDevice', EntityType::class, [
                'label' => 'meter.change.installed_device',
                'class' => MeterDevice::class,
                'choice_label' => 'number',
                'query_builder' => $devices,
                'constraints' => [new NotNull()],
            ])
            ->add('changedOn', DateType::class, [
                'label' => 'meter.change.changed_on',
                'help' => 'meter.change.changed_on_help',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new NotNull()],
            ])
            ->add('room', EntityType::class, [
                'label' => 'meter.change.room',
                'class' => Room::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'meter.device.without_room',
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.unit = :unit')
                    ->setParameter('unit', $unit)
                    ->addOrderBy('r.position', \SortDirection::Ascending)
                    ->addOrderBy('r.name', \SortDirection::Ascending),
            ])
            ->add('removedEndValue', QuantityType::class, [
                'label' => 'meter.change.removed_end_value',
                'help' => 'meter.change.removed_end_value_help',
                'required' => false,
            ])
            ->add('installedStartValue', QuantityType::class, [
                'label' => 'meter.change.installed_start_value',
                'required' => false,
            ])
            ->add('note', TextareaType::class, [
                'label' => 'billing.note',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DeviceHistory::class,
            'empty_data' => static fn (FormInterface $form): ?DeviceHistory => self::changeFrom($form),
        ]);
        $resolver->setRequired('unit');
        $resolver->setAllowedTypes('unit', Unit::class);
    }

    /**
     * @param FormInterface<DeviceHistory> $form
     */
    private static function changeFrom(FormInterface $form): ?DeviceHistory
    {
        $removed = $form->get('removedDevice')->getData();
        $installed = $form->get('installedDevice')->getData();
        $changedOn = $form->get('changedOn')->getData();

        if (!$removed instanceof MeterDevice || !$installed instanceof MeterDevice || !$changedOn instanceof \DateTimeImmutable) {
            return null;
        }

        return new DeviceHistory($removed, $installed, $changedOn);
    }
}
