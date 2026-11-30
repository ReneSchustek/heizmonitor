<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Setting;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Setting>
 */
class SettingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Setting::class);
    }

    /**
     * Alle abgelegten Einstellungen auf einmal.
     *
     * Es sind wenige Zeilen — nur die, die jemand vom Vorgabewert weg geändert hat. Sie
     * einzeln nachzuladen erzeugte eine Abfrage je Zugriff, und Einstellungen werden im
     * Aufbau einer Seite mehrfach gelesen.
     *
     * @return array<string, Setting>
     */
    public function findAllByKey(): array
    {
        $settings = [];

        foreach ($this->findAll() as $setting) {
            $settings[$setting->getKey()] = $setting;
        }

        return $settings;
    }

    public function save(Setting $setting): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($setting);
        $manager->flush();
    }

    /**
     * Entfernt eine Einstellung. Damit gilt wieder ihr Vorgabewert — auch ein künftiger,
     * falls er sich mit einer neuen Fassung ändert.
     */
    public function remove(Setting $setting): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($setting);
        $manager->flush();
    }
}
