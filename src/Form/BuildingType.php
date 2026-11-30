<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Building;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Ein Gebäude. Es hängt am Objekt, das beim Anlegen feststeht und deshalb nicht im
 * Formular auftaucht.
 *
 * @extends AbstractType<Building>
 */
final class BuildingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'building.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'structure.active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Building::class]);
    }
}
