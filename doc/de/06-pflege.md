# 6 Pflege und Reparatur

[Zurück zum Inhalt](README.md)

Drei Seiten prüfen Raten gegen die Einstellungen und beheben Abweichungen. Sie arbeiten gleich: Schalter wählen,
Analyse starten, Funde ansehen, anhaken, anwenden.

| Seite | Umfang | Aufruf | Recht |
|---|---|---|---|
| **Itemmanager Pflege** | alle Kontakte mit Mitgliedschaft | Administration → CiviMember → Itemmanager Pflege | CiviCRM verwalten |
| **Posten aktualisieren** | ein Kontakt | Reiter „Anteil Übersicht“ → „Posten aktualisieren“ | Zugriff auf CiviCRM |
| **Zukunftsscan** | ein Kontakt, Raten ab der gewählten Zuwendung, nur deren Preisset | Zuwendungsliste → Aktion „Scan Future Items“ | Zugriff auf CiviCRM |

## Die Prüfungen

| Schalter | Findet | Ändert beim Anwenden |
|---|---|---|
| **Preise abgleichen** | Einzelpreis, Gesamtbetrag oder Steuer der Position weicht vom Soll ab (Jahrespreis / Perioden, mit Ausnahme und „Umkehren“; im Zukunftsscan: Preis der Ausgangsrate). Posten, deren Preisfeldwert gelöscht ist, werden nicht gemeldet | Einzelpreis, Gesamtbetrag und Steuer der Position, die Buchungen, den Betrag der Rate und den Planbetrag des Zahlungsplans (Summe der Positionen mit Steuer, auf zwei Stellen) |
| **Datum angleichen** | Tag der Rate weicht vom Tag des Periodenstarts ab | Datum der Rate; der Monat bleibt (beginnt die Periode am 29.–31., gilt in kürzeren Monaten der letzte Tag), die Uhrzeit wird 0:00 |
| **Verwaiste Zuordnungen bereinigen** | Zahlungsverknüpfungen auf gelöschte Zuwendungen; fehlende Raten im Plan | löscht die verwaiste Verknüpfung. Angehakte fehlende Raten werden angelegt |
| **Zusammensetzung prüfen** (nur Zukunftsscan) | fehlende, stornierte und überzählige Positionen sowie abweichende Menge gegenüber der Vorlage | legt die Position an bzw. stellt sie wieder her, storniert die überzählige, setzt die Menge |
| ohne Schalter, immer | Bezeichnung der Position weicht vom Preisfeldwert ab (Zukunftsscan: von der Ausgangsrate) | Bezeichnung |

Alle drei Seiten lassen stornierte, fehlgeschlagene und erstattete Raten aus.

Gesamtbetrag und Steuer gelten als richtig, wenn sie weniger als einen Cent abweichen (15,83 statt 15,8333). Der
Einzelpreis wird auf vier Stellen verglichen. Der Steuersatz kommt von der Finanzart des Postens; sie wird nie geändert.

„Ab Datum“ begrenzt die Prüfung auf Raten ab diesem Tag. Die Pflege schlägt heute vor einem Jahr vor.

## Itemmanager Pflege

1. „Ab Datum“ und die Schalter wählen. Kontakte mit bestimmten Schlagwörtern lassen sich ausschließen
   („Tags ausschließen“).
2. Analyse starten. Die Kontakte werden in Stapeln zu zehn geprüft, ein Balken zeigt den Fortschritt.
3. Die Statistik nennt die betroffenen Kontakte und Posten und die Zahl der Funde je Art.

![Pflege: Statistik und Funde](../img/pflege-tags.jpg)

4. Die Tabelle „Zu aktualisierende Posten gefunden“ zeigt je Fund Datum, Kontakt, Schlagwörter, Mitgliedschaft,
   Posten, Menge und in Rot die Änderung („95.0000 change to 100.0000“).

![Pflege: Preisfunde verschiedener Mitglieder](../img/pflege-fund-preis.jpg)

![Pflege: alle offenen Raten eines Mitglieds nach einer Preisänderung](../img/pflege-funde-liste.jpg)

