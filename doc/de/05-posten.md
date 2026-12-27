# 5 Posten bearbeiten

[Zurück zum Inhalt](README.md)

In der Ansicht einer Zuwendung zeigt der Itemmanager die Posten der Rate mit den Aktionen „Bearbeiten“ und
„Stornieren“. Nötig: „Mitgliedschaften bearbeiten“. Diese Funktionen stammen aus der Erweiterung „Line Item
Editor“ von JMA Consulting und sind hier eingebaut.

## Bearbeiten

Geändert werden können Bezeichnung, Finanzart, Menge und Einzelpreis. Gesamtbetrag und Steuer rechnet das
Formular mit vier Nachkommastellen.

| Änderung | Wirkung |
|---|---|
| Einzelpreis | Position, Betrag der Rate und Buchungen folgen. Der Planbetrag des Zahlungsplans bleibt |
| Menge | Gesamtbetrag = Menge × Einzelpreis; die Mitgliedschaft bleibt, wie sie ist |
| Menge 0 | Die Position bleibt mit Menge 0 stehen; die Mitgliedschaft bleibt |
| Bezeichnung | nur die Bezeichnung |

Bei deutscher Zahleneinstellung ist der Punkt das Tausenderzeichen: „83.3333“ wird als 833 333 gelesen. Richtig
ist „83,3333“.

Ändert man den Preis einer **bezahlten** Rate, setzt CiviCRM sie auf „Pending refund“ bzw. „Partially paid“ und
bucht den Unterschied. Das ist Verhalten des Kerns.

### Auf künftige Zuwendungen anwenden

Mit dem Haken „Auf N künftige Zuwendungen anwenden“ gilt die Änderung auch für die späteren Raten mit demselben
Anteil. Das Formular nennt vorher die Anzahl N.

* Geändert werden auch bezahlte und an die Bank gegebene Raten. Ihr Status und die gebuchte Zahlung bleiben.
* Unverändert bleiben stornierte, fehlgeschlagene und erstattete Raten sowie stornierte Posten (Menge 0).
* Menge 0 setzt damit auch bezahlte spätere Raten auf 0. Zurück geht es genauso: in der ersten Rate wieder Menge 1
  eintragen und den Haken setzen; dann werden auch die stornierten Posten der späteren Raten wiederhergestellt.

Es werden nur Raten derselben Mitgliedschaft geändert. Wer die Raten vorher sehen und einzeln auswählen möchte,
nimmt den [Zukunftsscan](06-pflege.md#zukunftsscan).

## Stornieren

„Stornieren“ setzt die Menge der Position auf 0 und bucht den Betrag aus. War es die letzte aktive Position der
Mitgliedschaft, wird die Mitgliedschaft auf „Cancelled“ gesetzt. Bei Zahlungsplänen von Membership Extras
geschieht das zurzeit nicht (siehe Kapitel 10).

## Hinzufügen

Im Formular „Zuwendung bearbeiten“ erscheinen unter den vorhandenen Posten leere Zusatzzeilen. Dort wählt man
einen weiteren Anteil des Preissets, z. B. „Förderbeitrag“. Die Rate und ihre Buchungen wachsen um den Betrag
(95 € + 60 € = 155 €).

Angeboten werden nur Anteile, die an der Rate noch nicht mit einer Menge gebucht sind. Die Zahl der Zusatzzeilen
steht in der Einstellung `line_item_number` ([Kapitel 3](03-einstellungen.md)).

## Was man danach prüfen sollte

Eine von Hand geänderte Rate weicht vom Preisset oder von den anderen Raten ab. Das ist manchmal gewollt. Die
Pflege und der Zukunftsscan melden solche Raten als Fund ([Kapitel 6](06-pflege.md)); wer dort alles anhakt und
anwendet, macht die Änderung wieder rückgängig.
