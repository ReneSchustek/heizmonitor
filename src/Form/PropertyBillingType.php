<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BillingPeriod;
use App\Entity\PropertyBilling;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Die Summen der Liegenschaft für eine Abrechnungsperiode.
 *
 * Drei Felder und kein Freitext. Aus einer Hausabrechnung werden nur Summen übernommen;
 * ein Bemerkungsfeld wäre die Stelle, an der Namen und Wohnungsnummern anderer Parteien
 * doch landen.
 *
 * @extends AbstractType<PropertyBilling>
 */
final class PropertyBillingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $period = $options['period'];
        \assert($period instanceof BillingPeriod);

        $builder
            ->add('heatingCosts', AmountType::class, [
                'label' => 'property_billing.heating_costs',
                'help' => 'property_billing.heating_costs_help',
                'currency' => $period->getProperty()->getCurrency(),
                'constraints' => [new NotNull()],
            ])
            ->add('waterCosts', AmountType::class, [
                'label' => 'property_billing.water_costs',
                'help' => 'property_billing.water_costs_help',
                'currency' => $period->getProperty()->getCurrency(),
                'constraints' => [new NotNull()],
            ])
            ->add('totalUnits', QuantityType::class, [
                'label' => 'property_billing.total_units',
                'help' => 'property_billing.total_units_help',
                'constraints' => [new NotNull()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PropertyBilling::class,
            'empty_data' => static fn (FormInterface $form): ?PropertyBilling => self::totalsFrom($form),
        ]);
        $resolver->setRequired('period');
        $resolver->setAllowedTypes('period', BillingPeriod::class);
    }

    /**
     * Baut die Summen aus dem, was jemand eingetragen hat — oder gar keine.
     *
     * Fehlt eine der drei Zahlen, entsteht hier nichts: Das Formular trägt den Fehler dann
     * bereits am Feld, und ein halber Datensatz verdeckte nur die eigentliche Meldung.
     *
     * @param FormInterface<PropertyBilling> $form
     */
    private static function totalsFrom(FormInterface $form): ?PropertyBilling
    {
        $period = $form->getConfig()->getOption('period');
        \assert($period instanceof BillingPeriod);

        $heating = $form->get('heatingCosts')->getData();
        $water = $form->get('waterCosts')->getData();
        $units = $form->get('totalUnits')->getData();

        if (!$heating instanceof Money || !$water instanceof Money || !$units instanceof Quantity) {
            return null;
        }

        return new PropertyBilling($period, $heating, $water, $units);
    }
}
