# Die FRITZ!Box einrichten

Die Anwendung spricht die FRITZ!Box über deren Hausautomations-Schnittstelle an. Dafür
braucht sie ein eigenes Konto auf der Box — **nicht** das Verwaltungskonto, mit dem Sie die
Box selbst bedienen.

Der ganze Vorgang dauert fünf Minuten und besteht aus zwei Teilen: ein Konto in der Box, eine
Verbindung in der Anwendung.

## Inhalt

- [Ein Konto in der Box anlegen](#ein-konto-in-der-box-anlegen)
- [Die Verbindung in der Anwendung](#die-verbindung-in-der-anwendung)
- [Fensterkontakte](#fensterkontakte)
- [Warum keine Portfreigabe](#warum-keine-portfreigabe)
- [Wenn die Verbindung nicht zustande kommt](#wenn-die-verbindung-nicht-zustande-kommt)
- [Was die Anwendung mit dem Kennwort macht](#was-die-anwendung-mit-dem-kennwort-macht)

## Ein Konto in der Box anlegen

1. Die Oberfläche der Box öffnen (`http://fritz.box`) und anmelden.
2. **System → FRITZ!Box-Benutzer → Benutzer hinzufügen**.
3. Benutzernamen und ein eigenes Kennwort vergeben. Ein Vorschlag: `heizmonitor`.
4. **Das Recht „Smart Home" setzen.** Damit liest und steuert die Anwendung die Thermostate.
5. **Das Recht „FRITZ!Box Einstellungen" nur setzen, wenn Urlaube in der Box stehen sollen.**
   Die Abwägung steht [unten](#das-recht-fritzbox-einstellungen). Alle anderen Häkchen bleiben
   leer — weniger Rechte begrenzen den Schaden, falls die Zugangsdaten abhandenkommen.
6. **„Zugang auch aus dem Internet erlaubt" bleibt aus.** Siehe unten.
7. Speichern.

**Warum ein eigenes Konto und nicht das Verwaltungskonto:** Ein Konto, das nur Thermostate
steuern darf, kann keine Einstellungen der Box ändern und kein WLAN abschalten. Und wenn Sie
es später zurückziehen wollen, betrifft das nur diese Anwendung.

### Das Recht „FRITZ!Box Einstellungen"

Urlaubszeiträume trägt die Box nur für ein Konto mit diesem Recht ein. Es ist eine Abwägung:

| | Nur „Smart Home" | Zusätzlich „FRITZ!Box Einstellungen" |
|---|---|---|
| Messen, Auswerten, Steuern | geht | geht |
| Urlaub hält die Temperatur | ja, der Heizmonitor setzt den Wert regelmäßig neu | ja, die Box hält ihn selbst |
| Urlaub in der Oberfläche der Box sichtbar | nein, die Auszeit trägt einen Hinweis | ja |
| Was das Konto sonst darf | nur Smart Home | auch die Einstellungen der Box |

**Mit dem zweiten Recht darf das Konto weit mehr als Urlaube eintragen.** Wer Zugangsdaten
erbeutet, kann dann auch die Box umstellen. Lassen Sie es weg, wenn Ihnen das Nachsetzen
genügt.

## Die Verbindung in der Anwendung

1. In der Anwendung **Verbindungen → Verbindung anlegen**.
2. Eintragen:

| Feld | Wert |
|------|------|
| Name | Frei gewählt, etwa „FRITZ!Box Wohnung" |
| Adresse | `http://192.168.178.1` oder `http://fritz.box` |
| Benutzername | Das eben angelegte Konto |
| Kennwort | Dessen Kennwort |

3. **Verbindung prüfen** drücken.

Bei Erfolg nennt die Antwort die Fassung der Firmware und die Zahl der gefundenen Geräte.
Erst danach lohnt der nächste Schritt — die Geräteerkennung, beschrieben in
[Erste Schritte](erste-schritte.md#4-geräte-übernehmen).

Das Abfrageintervall steht in den Einstellungen und lässt sich je Verbindung abweichend
setzen. Die Vorgabe von fünf Minuten ist für ein Thermostat reichlich: Es regelt träge,
häufigeres Abfragen erzeugt Last und Datenmenge, ohne mehr zu zeigen.

## Fensterkontakte

Ein FRITZ!Smart Control 350 erscheint in **Geräte suchen** einmal, mit Zustand und Batterie.
Die Box führt ihn intern als zwei Einträge; die Anwendung legt beide zusammen. Ordnen Sie ihn
dem Raum zu, in dem er hängt: Die Auffälligkeit „Heizung läuft bei offenem Fenster" stützt
sich auf den Kontakt im Raum des Reglers.

**Das Herunterregeln bei offenem Fenster macht die Box selbst.** Dafür in der Box am Regler
unter *Fenster-offen-Erkennung* „externer Sensor" wählen und den Kontakt des Raums eintragen.
Die Anwendung steuert dabei nichts; sie zeigt, was Kontakt und Regler melden.

## Warum keine Portfreigabe

Läuft die Anwendung nicht im selben Netz wie die Box — etwa auf einem Mietserver —, liegt der
Gedanke nahe, den Zugriff auf die Box von außen freizugeben. **Tun Sie das nicht.** Eine
Portfreigabe auf die Box stellt die Hausautomation ins offene Netz; wer die Adresse kennt,
klopft dort an.

Der Weg führt stattdessen über einen Tunnel ins Heimnetz. Zwei gängige Möglichkeiten:

- **WireGuard**, das die Box selbst mitbringt (*Internet → Freigaben → VPN*). Der Server
  wählt sich ins Heimnetz ein und erreicht die Box dann unter ihrer internen Adresse.
- **Ein Rechner im Heimnetz**, auf dem die Anwendung läuft — ein kleiner Einplatinenrechner
  genügt. Dann stellt sich die Frage gar nicht.

## Wenn die Verbindung nicht zustande kommt

| Meldung | Wahrscheinliche Ursache |
|---------|------------------------|
| Zeitüberschreitung | Die Adresse ist aus Sicht der Anwendung nicht erreichbar. Vom selben Rechner aus prüfen: `curl -I http://fritz.box`. |
| Anmeldung abgelehnt | Benutzername oder Kennwort falsch — oder dem Konto fehlt das Recht „Smart Home". |
| Die Box verweigert die Gerätekonfiguration | Im Verlauf bei einem Urlaub: Dem Konto fehlt das Recht „FRITZ!Box Einstellungen". Der Urlaub hält trotzdem, er steht nur nicht in der Box. Nach dem Setzen wirkt das Recht ab dem nächsten Urlaub; ein gescheitertes Austragen wiederholt der Heizmonitor von selbst. |
| Verbunden, aber keine Geräte | Die Box kennt keine Smart-Home-Geräte. In der Box unter *Smart Home* nachsehen, ob die Thermostate dort angemeldet sind. |
| Die Verbindung ist „gestört" | Nach mehreren Fehlschlägen in Folge fragt die Anwendung nicht weiter ab. Ursache beheben, dann in der Anwendung **freigeben**. |

**Eine gestörte Verbindung wird bewusst nicht weiter abgefragt.** Sonst liefe die Anwendung
alle fünf Minuten gegen dieselbe Wand und füllte das Protokoll, während niemand hinsieht.

## Was die Anwendung mit dem Kennwort macht

Das Kennwort wird **verschlüsselt gespeichert** (libsodium, XSalsa20-Poly1305) und nie im
Klartext abgelegt oder protokolliert. Der Schlüssel steht in der Umgebung der Anwendung, nicht
in der Datenbank — wer nur die Datenbank hat, hat die Zugangsdaten nicht.

In der Oberfläche lässt es sich ändern, aber nicht mehr anzeigen.

Das Anmeldeverfahren gegenüber der Box ergibt sich aus deren Antwort: Neuere Fassungen fordern
mit einem PBKDF2-Muster auf, ältere mit einem MD5-Muster. Beides wird bedient, und es gibt
dafür **keine Einstellung** — es wäre eine Frage an den Benutzer, die er nicht beantworten
kann und die die Box selbst beantwortet.
