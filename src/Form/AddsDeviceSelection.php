<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\DeviceGroup;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Enum\Capability;
use App\Repository\DeviceGroupRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Die Auswahl aus Zimmern, einzelnen Geräten und Gruppen — für jedes Formular, das in die
 * Wohnung greift.
 *
 * Drei Felder, immer dieselben drei. Urlaub und vorübergehende Änderung brauchen sie
 * wortgleich; eine zweite Kopie wäre irgendwann die, die abgeschaltete Zimmer noch anbietet.
 *
 * Angeboten wird nur, was in Betrieb ist: Ein abgeschaltetes Zimmer und ein abgeschaltetes
 * Gerät gehören in die Auswertung der Vergangenheit, nicht in eine Auswahl für morgen.
 *
 * Einzelne Geräte nur, wenn sie eine Temperatur annehmen. Eine Steckdose in der Auswahl
 * einer Absenkung verspricht etwas, das sie nicht kann. Die Liste ist lang und selten
 * gebraucht; sie steht deshalb zugeklappt unter den Zimmern.
 */
trait AddsDeviceSelection
{
    /**
     * @param FormBuilderInterface<?TemporaryOverride> $builder
     */
    private function addDeviceSelection(FormBuilderInterface $builder, Property $property): void
    {
        $builder
            ->add('rooms', EntityType::class, [
                'label' => 'control.rooms',
                'class' => Room::class,
                'choice_label' => 'name',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->andWhere('r.active = true')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
            ])
            ->add('devices', EntityType::class, [
                'label' => 'override.devices',
                'class' => SmartHomeDevice::class,
                'choice_label' => 'name',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'block_prefix' => 'collapsible_choice',
                'query_builder' => static fn (SmartHomeDeviceRepository $devices) => $devices->capableQuery($property, Capability::TemperatureWrite),
            ])
            ->add('groups', EntityType::class, [
                'label' => 'control.groups',
                'class' => DeviceGroup::class,
                'choice_label' => 'name',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'query_builder' => static fn (DeviceGroupRepository $groups) => $groups->createQueryBuilder('g')
                    ->andWhere('g.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('g.name', \SortDirection::Ascending),
            ]);
    }
}
