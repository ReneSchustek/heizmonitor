<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\AutomationAction;
use App\Entity\DeviceGroup;
use App\Entity\HeatingProfile;
use App\Entity\NotificationChannel;
use App\Entity\Property;
use App\Entity\Room;
use App\Enum\AutomationActionKind;
use App\Repository\DeviceGroupRepository;
use App\Repository\HeatingProfileRepository;
use App\Repository\NotificationChannelRepository;
use App\Repository\RoomRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Eine Aktion einer Automation.
 *
 * Die Reihenfolge ergibt sich aus der Reihenfolge im Formular. „Erst das Profil, dann
 * das Bad zwei Grad wärmer" ergibt etwas anderes als umgekehrt, und das soll so sein.
 *
 * @extends AbstractType<AutomationAction>
 */
final class AutomationActionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        // Die Art trägt der Konstruktor. Sie steht deshalb unverbunden im Formular: Eine
        // geänderte Art wäre ein anderer Eintrag und kein geänderter.
        $data = $builder->getData();
        $existing = $data instanceof AutomationAction ? $data : null;

        $builder
            ->add('kind', EnumType::class, [
                'label' => 'automation.action_kind',
                'class' => AutomationActionKind::class,
                'choice_label' => static fn (AutomationActionKind $kind): string => $kind->label(),
                'choice_translation_domain' => 'messages',
                'mapped' => false,
                'data' => $existing?->getKind(),
                'constraints' => [new NotNull()],
            ])
            ->add('room', EntityType::class, [
                'label' => 'automation.field.room',
                'help' => 'automation.field.room_help',
                'class' => Room::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'automation.field.whole_property',
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
            ])
            ->add('group', EntityType::class, [
                'label' => 'automation.field.group',
                'class' => DeviceGroup::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'automation.field.no_group',
                'query_builder' => static fn (DeviceGroupRepository $groups) => $groups->createQueryBuilder('g')
                    ->andWhere('g.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('g.name', \SortDirection::Ascending),
            ])
            ->add('profile', EntityType::class, [
                'label' => 'automation.field.profile',
                'class' => HeatingProfile::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'automation.field.no_profile',
                'query_builder' => static fn (HeatingProfileRepository $profiles) => $profiles->createQueryBuilder('p')
                    ->andWhere('p.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('p.name', \SortDirection::Ascending),
            ])
            ->add('channel', EntityType::class, [
                'label' => 'automation.field.channel',
                'class' => NotificationChannel::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'automation.field.no_channel',
                'query_builder' => static fn (NotificationChannelRepository $channels) => $channels
                    ->createQueryBuilder('c')
                    ->andWhere('c.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('c.name', \SortDirection::Ascending),
            ])
            ->add('value', NumberType::class, [
                'label' => 'automation.field.value',
                'help' => 'automation.field.value_help',
                'required' => false,
                'scale' => 1,
                'html5' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AutomationAction::class,
            'empty_data' => static fn (FormInterface $form): AutomationAction => self::actionFrom($form),
        ]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }

    /**
     * Baut die Aktion aus der gewählten Art.
     *
     * Auch ohne Art entsteht eine. Sie wird nie gespeichert — das Feld ist Pflicht, und
     * das Formular trägt den Fehler daran. Ohne dieses Zugeständnis ergäbe eine verstellte
     * Anfrage einen Serverfehler statt einer Meldung am Feld.
     *
     * @param FormInterface<AutomationAction> $form
     */
    private static function actionFrom(FormInterface $form): AutomationAction
    {
        $kind = $form->get('kind')->getData();

        return new AutomationAction($kind instanceof AutomationActionKind ? $kind : AutomationActionKind::SetTarget);
    }
}
