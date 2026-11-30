<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Transformer\QuantityTransformer;
use App\ValueObject\Quantity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Eine Verbrauchsmenge als Feld.
 *
 * Ein Textfeld und kein Zahlenfeld — aus demselben Grund wie beim Betrag: Ein `number`
 * gäbe den Wert als Gleitkommazahl an den Server.
 *
 * Die Einheit kommt von der Geräteart und nicht aus dem Feld. Ein Heizkostenverteiler hat
 * keine; das Feld trägt dann auch keine.
 *
 * @extends AbstractType<?Quantity>
 */
final class QuantityType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $unit = $options['unit'];
        \assert(null === $unit || \is_string($unit));

        $builder->addModelTransformer(new QuantityTransformer($unit));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'invalid_message' => 'billing.quantity_invalid',
            'unit' => null,
        ]);
        $resolver->setAllowedTypes('unit', ['string', 'null']);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
