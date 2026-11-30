<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Webhook;
use App\Enum\WebhookEvent;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Url;

/**
 * Ein Ereignisziel anlegen oder ändern.
 *
 * Das Geheimnisfeld ist immer leer. Ein leeres Feld lässt das hinterlegte Geheimnis
 * stehen; sonst löschte jedes Speichern der übrigen Angaben die Signatur, und die Aufrufe
 * kämen beim Empfänger als ungeprüft an.
 *
 * Die Ereignisse werden ausgewählt. Ein Ziel, das alles bekommt, bekommt bei jeder
 * Abfragerunde einen Aufruf — auch wenn es nur auf Störungen wartet.
 *
 * @extends AbstractType<Webhook>
 */
final class WebhookType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'webhook.name',
                'constraints' => [new NotBlank(), new Length(max: 120)],
            ])
            ->add('target', UrlType::class, [
                'label' => 'webhook.target',
                'help' => 'webhook.target_help',
                'default_protocol' => null,
                'constraints' => [new NotBlank(), new Length(max: 255), new Url(requireTld: false)],
            ])
            ->add('geheimnis', PasswordType::class, [
                'label' => 'webhook.secret',
                'help' => 'webhook.secret_help',
                'mapped' => false,
                'required' => false,
                'constraints' => [new Length(max: 200)],
            ])
            ->add('events', EnumType::class, [
                'label' => 'webhook.events',
                'help' => 'webhook.events_help',
                'class' => WebhookEvent::class,
                'multiple' => true,
                'expanded' => true,
                'choice_label' => static fn (WebhookEvent $event): string => $event->label(),
                'constraints' => [new Count(min: 1)],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'webhook.active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Webhook::class]);
    }
}
