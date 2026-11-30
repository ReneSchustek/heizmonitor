<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\HeatingProfile;
use App\Entity\HeatingSchedule;
use App\Entity\Property;
use App\Enum\AbsenceBehaviour;
use App\Enum\WindowBehaviour;
use App\Repository\HeatingScheduleRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Ein Heizprofil: Sollwert, wahlweise ein Zeitplan, Verhalten bei Fenster und Abwesenheit.
 *
 * Das Verhalten bei offenem Fenster ist hier wählbar, greift aber nur an Geräten, die ein
 * offenes Fenster melden. Welche das sind, zeigt die Vorschau des Profils. Die Einstellung
 * zu verstecken hieße zu verschweigen, dass es sie gibt; sie ohne Hinweis anzubieten hieße
 * zu versprechen, dass sie überall wirkt.
 *
 * @extends AbstractType<HeatingProfile>
 */
final class HeatingProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('name', TextType::class, [
                'label' => 'profile.heating.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('celsius', NumberType::class, [
                'label' => 'profile.heating.celsius',
                'scale' => 1,
                'html5' => true,
                'attr' => ['step' => '0.5'],
                'constraints' => [new Range(min: 4.0, max: 30.0)],
            ])
            ->add('schedule', EntityType::class, [
                'label' => 'profile.heating.schedule',
                'help' => 'profile.heating.schedule_help',
                'class' => HeatingSchedule::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'profile.heating.no_schedule',
                'query_builder' => static fn (HeatingScheduleRepository $schedules) => $schedules->createQueryBuilder('s')
                    ->andWhere('s.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('s.name', \SortDirection::Ascending),
            ])
            ->add('window', EnumType::class, [
                'label' => 'profile.heating.window',
                'help' => 'profile.heating.window_help',
                'class' => WindowBehaviour::class,
                'choice_label' => static fn (WindowBehaviour $behaviour): string => $behaviour->label(),
            ])
            ->add('absence', EnumType::class, [
                'label' => 'profile.heating.absence',
                'help' => 'profile.heating.absence_help',
                'class' => AbsenceBehaviour::class,
                'choice_label' => static fn (AbsenceBehaviour $behaviour): string => $behaviour->label(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => HeatingProfile::class]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }
}
