<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Building;
use App\Entity\Unit;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

/**
 * Eine Einheit — die Wohnung, auf die sich eine Abrechnung bezieht.
 *
 * Das Gebäude ist wählbar und nicht Pflicht: Eine einzelne Wohnung erzwingt kein Gebäude.
 * Zur Auswahl stehen ausschließlich Gebäude des eigenen Objekts; die Liste kommt deshalb
 * von außen und nicht aus einer freien Abfrage.
 *
 * @extends AbstractType<Unit>
 */
final class UnitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $buildings = $options['buildings'];
        \assert(\is_array($buildings));

        $builder
            ->add('name', TextType::class, [
                'label' => 'unit.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('location', TextType::class, [
                'label' => 'unit.location',
                'required' => false,
                'help' => 'unit.location_help',
                'constraints' => [new Length(max: 120)],
            ])
            ->add('area', NumberType::class, [
                'label' => 'unit.area',
                'required' => false,
                'scale' => 2,
                'help' => 'unit.area_help',
                'constraints' => [new PositiveOrZero()],
            ])
            ->add('building', EntityType::class, [
                'label' => 'unit.building',
                'class' => Building::class,
                'choices' => $buildings,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'unit.no_building',
                'help' => 'unit.building_help',
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'structure.active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Unit::class, 'buildings' => []]);
        $resolver->setAllowedTypes('buildings', 'array');
    }
}
