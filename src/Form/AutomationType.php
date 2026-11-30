<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Automation;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\AutomationTriggerKind;
use App\Enum\Weekday;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PostSetDataEvent;
use Symfony\Component\Form\Event\SubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Eine Automation mit Auslöser, Bedingungen und Aktionen.
 *
 * Ein Fensterauslöser braucht ein Gerät, das eine Fensterstellung melden kann; die
 * Auswahl hier zeigt alle Geräte, ein ungeeignetes weist `AutomationCheck` ab. Eine
 * Automation, die auf ein Fenster hört, das niemand meldet, löste nie aus, und der
 * Betreiber suchte den Fehler an der falschen Stelle.
 *
 * Die Höchstzahl je Tag ist Pflicht und nicht null. Ohne sie könnte eine schwingende
 * Bedingung stundenlang hin- und herschalten.
 *
 * @extends AbstractType<Automation>
 */
final class AutomationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('name', TextType::class, [
                'label' => 'automation.field.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('trigger', EnumType::class, [
                'label' => 'automation.field.trigger',
                'class' => AutomationTriggerKind::class,
                'choice_label' => static fn (AutomationTriggerKind $kind): string => $kind->label(),
                'choice_translation_domain' => 'messages',
                'constraints' => [new NotNull()],
            ])
            ->add('triggerRoom', EntityType::class, [
                'label' => 'automation.field.trigger_room',
                'class' => Room::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'automation.field.no_room',
                'query_builder' => static fn (RoomRepository $rooms) => $rooms->createQueryBuilder('r')
                    ->andWhere('r.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('r.position', \SortDirection::Ascending),
            ])
            ->add('triggerDevice', EntityType::class, [
                'label' => 'automation.field.trigger_device',
                'help' => 'automation.field.trigger_device_help',
                'class' => SmartHomeDevice::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'automation.field.no_device',
                'query_builder' => static fn (SmartHomeDeviceRepository $devices) => $devices
                    ->createQueryBuilder('d')
                    ->join('d.connection', 'c')
                    ->andWhere('c.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('d.name', \SortDirection::Ascending),
            ])
            ->add('triggerValue', NumberType::class, [
                'label' => 'automation.field.trigger_value',
                'help' => 'automation.field.trigger_value_help',
                'required' => false,
                'scale' => 1,
                'html5' => true,
            ])
            ->add('triggerHour', IntegerType::class, [
                'label' => 'automation.field.trigger_hour',
                'required' => false,
                'constraints' => [new Range(min: 0, max: 23)],
            ])
            ->add('triggerMinute', IntegerType::class, [
                'label' => 'automation.field.trigger_minute',
                'required' => false,
                'constraints' => [new Range(min: 0, max: 59)],
            ])
            ->add('weekdays', EnumType::class, [
                'label' => 'automation.field.weekdays',
                'help' => 'automation.field.weekdays_help',
                'class' => Weekday::class,
                'choice_label' => static fn (Weekday $day): string => $day->label(),
                'choice_translation_domain' => 'messages',
                'choice_value' => static fn (?Weekday $day): string => (string) $day?->value,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'mapped' => false,
            ])
            ->add('conditions', CollectionType::class, [
                'label' => 'automation.field.conditions',
                'entry_type' => AutomationConditionType::class,
                'entry_options' => ['property' => $property, 'label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'required' => false,
            ])
            ->add('actions', CollectionType::class, [
                'label' => 'automation.field.actions',
                'entry_type' => AutomationActionType::class,
                'entry_options' => ['property' => $property, 'label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'required' => false,
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'automation.field.active',
                'required' => false,
            ])
            ->add('dailyLimit', IntegerType::class, [
                'label' => 'automation.field.daily_limit',
                'help' => 'automation.field.daily_limit_help',
                'empty_data' => '6',
                'constraints' => [new Positive()],
            ])
            ->add('overridesAbsence', CheckboxType::class, [
                'label' => 'automation.field.overrides_absence',
                'help' => 'automation.field.overrides_absence_help',
                'required' => false,
            ])
            ->add('note', TextareaType::class, [
                'label' => 'automation.field.note',
                'required' => false,
                'attr' => ['rows' => 3],
            ]);

        // Die Wochentage stehen als Zahlen an der Automation; die Auswahl arbeitet mit der
        // Aufzählung.
        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (PostSetDataEvent $event): void {
            $automation = $event->getData();

            if ($automation instanceof Automation) {
                $event->getForm()->get('weekdays')->setData(Weekday::of($automation->getWeekdays()));
            }
        });

        $builder->addEventListener(FormEvents::SUBMIT, static function (SubmitEvent $event): void {
            $automation = $event->getData();

            if ($automation instanceof Automation) {
                $automation->setWeekdays(Weekday::numbers($event->getForm()->get('weekdays')->getData()));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Automation::class,
            'empty_data' => static fn (FormInterface $form): ?Automation => self::automationFrom($form),
        ]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }

    /**
     * @param FormInterface<Automation> $form
     */
    private static function automationFrom(FormInterface $form): ?Automation
    {
        $property = $form->getConfig()->getOption('property');
        \assert($property instanceof Property);

        $name = $form->get('name')->getData();
        $trigger = $form->get('trigger')->getData();

        if (!\is_string($name) || '' === trim($name) || !$trigger instanceof AutomationTriggerKind) {
            return null;
        }

        return new Automation($property, $name, $trigger);
    }
}
