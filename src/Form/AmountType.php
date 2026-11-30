<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Transformer\MoneyTransformer;
use App\ValueObject\Money;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Ein Geldbetrag als Feld.
 *
 * Ein Textfeld und kein Zahlenfeld. Ein `number` gäbe den Wert als Gleitkommazahl an den
 * Server, und damit wäre der Fehler eingebaut, bevor irgendjemand rechnet. Die Währung kommt
 * vom Objekt und nicht aus dem Feld: Es gibt keinen Kurs in dieser Anwendung.
 *
 * @extends AbstractType<?Money>
 */
final class AmountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $currency = $options['currency'];
        \assert(\is_string($currency));

        $builder->addModelTransformer(new MoneyTransformer($currency));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['invalid_message' => 'billing.amount_invalid']);
        $resolver->setRequired('currency');
        $resolver->setAllowedTypes('currency', 'string');
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
