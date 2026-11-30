<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\MeterDevice;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Enum\ValueOrigin;
use App\Repository\RoomRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;

/**
 * Ein Erfassungsgerät von Hand anlegen oder berichtigen.
 *
 * Der Raum ist ein Feld wie jedes andere — leer erlaubt. Ein Gerät ohne Raumzuordnung
 * bleibt gültig; es fehlt dann nur in der Gegenüberstellung. Vorgeschlagen wird der Raum
 * daneben, gesetzt wird er hier und nur durch einen Menschen.
 *
 * Ein- und Ausbaudatum dürfen leer bleiben. Offen heißt: seit jeher eingebaut
 * beziehungsweise weiterhin in Betrieb. Wer sie setzt, setzt damit zugleich fest, welche
 * Tage dieses Gerät zählt — der Ausbautag zählt nicht mehr mit.
 *
 * @extends AbstractType<MeterDevice>
 */
final class MeterDeviceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $unit = $options['unit'];
        \assert($unit instanceof Unit);

        $builder
            ->add('number', TextType::class, [
                'label' => 'meter.device.number',
                'help' => 'meter.device.number_help',
                'constraints' => [new NotBlank(), new Length(max: 60)],
            ])
            ->add('kind', EnumType::class, [
                'label' => 'meter.device.kind',
                'class' => MeterKind::class,
                'choice_label' => static fn (MeterKind $kind): string => $kind->label(),
                'constraints' => [new NotNull()],
            ])
            ->add('label', TextType::class, [
                'label' => 'meter.device.label',
                'help' => 'meter.device.label_help',
                'required' => false,
                'constraints' => [new Length(max: 160)],
            ])
            ->add('room', EntityType::class, [
                'label' => 'meter.device.room',
                'help' => 'meter.device.room_help',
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
            ->add('installedOn', DateType::class, [
                'label' => 'meter.device.installed_on',
                'help' => 'meter.device.installed_on_help',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('removedOn', DateType::class, [
                'label' => 'meter.device.removed_on',
                'help' => 'meter.device.removed_on_help',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('radiatorOutput', NumberType::class, [
                'label' => 'meter.device.radiator_output',
                'help' => 'meter.device.radiator_output_help',
                'required' => false,
                'input' => 'string',
                'scale' => 2,
                'constraints' => [new Positive()],
            ])
            ->add('ratingFactor', NumberType::class, [
                'label' => 'meter.device.rating_factor',
                'help' => 'meter.device.rating_factor_help',
                'required' => false,
                'input' => 'string',
                'scale' => 4,
                'constraints' => [new Positive()],
            ])
            ->add('origin', EnumType::class, [
                'label' => 'billing.origin',
                'class' => ValueOrigin::class,
                'choices' => [ValueOrigin::Manual, ValueOrigin::Imported],
                'choice_label' => static fn (ValueOrigin $origin): string => $origin->label(),
            ])
            ->add('note', TextareaType::class, [
                'label' => 'billing.note',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MeterDevice::class,
            'empty_data' => static fn (FormInterface $form): ?MeterDevice => self::deviceFrom($form),
        ]);
        $resolver->setRequired('unit');
        $resolver->setAllowedTypes('unit', Unit::class);
    }

    /**
     * Baut das Gerät aus dem, was jemand eingetragen hat — oder gar keines.
     *
     * Fehlt die Nummer oder die Art, entsteht hier nichts: Das Formular trägt den Fehler
     * bereits am Feld, und ein halbes Gerät anzulegen, um es gleich darauf wegzuwerfen,
     * verdeckte nur die eigentliche Meldung.
     *
     * @param FormInterface<MeterDevice> $form
     */
    private static function deviceFrom(FormInterface $form): ?MeterDevice
    {
        $unit = $form->getConfig()->getOption('unit');
        \assert($unit instanceof Unit);

        $number = $form->get('number')->getData();
        $kind = $form->get('kind')->getData();

        if (!\is_string($number) || '' === trim($number) || !$kind instanceof MeterKind) {
            return null;
        }

        return new MeterDevice($unit, trim($number), $kind);
    }
}
