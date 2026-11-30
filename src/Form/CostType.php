<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Enum\ValueOrigin;
use App\Repository\CostCategoryRepository;
use App\ValueObject\Money;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Ein Kostenposten einer Periode.
 *
 * Die Herkunft steht im Formular. Von Hand eingetragen ist etwas anderes als aus einem
 * Dokument übernommen; wer das später nicht unterscheiden kann, weiß nicht, welcher Zahl er
 * trauen darf.
 *
 * Der Posten entsteht aus dem Formular, nicht davor. Ein Kostenposten ohne Kostenart und
 * ohne Betrag ist keiner; ihn leer anzulegen und hinterher zu füllen hieße, für einen
 * Augenblick eine Zeile zu führen, die nichts bedeutet.
 *
 * @extends AbstractType<Cost>
 */
final class CostType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $period = $options['period'];
        \assert($period instanceof BillingPeriod);
        $property = $period->getProperty();

        $builder
            ->add('name', TextType::class, [
                'label' => 'billing.cost.name',
                'help' => 'billing.cost.name_help',
                'constraints' => [new NotBlank(), new Length(max: 160)],
            ])
            ->add('category', EntityType::class, [
                'label' => 'billing.cost.category',
                'class' => CostCategory::class,
                'choice_label' => 'name',
                'constraints' => [new NotNull()],
                'query_builder' => static fn (CostCategoryRepository $categories) => $categories->createQueryBuilder('c')
                    ->andWhere('c.property = :property')
                    ->andWhere('c.active = true')
                    ->setParameter('property', $property)
                    ->orderBy('c.name', \SortDirection::Ascending),
            ])
            ->add('amount', AmountType::class, [
                'label' => 'billing.cost.amount',
                'currency' => $property->getCurrency(),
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
            'data_class' => Cost::class,
            'empty_data' => static fn (FormInterface $form): ?Cost => self::costFrom($form),
        ]);
        $resolver->setRequired('period');
        $resolver->setAllowedTypes('period', BillingPeriod::class);
    }

    /**
     * Baut den Posten aus dem, was jemand eingetragen hat — oder gar keinen.
     *
     * Fehlt die Kostenart oder ist der Betrag unlesbar, entsteht hier nichts. Das Formular
     * trägt den Fehler dann bereits am Feld; einen halben Posten anzulegen, um ihn gleich
     * darauf wegzuwerfen, verdeckte nur die eigentliche Meldung.
     *
     * @param FormInterface<Cost> $form
     */
    private static function costFrom(FormInterface $form): ?Cost
    {
        $period = $form->getConfig()->getOption('period');
        \assert($period instanceof BillingPeriod);

        $category = $form->get('category')->getData();
        $amount = $form->get('amount')->getData();

        if (!$category instanceof CostCategory || !$amount instanceof Money) {
            return null;
        }

        return new Cost($period, $category, (string) $form->get('name')->getData(), $amount);
    }
}
