<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Enum\ValueOrigin;
use App\Repository\MeterDeviceRepository;
use App\ValueObject\Quantity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Eine Ablesung eines Erfassungsgeräts in einer Periode.
 *
 * Das Kennzeichen für die Schätzung ist Teil des Formulars, nicht eine Notiz daneben. Ein
 * Schätzwert, der wie eine Ablesung aussieht, macht jeden späteren Vergleich unbrauchbar.
 *
 * Anfangs- und Endstand sind freiwillig. Ein Heizkostenverteiler wird zum Stichtag
 * zurückgesetzt und weist nur die Einheiten der Periode aus; ein Zähler nennt beide Stände.
 * Wo beide dastehen und nicht zum Verbrauch passen, wird das gemeldet und nicht verrechnet.
 *
 * Die Felder tragen keine Einheit. Welche gilt, hängt an der Art des gewählten Geräts,
 * und die steht erst nach dem Absenden fest. Die Ablesung fragt beim Lesen ihr Gerät —
 * dieselbe Einheit an zwei Stellen zu führen hieße, dass sie sich widersprechen kann.
 *
 * @extends AbstractType<MeterReading>
 */
final class MeterReadingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $period = $options['period'];
        \assert($period instanceof BillingPeriod);

        $builder
            ->add('device', EntityType::class, [
                'label' => 'meter.reading.device',
                'class' => MeterDevice::class,
                'choice_label' => static fn (MeterDevice $device): string => self::nameOf($device),
                'constraints' => [new NotNull()],
                'query_builder' => static fn (MeterDeviceRepository $devices) => $devices->createQueryBuilder('d')
                    ->andWhere('d.unit = :unit')
                    ->setParameter('unit', $period->getUnit())
                    ->addOrderBy('d.number', \SortDirection::Ascending),
            ])
            ->add('consumption', QuantityType::class, [
                'label' => 'meter.reading.consumption',
                'help' => 'meter.reading.consumption_help',
                'constraints' => [new NotNull()],
            ])
            ->add('recordedOn', DateType::class, [
                'label' => 'meter.reading.recorded_on',
                'help' => 'meter.reading.recorded_on_help',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('startValue', QuantityType::class, [
                'label' => 'meter.reading.start_value',
                'required' => false,
            ])
            ->add('endValue', QuantityType::class, [
                'label' => 'meter.reading.end_value',
                'required' => false,
            ])
            ->add('estimated', CheckboxType::class, [
                'label' => 'meter.reading.estimated',
                'help' => 'meter.reading.estimated_help',
                'required' => false,
            ])
            ->add('tenantChange', CheckboxType::class, [
                'label' => 'meter.reading.tenant_change',
                'help' => 'meter.reading.tenant_change_help',
                'required' => false,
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
            'data_class' => MeterReading::class,
            'empty_data' => static fn (FormInterface $form): ?MeterReading => self::readingFrom($form),
        ]);
        $resolver->setRequired('period');
        $resolver->setAllowedTypes('period', BillingPeriod::class);
    }

    /**
     * Wie ein Gerät in der Auswahl heißt: Nummer, und dahinter die Bezeichnung, falls es
     * eine trägt. Die Nummer steht vorn — sie ist es, die auf der Abrechnung steht.
     */
    private static function nameOf(MeterDevice $device): string
    {
        $label = $device->getLabel();

        return null === $label || '' === trim($label)
            ? $device->getNumber()
            : \sprintf('%s (%s)', $device->getNumber(), $label);
    }

    /**
     * @param FormInterface<MeterReading> $form
     */
    private static function readingFrom(FormInterface $form): ?MeterReading
    {
        $period = $form->getConfig()->getOption('period');
        \assert($period instanceof BillingPeriod);

        $device = $form->get('device')->getData();
        $consumption = $form->get('consumption')->getData();

        if (!$device instanceof MeterDevice || !$consumption instanceof Quantity) {
            return null;
        }

        return new MeterReading($device, $period, $consumption);
    }
}
