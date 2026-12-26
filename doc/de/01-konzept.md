# 1 Konzept und Begriffe

[Zurück zum Inhalt](README.md)

## Begriffe

| Begriff | Bedeutung | In CiviCRM |
|---|---|---|
| Anteil, Posten | Was das Mitglied bucht, z. B. „Ganzer Anteil“, „Halber Anteil“, „Förderbeitrag“ | Preisfeldwert eines Preissets; an der Rate eine Position (`line_item`) |
| Preisset | Alle Anteile einer Saison mit ihrem **Jahrespreis** | `price_set`, z. B. „Ernteanteile 2027“ |
| Periode | Wie eine Saison in Raten zerlegt wird: Anzahl, Einheit, Starttag | Itemmanager-Tabelle `civicrm_itemmanager_periods`, eine Zeile je Preisset |
| Nachfolger | Der Anteil der nächsten Saison, in den ein Anteil beim Verlängern übergeht | Itemmanager-Tabelle `civicrm_itemmanager_settings` |
| Rate | Eine Zuwendung des Zahlungsplans, meist monatlich | `contribution` mit Status „Pending“, verbunden mit der Mitgliedschaft |
| Zahlungsplan | Alle Raten einer Saison | wiederkehrende Zuwendung von Membership Extras (`contribution_recur`) |
| Einzug | Eine SEPA-Lastschrift | Zuwendung von CiviSEPA an einem Mandat |

## Wie der Preis einer Rate entsteht

Der Preisfeldwert trägt den Jahrespreis. Der Betrag einer Rate ist

    Jahrespreis / Perioden

Beispiel: „Ganzer Anteil“ 1080 € bei 12 Perioden ergibt 12 Raten zu 90 €. Hat ein Anteil eine Periodenausnahme
(z. B. 6), gilt für ihn diese Zahl: 1080 € / 6 = 180 €. Ist an der Periode „Umkehren“ gesetzt oder die
Periodenzahl 0, wird nicht geteilt.

Beträge, die nicht aufgehen (1000 € / 12 = 83,3333 €), speichert der Itemmanager an der Position mit vier
Nachkommastellen. Die Zuwendung selbst hat zwei Stellen (83,33 €); zwölf Raten ergeben dann 999,96 €.

Die Raten liegen am Tag des Periodenstarts. Vom Startdatum der Periode zählen nur Tag und Monat.

## Betriebskonzept

Der Itemmanager geht von dieser Arbeitsweise aus:

1. **Raten dienen nur der Abrechnung.** Der Zahlungsplan von Membership Extras legt fest, was das Mitglied wann
   schuldet. Daraus entstehen Rechnungen und die Jahresabrechnung.
2. **SEPA-Mandate werden von Hand angelegt.** Sie haben in CiviSEPA eine eigene wiederkehrende Zuwendung und
   laufen unabhängig von den Raten. CiviSEPA liest die Raten nicht. Wer eine Rate ändert, ändert keinen Einzug;
   den Betrag des Mandats passt die Kasse selbst an.
3. **Verknüpfen ist freiwillig.** Mit der SEPA-Zuordnung wird ein Einzug als Zahlung auf eine Rate gebucht. Die
   Rate wird damit „Abgeschlossen“. Danach sind Einzug und Rate beide bezahlt. Das ist so gewollt.
4. **Verlängert wird von Hand.** Die automatische Verlängerung von Membership Extras wird nicht genutzt. Die neue
   Saison legt man mit „Solawi Verlängerung“ an.

## Was zusammenhängt

```
 Preisfeldwert (Jahrespreis) ── Itemmanager: Perioden, Ausnahme, Starttag ──► Sollpreis je Rate
        │
 Rate = Zuwendung (Pending) ── Positionen (je Anteil eine)
        │
        ▼
 Zahlungsplan (Membership Extras) ── Planbetrag, Anzahl Raten, Vorlagepositionen
 Mitgliedschaft (Status, Beginn, Ende) ◄── Zahlungsverknüpfung ──► Rate
 SEPA-Mandat ──► eigene wiederkehrende Zuwendung ──► Einzüge   (unabhängig von den Raten)
```

Ändert sich etwas an einer Stelle, müssen die anderen dazu passen. Dafür gibt es die Werkzeuge in
[Kapitel 6](06-pflege.md):

| Änderung | Folge | Werkzeug |
|---|---|---|
| Preis des Anteils im Preisset | offene Raten haben noch den alten Preis | Pflege, „Preise abgleichen“ |
| Bezeichnung des Anteils | Positionen heißen noch wie vorher | Pflege (immer dabei) |
| Starttag der Periode | Raten liegen am alten Tag | Pflege, „Datum angleichen“ |
| Position einer Rate storniert oder Menge geändert | Rate weicht von den anderen ab | Zukunftsscan, „Zusammensetzung prüfen“ |
| Rate gelöscht | Lücke im Plan | Pflege und Zukunftsscan melden sie und legen sie auf Wunsch neu an |

Ein Preis im Preisset ändert allein noch keine Rate. Erst das Anwenden in der Pflege schreibt den neuen Preis in
die Raten.
