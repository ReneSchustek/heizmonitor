<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use App\Repository\BillingPeriodRepository;
use App\Repository\UnitRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Das Hochladen einer Heizkostenabrechnung.
 *
 * Die Prüfung steht zweimal: hier und im Archiv. Am Feld, damit der Benutzer die
 * Meldung dort liest, wo er sie verursacht hat — und im Archiv, weil ein Formular nur das
 * abfängt, was durch das Formular kommt.
 *
 * Mehrere Dateien sind ein Beleg. Wer seine Abrechnung abfotografiert, hat eine Datei
 * je Seite; die Reihenfolge ist die ihrer Namen. Eine Seite nachzureichen würde zwar eine
 * vergessene Aufnahme verzeihen, machte aber die Fundstelle „Seite 7" nachträglich
 * beweglich, und an der hängt später jede Zahl.
 *
 * Die Periode ist freiwillig. Welchen Zeitraum die Abrechnung abdeckt, sagt sie selbst;
 * die Zuordnung lässt sich nach dem Lesen noch nachziehen. Sie hier zu erzwingen hieße, vor
 * dem Lesen eine Entscheidung zu verlangen, die das Lesen erst begründet.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class BillingDocumentUploadType extends AbstractType
{
    public function __construct(
        #[Autowire('%app.billing_document.max_image_bytes%')]
        private readonly int $maxImageBytes,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('unit', EntityType::class, [
                'label' => 'billing.document.unit',
                'class' => Unit::class,
                'choice_label' => 'name',
                'constraints' => [new NotNull()],
                'query_builder' => static fn (UnitRepository $units) => $units->createQueryBuilder('u')
                    ->andWhere('u.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('u.name', \SortDirection::Ascending),
            ])
            ->add('period', EntityType::class, [
                'label' => 'billing.document.period',
                'help' => 'billing.document.period_help',
                'class' => BillingPeriod::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'billing.document.period_none',
                'query_builder' => static fn (BillingPeriodRepository $periods) => $periods->createQueryBuilder('p')
                    ->join('p.unit', 'u')
                    ->andWhere('u.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('p.startsOn', \SortDirection::Descending),
            ])
            ->add('file', FileType::class, [
                'label' => 'billing.document.file',
                'help' => 'billing.document.file_help',
                'mapped' => false,
                // Mehrere Dateien in einem Zug: Wer seine Abrechnung abfotografiert, hat
                // eine Datei je Seite. Sie nacheinander einzureichen hieße, denselben
                // Vorgang für jede Seite zu wiederholen.
                'multiple' => true,
                'constraints' => [
                    new NotNull(message: 'billing.document.file_missing'),
                    new Count(min: 1, minMessage: 'billing.document.file_missing'),
                    new All([
                        new File(
                            // Die Grenze kommt aus der Umgebung; null wäre dort keine Angabe,
                            // sondern ein Versehen — deshalb mindestens ein Byte. Eine Aufnahme
                            // ist größer als ein PDF derselben Abrechnung und hat ihre eigene.
                            maxSize: max(1, $this->maxImageBytes),
                            mimeTypes: ['application/pdf', 'image/jpeg', 'image/png', 'image/tiff'],
                            mimeTypesMessage: 'billing.document.file_type',
                        ),
                    ]),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }
}
