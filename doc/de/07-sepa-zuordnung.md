# 7 SEPA-Zuordnung

[Zurück zum Inhalt](README.md)

Die SEPA-Zuordnung bucht Einzüge von CiviSEPA als Zahlung auf die Raten. Sie ist freiwillig
([Kapitel 1](01-konzept.md)). Es gibt sie für einen Kontakt und für alle Mitglieder; beide rechnen mit demselben
Dienst und kommen zum selben Ergebnis.

## Grundregeln

* Zusammengeführt werden Raten und Einzüge desselben Kontakts, derselben Finanzart und desselben Monats.
* Verknüpfbar sind nur Einzüge, bei denen Geld geflossen ist. Fehlgeschlagene, stornierte und noch ausstehende
  Einzüge werden nicht angeboten.
* Verteilt wird **älteste zuerst**. Jede Zahlung beträgt höchstens den offenen Betrag der Rate und höchstens den
  Rest des Einzugs. Eine Überzahlung entsteht nicht.
* Reicht der Einzug nicht, wird die Rate „Partially paid“.
* Das Datum der Zahlung ist das Datum des Einzugs. Das Datum der Rate bleibt.
* Die Zahlung trägt eine Kennung `SDD@<Mandat>#finance#<Finanzart>#contribution#<Einzug>#rate#<Rate>`. Daran
  erkennt der Itemmanager seine Verknüpfungen wieder.
* „Lösen“ entfernt nur Zahlungen, die über diese Zuordnung entstanden sind. Die Raten sind danach wieder offen
  und lassen sich erneut verknüpfen.
* Nach dem Verknüpfen sind Einzug und Rate beide bezahlt. Das ist so gewollt.

## Zuordnung für einen Kontakt

Reiter „Anteil Übersicht“ → „SEPA-Zahlungen verknüpfen“. Lesen: Zugriff auf CiviContribute. Buchen: „Zuwendungen
bearbeiten“, und der Kontakt muss bearbeitbar sein.

Je Finanzart gibt es einen Abschnitt. Links stehen die Raten („Zuwendung Posten“), rechts die Einzüge desselben
Monats („SEPA Bezahlungen“).

![SEPA-Zuordnung eines Kontakts](../img/sepa-einzel.jpg)

Zwei Filter stehen oben; ihre Vorbelegung kommt aus den Optionen ([Kapitel 3](03-einstellungen.md)):

* **Filter open payments** (offen): zeigt nur Raten, die noch nicht bezahlt sind. Eine bezahlte Rate verschwindet samt ihrem Einzug.
* **Filter past contributions** (vergangen): blendet künftige Raten aus.

### Eine Rate mit einem Einzug verknüpfen

Der Schalter am Einzug verknüpft ihn mit der Rate der Zeile. Die Rate wird „Abgeschlossen“ und gelb hervorgehoben,
eine Meldung nennt die Zahl der Zahlungen. Derselbe Schalter löst die Verknüpfung wieder.

![Eine Rate verknüpft](../img/sepa-einzel-verknuepft.jpg)

### Alle auf einmal

Der Schalter in der Kopfzeile verknüpft alle sichtbaren Monate des Abschnitts und löst sie auch wieder.

![Alle Monate verknüpft](../img/sepa-einzel-gruppe.jpg)

### Kreuzverknüpfung („Cross Link“)

Wenn Einzug und Rate nicht im selben Monat liegen oder nicht eins zu eins passen: links Raten und rechts Einzüge
ankreuzen, dann „Cross Link“.

* **Ein Einzug für mehrere Raten:** z. B. ein Quartalseinzug über 270 € für drei Raten zu 90 €.
* **Mehrere Einzüge für eine Rate:** z. B. 50 € und 40 € für eine Rate zu 90 €.

Bei Quartals- und Jahresraten stehen alle Einzüge des Zeitraums neben der Rate, gerechnet ab dem Monat der Rate:
Zu einer Jahresrate vom 1. April gehören die Einzüge von April bis März. Beginnt in dieser Zeit eine weitere Rate,
gehören die Einzüge ab dort zu ihr.

