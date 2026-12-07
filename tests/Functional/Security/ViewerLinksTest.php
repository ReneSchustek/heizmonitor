<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\Anomaly;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Repository\AnomalyRepository;
use App\Service\Demo\DemoInstaller;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\DemoRequest;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kein Verweis führt ein Betrachterkonto vor eine verschlossene Tür.
 *
 * Abgelaufen wird alles, was von der Startseite aus erreichbar ist, über dem Demo-Bestand —
 * leere Seiten zeigen keine Verweise.
 */
final class ViewerLinksTest extends WebTestCase
{
    use CreatesUsers;

    /** Genug, um jede Seitenart mehrfach zu sehen, ohne jeden Zeitraum einzeln abzulaufen. */
    private const int PAGES_PER_PATH = 3;

    public function testNoLinkShownToAViewerIsForbidden(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->demoWithOpenAnomaly();
        $client->loginUser($this->createUser('verweise-betrachter@example.org'));

        self::assertSame([], $this->forbiddenLinks($client));
    }

    /**
     * @return list<string> Ziel samt der Seite, auf der der Verweis steht
     */
    private function forbiddenLinks(KernelBrowser $client): array
    {
        $queue = ['/' => 'Einstieg'];
        $seen = [];
        $forbidden = [];

        while ([] !== $queue) {
            $target = (string) array_key_first($queue);
            $source = $queue[$target];
            unset($queue[$target]);

            $path = (string) parse_url($target, \PHP_URL_PATH);
            $seen[$path] = ($seen[$path] ?? 0) + 1;
            if ($seen[$path] > self::PAGES_PER_PATH) {
                continue;
            }

            $crawler = $client->request('GET', $target);

            if (Response::HTTP_FORBIDDEN === $client->getResponse()->getStatusCode()) {
                $forbidden[] = $target.' auf '.$source;

                continue;
            }

            foreach ($crawler->filter('a[href^="/"]')->extract(['href']) as $href) {
                $href = explode('#', $href)[0];

                if ('' !== $href && '/abmelden' !== $href && !isset($queue[$href]) && $href !== $target) {
                    $queue[$href] = $target;
                }
            }
        }

        return $forbidden;
    }

    private function demoWithOpenAnomaly(): void
    {
        $now = new \DateTimeImmutable();
        $property = $this->service(DemoInstaller::class)->install(DemoRequest::forDays(1, 40, $now));

        $this->service(AnomalyRepository::class)->save(new Anomaly(
            $property,
            AnomalyKind::DeviceUnreachable,
            FindingSeverity::Critical,
            $now->modify('-2 hours'),
            ['%device%' => 'Regler', '%minutes%' => '120', '%threshold%' => '60'],
        ));
    }
}
