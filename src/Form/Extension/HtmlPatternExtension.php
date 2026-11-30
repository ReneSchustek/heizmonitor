<?php

declare(strict_types=1);

namespace App\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Ein Muster, das der Browser kennt.
 *
 * Die Prüfung soll ankommen, bevor die Seite neu lädt. Eine `Regex`-Prüfung wirkt sonst
 * erst auf dem Server: Der Browser schickt ab, die Seite kommt zurück, und irgendwo darin
 * steht eine Meldung. Als `pattern` am Feld hält der Browser die Eingabe selbst an und sagt
 * unmittelbar, was er erwartet.
 *
 * Das Muster wird nicht zweimal geschrieben. Es kommt aus derselben Prüfung, die auf dem
 * Server gilt — eine zweite Fassung im Formular liefe irgendwann auseinander. Ein leeres
 * Feld lässt HTML5 dabei in Ruhe; ob es ausgefüllt sein muss, entscheidet weiter `required`.
 */
final class HtmlPatternExtension extends AbstractTypeExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getExtendedTypes(): iterable
    {
        return [TextType::class];
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        // Ein von Hand gesetztes Muster gewinnt: Wer es ausdrücklich hinschreibt, meint es.
        if (isset($view->vars['attr']['pattern'])) {
            return;
        }

        foreach ($this->patternConstraints($options) as $constraint) {
            $pattern = $constraint->getHtmlPattern();

            if (null === $pattern) {
                continue;
            }

            $view->vars['attr']['pattern'] = $pattern;
            $view->vars['attr']['title'] = $this->translator->trans($constraint->message, [], 'validators');

            return;
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return list<Regex>
     */
    private function patternConstraints(array $options): array
    {
        $constraints = $options['constraints'] ?? [];

        if (!\is_array($constraints)) {
            return [];
        }

        return array_values(array_filter(
            $constraints,
            static fn (mixed $constraint): bool => $constraint instanceof Regex,
        ));
    }
}
