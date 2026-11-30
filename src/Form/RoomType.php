<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Room;
use App\Enum\RoomColor;
use App\Enum\RoomIcon;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

/**
 * Ein Raum.
 *
 * Farbe und Zeichen kommen aus festen Sätzen. Eine frei gewählte Farbe träfe die
 * Gestaltungslinie nicht und hielte im dunklen Erscheinungsbild den Kontrast nicht — und
 * eine Übersicht aus zwölf Räumen zerfiele in zwölf Einzelfälle.
 *
 * Die Einheit steht beim Anlegen fest und taucht deshalb nicht im Formular auf. Ein Raum
 * wandert nicht in eine andere Wohnung; er gehört zu der, in der er liegt.
 *
 * @extends AbstractType<Room>
 */
final class RoomType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'room.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('color', EnumType::class, [
                'label' => 'room.color',
                'class' => RoomColor::class,
                'choice_label' => static fn (RoomColor $color): string => 'room.colors.'.$color->value,
                'help' => 'room.color_help',
            ])
            ->add('icon', EnumType::class, [
                'label' => 'room.icon',
                'class' => RoomIcon::class,
                'choice_label' => static fn (RoomIcon $icon): string => 'room.icons.'.$icon->value,
            ])
            ->add('area', NumberType::class, [
                'label' => 'room.area',
                'required' => false,
                'scale' => 2,
                'constraints' => [new PositiveOrZero()],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'structure.active',
                'required' => false,
                'help' => 'room.active_help',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Room::class]);
    }
}