![Kreuzverknüpfung: ein Einzug über 270 € für drei Raten](../img/sepa-einzel-kreuz.jpg)

Mehrere Einzüge zugleich auf mehrere Raten sind nicht möglich; man verknüpft in zwei Schritten.

![Filter „offen“ nach dem Verknüpfen](../img/sepa-einzel-filter.jpg)

Schlägt eine Buchung fehl, erscheint eine Fehlermeldung statt der Erfolgsmeldung. Bei mehreren Raten wird jede
für sich gebucht; ein Fehler bei einer Rate wird für diese Rate gemeldet.

## Zuordnung für alle Mitglieder

Administration → CiviMember → Itemmanager SEPA-Zuordnung. Nötig: „CiviCRM verwalten“, zum Buchen zusätzlich
„Zuwendungen bearbeiten“. Die Seite ist bisher englisch.

### Analyse

1. **Financial type** wählen.
2. **Months from … to** wählen. Vorbelegt ist Januar des laufenden Jahres bis zum laufenden Monat.
3. Bei Bedarf Schlagwörter ausschließen („Tags ausschließen“).
4. „Start analysis“. Geprüft werden alle Kontakte, die im Zeitraum Raten oder Einzüge dieser Finanzart haben,
   in Stapeln zu zehn. Kontakte im Papierkorb zählen nicht.

Das Ergebnis ist eine Zeile je Kontakt mit Zustand und fünf Kennzahlen (Anzahl · Betrag):

| Spalte | Bedeutung |
|---|---|
| Linkable (exact) | Monate, in denen Einzug und offene Rate genau passen |
| Amount differs | Monate mit Einzug und offener Rate, deren Beträge nicht übereinstimmen |
| Open without SEPA | offene Raten ohne Einzug |
| SEPA without instalment | Einzüge ohne offene Rate im selben Monat |
| Linked | bereits verknüpft |

| Zustand | Bedeutung |
|---|---|
| Linkable | Es gibt nur genau passende Monate. Kann ohne Ansehen verknüpft werden |
| Review | Ein Betrag weicht ab oder es gibt Geld ohne offene Rate. Bitte in den Details ansehen |
| Open without SEPA | Offene Raten, aber kein Einzug |
| Done | Alles verknüpft |

![Ergebnis der Analyse](../img/sepa-alle-chip.jpg)

Über der Liste stehen Schaltflächen je Zustand mit der Anzahl; ein Klick filtert die Liste. Dazu gibt es eine
Namenssuche und eine Summenzeile. Ausgeblendete Kontakte verlieren ihre Auswahl.

![Filter nach Zustand und Namenssuche](../img/sepa-alle-tags.jpg)

### Verknüpfen

1. Kontakte anhaken (oder alle sichtbaren über das Kästchen im Kopf).
2. **Only matching amounts** lassen, wenn nur genau passende Monate gebucht werden sollen. Das ist die Vorgabe.
   Ohne den Haken werden auch abweichende Beträge gebucht, als Teilzahlung und ohne Überzahlung.
3. „Link selected“.

Gebucht wird nur für angehakte, sichtbare Kontakte und nur im gewählten Zeitraum. Die Zeilen aktualisieren sich.

![Nach dem Verknüpfen](../img/sepa-alle-verknuepft.jpg)

![Abweichender Betrag: Zustand „Review“](../img/sepa-alle-abweichend.jpg)

### Details

„Details“ klappt unter der Zeile die Zuordnung dieses Kontakts für den Zeitraum auf, mit denselben Schaltern wie
oben beschrieben. Was man dort bucht, aktualisiert die Zeile.

![Details eines Kontakts](../img/sepa-alle-details.jpg)

### Lösen

„Unlink selected“ entfernt nach einer Rückfrage die Verknüpfungen der angehakten Kontakte im Zeitraum.

![Rückfrage beim Lösen](../img/sepa-alle-loesen.jpg)

### Grenzen

* Ein Aufruf bucht höchstens 25 Kontakte; die Seite teilt größere Mengen selbst in Stapel zu fünf.
* Aufrufe ohne die Seite (ohne XHR) werden abgewiesen.
