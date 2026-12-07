<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\NotificationChannel;
use App\Entity\NotificationRule;
use App\Entity\Property;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Repository\NotificationChannelRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Eine Regel: was worüber an wen geht.
 *
 * Die drei Zahlen sind die Schrauben gegen die Menge. Sperrfrist, Sammelfenster,
 * Ruhezeit. Wer sie alle auf null stellt, bekommt jede Meldung einzeln und sofort — und
 * liest nach einer Woche keine mehr.
 *
 * @extends AbstractType<NotificationRule>
 */
final class NotificationRuleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $property = $options['property'];
        \assert($property instanceof Property);

        $builder
            ->add('name', TextType::class, [
                'label' => 'notification.rule.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('kind', EnumType::class, [
                'label' => 'notification.rule.kind',
                'help' => 'notification.rule.kind_help',
                'class' => AnomalyKind::class,
                'choice_label' => static fn (AnomalyKind $kind): string => $kind->label(),
                'choice_translation_domain' => 'messages',
                'required' => false,
                'placeholder' => 'notification.rule.any_kind',
            ])
            ->add('minimumSeverity', EnumType::class, [
                'label' => 'notification.rule.minimum_severity',
                'help' => 'notification.rule.minimum_severity_help',
                'class' => FindingSeverity::class,
                'choice_label' => static fn (FindingSeverity $severity): string => $severity->anomalyLabel(),
                'choice_translation_domain' => 'messages',
            ])
            ->add('channels', EntityType::class, [
                'label' => 'notification.rule.channels',
                'help' => 'notification.rule.channels_help',
                'class' => NotificationChannel::class,
                'choice_label' => 'name',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'query_builder' => static fn (NotificationChannelRepository $channels) => $channels
                    ->createQueryBuilder('c')
                    ->andWhere('c.property = :property')
                    ->setParameter('property', $property)
                    ->orderBy('c.name', \SortDirection::Ascending),
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'notification.rule.active',
                'required' => false,
            ])
            ->add('quietFromHour', IntegerType::class, [
                'label' => 'notification.rule.quiet_from',
                'help' => 'notification.rule.quiet_help',
                'required' => false,
                'constraints' => [new Range(min: 0, max: 23)],
            ])
            ->add('quietUntilHour', IntegerType::class, [
                'label' => 'notification.rule.quiet_until',
                'required' => false,
                'constraints' => [new Range(min: 0, max: 23)],
            ])
            ->add('digestMinutes', IntegerType::class, [
                'label' => 'notification.rule.digest_minutes',
                'help' => 'notification.rule.digest_help',
                'empty_data' => '0',
                'constraints' => [new PositiveOrZero()],
            ])
            ->add('cooldownMinutes', IntegerType::class, [
                'label' => 'notification.rule.cooldown_minutes',
                'help' => 'notification.rule.cooldown_help',
                'empty_data' => '0',
                'constraints' => [new PositiveOrZero()],
            ])
            ->add('dailyDigest', CheckboxType::class, [
                'label' => 'notification.rule.daily_digest',
                'help' => 'notification.rule.daily_digest_help',
                'required' => false,
            ])
            ->add('dailyDigestHour', IntegerType::class, [
                'label' => 'notification.rule.daily_digest_hour',
                'empty_data' => '8',
                'constraints' => [new Range(min: 0, max: 23)],
            ])
            ->add('note', TextareaType::class, [
                'label' => 'notification.rule.note',
                'help' => 'notification.rule.note_help',
                'required' => false,
                'attr' => ['rows' => 3],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => NotificationRule::class,
            'empty_data' => static fn (FormInterface $form): ?NotificationRule => self::ruleFrom($form),
        ]);
        $resolver->setRequired('property');
        $resolver->setAllowedTypes('property', Property::class);
    }

    /**
     * @param FormInterface<NotificationRule> $form
     */
    private static function ruleFrom(FormInterface $form): ?NotificationRule
    {
        $property = $form->getConfig()->getOption('property');
        \assert($property instanceof Property);

        $name = $form->get('name')->getData();

        return \is_string($name) && '' !== trim($name) ? new NotificationRule($property, $name) : null;
    }
}
