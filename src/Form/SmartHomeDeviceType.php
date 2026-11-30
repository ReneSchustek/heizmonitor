<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\TemperatureSource;
use App\Repository\RoomRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Ein übernommenes Gerät: wie es heißt, wo es hängt, ob es abgefragt wird.
 *
 * Weder Name noch Raum sind abgebildet. Der Name wird über `rename()` gesetzt, weil
 * damit zugleich festgehalten wird, dass er hier vergeben wurde — ein hier vergebener Name
 * überlebt jeden Abgleich mit der Anlage. Der Raum läuft über `DeviceRooms`, weil ein
 * Umzug einen Zeitraum abschließt und einen neuen öffnet; ein einfaches Setzen verschöbe
 * rückwirkend jede Auswertung.
 *
 * @extends AbstractType<SmartHomeDevice>
 */
final class SmartHomeDeviceType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $device = $builder->getData();
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('name', TextType::class, [
                'label' => 'device.name',
                'help' => 'device.name_help',
                'mapped' => false,
                'data' => $device instanceof SmartHomeDevice ? $device->getName() : '',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('room', EntityType::class, [
                'label' => 'device.room',
                'class' => Room::class,
                'choice_label' => 'name',
                'placeholder' => 'device.without_room',
                'required' => false,
                'mapped' => false,
                'data' => $device instanceof SmartHomeDevice ? $device->getRoom() : null,
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'device.active',
                'required' => false,
            ])
            ->add('chosenTemperatureSource', EnumType::class, [
                'label' => 'device.temperature_source',
                'class' => TemperatureSource::class,
                'choice_label' => static fn (TemperatureSource $source): string => $source->label(),
                'placeholder' => 'device.temperature_source_default',
                'required' => false,
                'help' => 'device.temperature_source_help',
                'help_translation_parameters' => [
                    // Parameter übersetzt das Formular nicht; ohne das stünde der Schlüssel im Satz.
                    '%default%' => $device instanceof SmartHomeDevice ? $this->translator->trans(TemperatureSource::defaultFor($device->getType())->label()) : '',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SmartHomeDevice::class]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }
}
