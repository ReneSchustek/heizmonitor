<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\CostCategory;
use App\Enum\CostKind;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Eine Kostenart.
 *
 * Der Verteilerschlüssel ist ein Textfeld und keine Formel. Was auf der Rechnung steht,
 * wird abgeschrieben; daraus zu rechnen hieße, die Abrechnung nachzubauen — geprüft wird sie
 * später, nachgebaut nie.
 *
 * @extends AbstractType<CostCategory>
 */
final class CostCategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'billing.category.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('kind', EnumType::class, [
                'label' => 'billing.category.kind',
                'help' => 'billing.category.kind_help',
                'class' => CostKind::class,
                'choice_label' => static fn (CostKind $kind): string => $kind->label(),
            ])
            ->add('distributionKey', TextType::class, [
                'label' => 'billing.category.distribution_key',
                'help' => 'billing.category.distribution_key_help',
                'required' => false,
                'constraints' => [new Length(max: 200)],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'billing.category.active',
                'help' => 'billing.category.active_help',
                'required' => false,
            ])
            ->add('note', TextareaType::class, [
                'label' => 'billing.note',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CostCategory::class]);
    }
}
