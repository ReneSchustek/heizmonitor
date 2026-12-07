<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Das Liniendiagramm bleibt auf seiner Zeichenfläche — auch bei Frost.
 */
final class LineChartTest extends KernelTestCase
{
    public function testValuesBelowZeroStayInsideTheDrawing(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $svg = $twig->render('components/line-chart.html.twig', [
            'label' => 'Außentemperatur',
            'points' => [['value' => -8.0, 'title' => 'a'], ['value' => 4.0, 'title' => 'b']],
        ]);

        preg_match_all('/y1="([^"]+)"/', $svg, $matches);

        self::assertSame([56.0, 4.0], array_map(floatval(...), $matches[1]));
    }
}