5. Die Funde anhaken, die geändert werden sollen, und „Posten aktualisieren“ drücken. Es werden nur angehakte
   Funde geändert. Der Server rechnet dabei neu; hat sich seit der Analyse etwas geändert, gilt der aktuelle
   Stand.
   Große Auswahlen werden in Blöcken zu 50 Posten gespeichert, ein Balken zeigt den Stand. Bricht die Verbindung ab,
   nennt die Meldung die Zahl der fertigen Posten. Fertige Zeilen sind ausgegraut, der Rest bleibt angehakt; ein
   weiterer Klick macht damit weiter.
6. Eine Meldung nennt die Zahl der geänderten Posten und der Fehler. Ein Posten mit Fehler bleibt unverändert und
   angehakt, die übrigen werden gespeichert.

![Pflege: Ergebnis des Anwendens](../img/pflege-ergebnis.jpg)

Ein zweiter Lauf direkt danach findet nichts mehr.

Datumsfunde sehen so aus:

![Pflege: Datum angleichen](../img/pflege-datum.jpg)

Laufzeit im Test: 76 Kontakte in 36 Sekunden, also etwa eine halbe Sekunde je Kontakt. Eine Analyse mit rund
1000 Funden und das Anwenden von rund 720 Posten dauern je ein bis zwei Minuten.

### Beispiel: Preis eines Anteils ändert sich

1. Im Preisset den Jahrespreis ändern, z. B. „Ganzer Anteil 2027“ von 1140 € auf 1200 €. Die Raten ändern sich
   dadurch noch nicht.
2. Pflege öffnen, „Ab Datum“ auf den ersten Monat setzen, ab dem der neue Preis gelten soll, nur „Preise
   abgleichen“ wählen.
3. Analyse starten, Funde prüfen, anhaken, anwenden.
4. Die Raten ab diesem Monat haben 100 €, der Planbetrag ebenfalls. Mitglieder mit anderen Anteilen bleiben
   unverändert.
5. Den Betrag der SEPA-Mandate passt die Kasse von Hand an.

