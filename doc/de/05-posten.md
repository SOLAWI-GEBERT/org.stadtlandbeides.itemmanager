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
| Einzelpreis | Position, Betrag der Rate und Buchungen folgen. Der Planbetrag des Zahlungsplans folgt nur der letzten Rate |
| Menge | Gesamtbetrag = Menge × Einzelpreis; die Mitgliedschaft bleibt, wie sie ist |
| Menge 0 | Die Position bleibt mit Menge 0 stehen; die Mitgliedschaft bleibt |
| Bezeichnung | nur die Bezeichnung |

Bei deutscher Zahleneinstellung ist der Punkt das Tausenderzeichen: „83.3333“ wird als 833 333 gelesen. Richtig
ist „83,3333“.

### Bezahlte Raten

Die gebuchte Zahlung bleibt immer, wie sie ist. Der Status richtet sich nach dem neuen Betrag. Das gilt genauso für die
späteren Raten, die Pflege, „Posten aktualisieren“ und den Zukunftsscan:

| Neuer Betrag | Status der bezahlten Rate |
|---|---|
| größer als bezahlt | „Teilweise bezahlt“ (Partially paid) |
| kleiner als bezahlt | „Erstattung ausstehend“ (Pending refund) |
| so viel wie bezahlt | „Abgeschlossen“ (Completed) |

Eine offene oder an die Bank gegebene Rate („Ausstehend“, „In Bearbeitung“) behält ihren Status, eine stornierte bleibt
storniert. CiviCRM erlaubt bei „Teilweise bezahlt“ und „Erstattung ausstehend“ kein Stornieren der Zuwendung mehr.

### Auf künftige Zuwendungen anwenden

Mit dem Haken „Auf N künftige Zuwendungen anwenden“ gilt die Änderung auch für die späteren Raten mit demselben
Anteil. Das Formular nennt vorher die Anzahl N.

* Geändert werden auch bezahlte und an die Bank gegebene Raten. Für bezahlte gilt die Tabelle oben.
* Unverändert bleiben stornierte, fehlgeschlagene und erstattete Raten sowie stornierte Posten (Menge 0).
* Menge 0 setzt damit auch bezahlte spätere Raten auf 0. Zurück geht es genauso: in der ersten Rate wieder Menge 1
  eintragen und den Haken setzen; dann werden auch die stornierten Posten der späteren Raten wiederhergestellt.

Es werden nur Raten derselben Mitgliedschaft geändert. Wer die Raten vorher sehen und einzeln auswählen möchte,
nimmt den [Zukunftsscan](06-pflege.md#zukunftsscan).

## Stornieren

„Stornieren“ setzt die Menge der Position auf 0 und bucht den Betrag aus. War es die letzte aktive Position der
Mitgliedschaft, wird die Mitgliedschaft auf „Cancelled“ gesetzt; das Formular weist vorher darauf hin. Positionen
in stornierten Zuwendungen zählen nicht als aktiv. Dasselbe gilt für die Menge 0 im Formular „Posten bearbeiten“.

Der Status „Cancelled“ ist fest eingetragen und bleibt, auch wenn man danach eine neue Position hinzufügt. Setzt
man dagegen die stornierte letzte Position im Formular „Posten bearbeiten“ wieder auf Menge 1, gilt die
Mitgliedschaft wieder nach ihren Daten. Einen von Hand festgelegten Status ändert das Bearbeiten sonst nicht.
Soll nur der Anteil getauscht werden, deshalb zuerst den neuen Posten hinzufügen und dann den alten stornieren.

War die Rate bezahlt, steht sie nach dem Stornieren auf „Pending refund“ (Erstattung ausstehend).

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
