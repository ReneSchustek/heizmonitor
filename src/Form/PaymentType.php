<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Payment;
use App\Entity\Unit;
use App\Enum\ValueOrigin;
use App\ValueObject\Money;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Ein Abschlagssatz.
 *
 * „Gültig ab" und kein Ende. Das Ende setzt die Anwendung, wenn der nächste Satz
 * beginnt; von Hand eingetragen entstünden Lücken und Überschneidungen, die niemand wollte.
 *
 * Die Anteile sind freiwillig. Steht auf dem Kontoauszug keine Aufteilung, bleibt sie
 * leer — eine geschätzte Aufteilung wäre eine erfundene Zahl.
 *
 * @extends AbstractType<Payment>
 */
final class PaymentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $unit = $options['unit'];
        \assert($unit instanceof Unit);
        $currency = $unit->getProperty()->getCurrency();

        $builder
            ->add('amount', AmountType::class, [
                'label' => 'billing.payment.amount',
                'help' => 'billing.payment.amount_help',
                'currency' => $currency,
                'constraints' => [new NotNull()],
            ])
            ->add('waterAmount', AmountType::class, [
                'label' => 'billing.payment.water',
                'currency' => $currency,
                'required' => false,
            ])
            ->add('heatingAmount', AmountType::class, [
                'label' => 'billing.payment.heating',
                'currency' => $currency,
                'required' => false,
            ])
            ->add('validFrom', DateType::class, [
                'label' => 'billing.payment.valid_from',
                'help' => 'billing.payment.valid_from_help',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new NotNull()],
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
            'data_class' => Payment::class,
            'empty_data' => static fn (FormInterface $form): ?Payment => self::paymentFrom($form),
        ]);
        $resolver->setRequired('unit');
        $resolver->setAllowedTypes('unit', Unit::class);
    }

    /**
     * Baut den Satz aus dem, was jemand eingetragen hat — oder gar keinen.
     *
     * Ist der Betrag unlesbar oder der Tag leer, entsteht hier nichts: Der Fehler steht
     * bereits am Feld, und ein halber Satz verdeckte ihn nur.
     *
     * @param FormInterface<Payment> $form
     */
    private static function paymentFrom(FormInterface $form): ?Payment
    {
        $unit = $form->getConfig()->getOption('unit');
        \assert($unit instanceof Unit);

        $amount = $form->get('amount')->getData();
        $validFrom = $form->get('validFrom')->getData();

        if (!$amount instanceof Money || !$validFrom instanceof \DateTimeImmutable) {
            return null;
        }

        return new Payment($unit, $amount, $validFrom);
    }
}
