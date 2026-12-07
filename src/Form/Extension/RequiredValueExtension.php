<?php

declare(strict_types=1);

namespace App\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Ein Pflichtfeld, das leer ankommt, ist ungültig.
 *
 * `required` hält nur den Browser auf, und auch ihn nicht bei lauter Leerzeichen. Ohne diese
 * Prüfung gelangte das leere Feld als `null` in den Setter der Entität und endete in einem
 * Serverfehler, bevor irgendeine Prüfregel gefragt wurde. Ein ungültiges Feld wird dagegen
 * gar nicht geschrieben und trägt seine Meldung.
 */
final class RequiredValueExtension extends AbstractTypeExtension
{
    private const string MESSAGE = 'This value should not be blank.';

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$options['required'] || !$options['mapped'] || $options['compound']) {
            return;
        }

        $builder->addModelTransformer(new CallbackTransformer(
            static fn (mixed $value): mixed => $value,
            static function (mixed $value): mixed {
                if (null === $value) {
                    throw new TransformationFailedException('Ein Pflichtfeld kam leer an.', invalidMessage: self::MESSAGE);
                }

                return $value;
            },
        ));
    }
}
