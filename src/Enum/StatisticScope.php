<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Worauf sich eine Kennzahl bezieht: auf ein Gerät oder auf ein Zimmer.
 *
 * Der Bezug wird in die Anweisung eingesetzt und nicht gebunden. Ein Spaltenname ist
 * kein Parameter — die Datenbank nimmt an dieser Stelle keinen. Als Zeichenkette übergeben
 * hinge damit ein Stück Anweisung an einem beliebigen Wert; als Fall dieser Aufzählung ist
 * die Menge geschlossen und vom Typprüfer bewacht.
 */
enum StatisticScope: string
{
    case Device = 'device';
    case Room = 'room';

    /**
     * Die Spalte, nach der gruppiert wird.
     */
    public function subjectColumn(): string
    {
        return self::Device === $this ? 'device_id' : 'room_id';
    }

    /**
     * Die zweite Spalte des Schlüssels — sie bleibt leer und macht die Zeile eindeutig.
     */
    public function otherColumn(): string
    {
        return self::Device === $this ? 'room_id' : 'device_id';
    }
}
