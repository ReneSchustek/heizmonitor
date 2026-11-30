<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BillingPeriod;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Eine Abrechnungsperiode.
 *
 * Zwei Tage, kein Jahr. Beginn und Ende sind Datumsfelder; eine Abrechnung kann an jedem
 * Tag beginnen, etwa vom 1. Dezember bis zum 30. November, und passt in kein Kalenderjahr.
 *
 * Beide Randtage gehören dazu. Der letzte Tag ist der letzte Tag der Abrechnung, nicht
 * der erste danach.
 *
 * @extends AbstractType<BillingPeriod>
 */
final class BillingPeriodType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'billing.period.name',
                'help' => 'billing.period.name_help',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('startsOn', DateType::class, [
                'label' => 'billing.period.starts_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new NotNull()],
            ])
            ->add('endsOn', DateType::class, [
                'label' => 'billing.period.ends_on',
                'help' => 'billing.period.ends_on_help',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new NotNull()],
            ])
            ->add('note', TextareaType::class, [
                'label' => 'billing.note',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => BillingPeriod::class]);
    }
}
