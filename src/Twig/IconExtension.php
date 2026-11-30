<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Zeichen als eingebettetes SVG.
 *
 * Im Dokument und nicht als Schriftart. Eine Zeichenschrift lädt hundert Zeichen, um
 * zwanzig zu zeigen, und ein Zeichen, das als Buchstabe kommt, liest eine Sprachausgabe
 * mit. Eingebettet erbt es die Farbe seiner Umgebung — in beiden Belegungen ohne eine
 * zweite Datei.
 *
 * Nichts wird zur Laufzeit geholt. Die Dateien liegen im Repository; das ausgelieferte
 * HTML ruft keinen fremden Host auf.
 *
 * Ein Zeichen schmückt, es trägt nie die Aussage. Es ist deshalb `aria-hidden`; die
 * Beschriftung daneben trägt sie.
 */
final class IconExtension extends AbstractExtension
{
    /** @var array<string, string> */
    private array $cache = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/assets/icons')]
        private readonly string $directory,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('icon', $this->icon(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * @param string $name Dateiname ohne Endung, etwa `house`
     */
    public function icon(string $name, string $class = 'icon'): string
    {
        if (isset($this->cache[$name.'|'.$class])) {
            return $this->cache[$name.'|'.$class];
        }

        // Nur Kleinbuchstaben, Ziffern und Bindestrich: Ein Name aus einer Variablen darf
        // nicht aus dem Verzeichnis herausführen.
        if (1 !== preg_match('/^[a-z0-9-]+$/', $name)) {
            throw new \InvalidArgumentException(\sprintf('Der Zeichenname "%s" ist nicht zulässig.', $name));
        }

        $file = $this->directory.'/'.$name.'.svg';
        $svg = is_file($file) ? file_get_contents($file) : false;

        if (false === $svg) {
            throw new \InvalidArgumentException(\sprintf('Das Zeichen "%s" gibt es nicht.', $name));
        }

        // Der Lizenzhinweis der Zeichensammlung steht in der README und nicht in jedem
        // ausgelieferten Element.
        $svg = preg_replace('/<!--.*?-->/s', '', $svg) ?? $svg;

        return $this->cache[$name.'|'.$class] = str_replace(
            '<svg ',
            \sprintf('<svg class="%s" aria-hidden="true" focusable="false" fill="currentColor" ', $class),
            trim($svg),
        );
    }
}
