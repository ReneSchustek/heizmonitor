<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\DeviceGroup;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Eine eigene Gerätegruppe.
 *
 * Räume und einzelne Geräte sind zwei verschiedene Arten von Mitgliedschaft. Ein Raum
 * in der Gruppe folgt dem Raum; ein einzeln aufgezähltes Gerät bleibt, was es ist. Das
 * steht als Hinweis an beiden Feldern, sonst wählt jemand das eine und meint das andere.
 *
 * @extends AbstractType<DeviceGroup>
 */
final class DeviceGroupType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('name', TextType::class, [
                'label' => 'device_group.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'device_group.description',
                'required' => false,
            ])
            ->add('rooms', EntityType::class, [
                'label' => 'device_group.rooms',
                'help' => 'device_group.rooms_help',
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
                'label' => 'device_group.devices',
                'help' => 'device_group.devices_help',
                'class' => SmartHomeDevice::class,
                'choice_label' => 'name',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'query_builder' => static fn (SmartHomeDeviceRepository $devices) => $devices->createQueryBuilder('d')
                    ->join('d.connection', 'c')
                    ->andWhere('c.property = :property')
                    ->andWhere('d.active = true')
                    ->setParameter('property', $property)
                    ->orderBy('d.name', \SortDirection::Ascending),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DeviceGroup::class]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }
}
