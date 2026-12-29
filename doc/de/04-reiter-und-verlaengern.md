# 4 Reiter „Anteil Übersicht“ und Verlängern

[Zurück zum Inhalt](README.md)

## Reiter „Anteil Übersicht“

Am Kontakt gibt es den Reiter „Anteil Übersicht“. Er zeigt je Mitgliedschaftstyp die letzte Mitgliedschaft mit
ihren Posten.

![Reiter Anteil Übersicht](../img/reiter-anteil-uebersicht.jpg)

| Knopf | Wirkung |
|---|---|
| Solawi Verlängerung | Öffnet das Verlängern (unten) |
| Posten aktualisieren | Prüft die Raten dieses Kontakts gegen die Preise ([Kapitel 6](06-pflege.md)) |
| SEPA-Zahlungen verknüpfen | Öffnet die SEPA-Zuordnung dieses Kontakts ([Kapitel 7](07-sepa-zuordnung.md)) |
| Neu laden | Lädt den Reiter neu |

Je Mitgliedschaft gibt es ein Akkordeon. Der Inhalt wird erst beim Aufklappen geladen. Er zeigt je Posten

* **Gebucht:** den Zeitraum, für den Raten vorhanden sind,
* **Menge:** die gebuchte Menge,
* **Posten:** die Bezeichnung des Anteils.

Die Angabe „Gebucht“ ist zurzeit bei längeren Zeiträumen falsch (siehe
[Kapitel 10](10-bekannte-einschraenkungen.md)).

### Verwaiste Zuordnungen

Zeigt eine Zahlungsverknüpfung der Mitgliedschaft auf eine Zuwendung, die es nicht mehr gibt, erscheint eine gelbe
Warnung mit dem Knopf „Verwaiste Zuordnungen bereinigen“. Nach einer Rückfrage werden nur diese Verknüpfungen
gelöscht. Die Warnung bleibt bis zum „Neu laden“ stehen.

![Verwaiste Zuordnung](../img/reiter-verwaiste-zuordnung.jpg)

## Zahlungsplan anlegen

Eine neue Mitgliedschaft mit Zahlungsplan legt man im Formular von Membership Extras an. Mit dem Itemmanager als
Periodenquelle ([Kapitel 2](02-installation.md)) kommt die Ratenzahl aus der Periode des Preissets:

* „Ganzer Anteil“ 1080 € bei 12 Perioden: 12 Raten zu 90 €, erste Rate am Periodenstart.
* Anteil mit Periodenausnahme 6: 6 Raten zu 180 €.
* Wählt man Anteile mit verschiedenen Periodenzahlen zusammen, lehnt das Formular ab:
  „The selected set of price values belongs to different time intervals.“

![Vorschau der Raten](../img/verlaengern-vorschau.jpg)

![Meldung bei verschiedenen Periodenzahlen](../img/verlaengern-zwei-posten.jpg)

Nach dem Speichern haben die Vorlagepositionen des Zahlungsplans dieselben Posten wie die Raten.

## Solawi Verlängerung

Am Ende der Saison übernimmt man ein Mitglied in die nächste: Reiter „Anteil Übersicht“ → „Solawi Verlängerung“
(oder an der Mitgliedschaft „Renew periods“).

Das Formular zeigt je Mitgliedschaft die Posten der letzten Rate:

* Hat ein Anteil einen Nachfolger, ist der Nachfolger mit dem Preis der neuen Saison vorbelegt.
* Ohne Nachfolger ist der bisherige Anteil mit seinem aktuellen Preis vorbelegt.
* Anteile mit „Extend“ sind mit Menge 1 vorbelegt, alle anderen neuen Anteile mit 0.
* Neue Anteile sind farbig hinterlegt: rosa mit „Extend“, sonst grau. „Bidding Round“ zeigt darunter eine Zeile
  „Bieterrunde“.
* Anteile mit „Ignorieren“ oder „Novitiate“ werden nicht angeboten.
* Die Menge lässt sich ändern; Menge 2 verdoppelt den Betrag.
* Mit „Skip“ wird für eine Mitgliedschaft nichts angelegt.
* Alte und neue Anteile lassen sich nicht mischen; das Formular verlangt Anteile aus demselben Preisset.

Beim Speichern entsteht

* ein **neuer Zahlungsplan** mit den Raten der neuen Saison (z. B. 12 × 95 €) ab dem Periodenstart, im Abstand der
  Laufzeiteinheit ([Kapitel 3](03-einstellungen.md)): monatlich, vierteljährlich, jährlich oder wöchentlich; auch
  bei nur einer Rate. Eine Periodenausnahme verteilt die Raten gleichmäßig über Quartale oder Jahre: 1 × Jahr mit
  Ausnahme 4 ergibt 4 Raten im Abstand von drei Monaten,
* die Positionen aus den Nachfolger-Anteilen,
* eine um die Saison verlängerte Mitgliedschaft (Ende 31.12. des Folgejahres, Status „Current Renewed“).

Der alte Zahlungsplan und seine Raten bleiben unverändert. Mandat und Einzüge bleiben ebenfalls unverändert; den
Betrag des Mandats passt die Kasse von Hand an. Die neuen Raten erscheinen anschließend in der SEPA-Zuordnung.

Ein zweiter Aufruf bietet die übernächste Saison an. Verstorbene Mitglieder werden nicht angeboten.

Für die Verlängerung gibt es mehrere bekannte Einschränkungen: Periodenausnahme, zwei
Mitgliedschaften in einem Plan, Beginn der Mitgliedschaft, negative Menge. Bitte vor dem ersten Einsatz
[Kapitel 10](10-bekannte-einschraenkungen.md) lesen.