**Wichtig:** Die Pflege bietet auch bezahlte Raten zum Ändern an. Mit „Ab Datum“ die bereits abgerechneten
Monate ausschließen, wenn sie so bleiben sollen. Eine bezahlte Rate mit neuem Betrag gilt danach als „Teilweise bezahlt“
oder „Erstattung ausstehend“ ([Kapitel 5](05-posten.md#bezahlte-raten)).

## Posten aktualisieren

Dieselbe Seite und dieselbe Logik wie die Pflege, begrenzt auf einen Kontakt. Sie öffnet sich als Fenster aus dem
Reiter „Anteil Übersicht“. Es gibt keine Schlagwort-Auswahl und keine Spalten für Kontakt und Schlagwörter.

![Posten aktualisieren](../img/posten-aktualisieren.jpg)

![Posten aktualisieren mit Fund](../img/posten-aktualisieren-datum.jpg)

![Posten aktualisieren nach dem Anwenden](../img/posten-aktualisieren-ergebnis.jpg)

Fremde Posten lassen sich über diese Seite nicht ändern; ohne Kontakt wird der Aufruf abgewiesen.

## Zukunftsscan

Der Zukunftsscan prüft die Raten eines Kontakts ab der Zuwendung, aus der man ihn aufruft, und nur für deren
Preisset. Er kennt zusätzlich „Zusammensetzung prüfen“.

„Vergleichen mit“ legt die Vorlage fest:

| Vorlage | Bedeutung |
|---|---|
| **Rate vom …** (vorbelegt) | die Rate, aus der man den Scan aufruft. Preis, Menge und Bezeichnung ihrer Posten werden für die späteren Raten vorgeschlagen, auch wenn sie vom Preisset abweichen |
| **Preisset** | Preis und Bezeichnung aus dem Preisset. Setzt Sondervereinbarungen zurück |

### Beispiel: Sondervereinbarung mit einem Mitglied

1. In der ersten Rate, für die sie gilt, den Posten bearbeiten (Preis, Menge, Bezeichnung) und speichern.
2. Aus dieser Rate „Scan Future Items“ aufrufen, die Vorlage „Rate vom …“ stehen lassen, Analyse starten.
3. Die späteren Raten anhaken und „Posten aktualisieren“ drücken. Frühere Raten bleiben unverändert.

Die Finanzart wird nicht übertragen. Pflege und „Posten aktualisieren“ vergleichen immer mit dem Preisset und
melden Raten mit Sondervereinbarung deshalb weiter als Fund: dort nicht anhaken.

### Zusammensetzung

![Zukunftsscan: Schalter](../img/zukunftsscan-preis.jpg)

Die Zusammensetzung vergleicht jede Rate mit der Ausgangsrate derselben Mitgliedschaft und desselben Preissets,
ohne Ausgangsrate mit der frühesten Rate ab dem Datum:

| Fund | Bedeutung | Anwenden |
|---|---|---|
| Missing items | Ein Anteil fehlt in einer Rate oder ist dort storniert | stellt die Position wieder her bzw. legt sie wie in der Vorlage an und bucht sie |
| Extra items | Ein Anteil kommt nur in dieser Rate vor | storniert die Position (Menge 0) |
| Qty mismatches | Die Menge weicht ab | setzt die Menge; ist „Preise abgleichen“ an, auch den Preis der Ausgangsrate |

![Zukunftsscan: Zusammensetzung](../img/zukunftsscan-zusammensetzung.jpg)

Wird durch das Stornieren einer überzähligen Position die letzte aktive Position einer Mitgliedschaft storniert, wird die Mitgliedschaft
„Cancelled“.

Den Zukunftsscan ruft man aus einer Rate der Saison auf, die man prüfen will. Diese Rate muss stimmen, denn sie ist die Vorlage. So bleibt die Prüfung auf diese
Saison begrenzt.

## Fehlende Raten

Wird eine Rate gelöscht, entsteht eine Lücke im Plan. Pflege und Zukunftsscan melden sie mit dem Schalter
„Verwaiste Zuordnungen bereinigen“ anhand der Ratenzahl des Zahlungsplans. Stornierte Raten gelten nicht als
Lücke, und nach dem Ende einer Mitgliedschaft wird nichts gemeldet.

Mit dem Häkchen „Anlegen“ und dem Knopf zum Anwenden entsteht die Rate im selben Zahlungsplan neu, mit dem Status
„Ausstehend“. Vorlage ist die nächstgelegene, nicht stornierte Rate des Plans: Posten, Menge und Preis werden übernommen,
auch wenn sie vom Preisset abweichen. Die Ergebnisliste zeigt diese Werte vorher an. Im Zukunftsscan gilt für spätere
Raten die Ausgangsrate als Vorlage, solange „Vergleichen mit“ nicht auf das Preisset gestellt ist.

Nicht kopiert werden Zahlungen und SEPA-Zuordnungen; die Lastschrift ordnet man wie gewohnt von Hand zu. Sind alle Raten
eines Plans gelöscht, fehlt die Vorlage, und die Lücke wird nicht erkannt.

## Regeln, an die sich die Werkzeuge halten

* Geändert werden nur angehakte Funde. Andere Mitglieder und andere Raten bleiben unverändert.
* Mandate und SEPA-Zuwendungen werden nie geändert.
* Nach dem Anwenden gilt je Position Gesamtbetrag = Menge × Einzelpreis und je Rate Betrag = Summe der Positionen.
* Der Planbetrag des Zahlungsplans ist der Betrag seiner letzten nicht stornierten Rate. Wer nur frühere Raten ändert,
  ändert ihn nicht. Ein Dauerauftrag mit SEPA-Mandat bleibt unverändert.
* Bei bezahlten Raten bleibt die Zahlung, der Status folgt dem Betrag ([Kapitel 5](05-posten.md#bezahlte-raten)).
* Buchungen werden nicht überschrieben; gebucht wird nur der Unterschied.
* Die Mitgliedschaft (Status, Beginn, Ende) bleibt unverändert, außer beim Stornieren der letzten Position.
