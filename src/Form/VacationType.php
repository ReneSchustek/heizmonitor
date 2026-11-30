<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Property;
use App\Entity\TemporaryOverride;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Ein Urlaubszeitraum.
 *
 * Beginn und Ende werden in der Zeitzone des Objekts eingegeben und in UTC gespeichert.
 * In der Zeitzone des Betrachters eingegeben verschöbe sich ein Urlaub für ein Konto in
 * einer anderen Zone um Stunden.
 *
 * @extends AbstractType<TemporaryOverride>
 */
final class VacationType extends AbstractType
{
    use AddsDeviceSelection;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('name', TextType::class, [
                'label' => 'override.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('startsAt', DateTimeType::class, [
                'label' => 'override.starts_at',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'view_timezone' => $property->getTimezone(),
                'model_timezone' => 'UTC',
                'constraints' => [new NotNull()],
            ])
            ->add('endsAt', DateTimeType::class, [
                'label' => 'override.ends_at',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'view_timezone' => $property->getTimezone(),
                'model_timezone' => 'UTC',
                'constraints' => [new NotNull()],
            ])
            ->add('celsius', NumberType::class, [
                'label' => 'override.celsius',
                'help' => 'override.celsius_help',
                'scale' => 1,
                'html5' => true,
                'attr' => ['step' => '0.5'],
                'constraints' => [new NotNull(), new Range(min: 4.0, max: 30.0)],
            ]);

        $this->addDeviceSelection($builder, $property);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TemporaryOverride::class]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }
}
