# 3 Einstellungen

[Zurück zum Inhalt](README.md)

## Itemmanager Einstellungen

Administration → CiviMember → Itemmanager Einstellungen. Nötig: „CiviCRM verwalten“.

Die Seite zeigt je Preisset ein Akkordeon. Aufgeklappt stehen oben die Periode und darunter eine Zeile je
Preisfeldwert.

![Einstellungen, alle Preissets](../img/einstellungen-uebersicht.jpg)

![Einstellungen eines Preissets](../img/einstellungen-preisset.jpg)

### Periode (einmal je Preisset)

| Feld | Bedeutung |
|---|---|
| Perioden | Anzahl der Raten einer Saison, z. B. 12 |
| Laufzeiteinheit | Zeitraum, für den eine Rate gilt: Tag, Woche, Monat, Quartal oder Jahr |
| Start On | Beginn der Saison. Es zählen nur Tag und Monat; der Tag bestimmt, an welchem Tag die Raten liegen |
| Ausblenden | Blendet das Preisset auf dieser Seite aus, z. B. alte Jahre. Wieder sichtbar über die Option „Zeigt die ausgeblendeten Perioden“ |
| Umkehren | Der Jahrespreis wird nicht durch die Perioden geteilt |
| Nachfolger | Die Periode der nächsten Saison |

Perioden und Laufzeiteinheit gehören zusammen. Der Preis wird durch die Perioden geteilt:

| Einstellung | Raten | Beispiel 1200 € ab 1. April |
|---|---|---|
| 12 × Monat | jeden Monat eine | 12 × 100 €, 1. April bis 31. März |
| 4 × Quartal | alle drei Monate eine | 4 × 300 € am 1. April, 1. Juli, 1. Oktober, 1. Januar |
| 1 × Jahr | eine für das ganze Jahr | 1 × 1200 €, 1. April bis 31. März |
| 1 × Quartal | eine für ein einzelnes Quartal | 1 × 1200 €, 1. April bis 30. Juni |
| 1 × Monat | eine für einen einzelnen Monat | 1 × 1200 €, 1. April bis 30. April |

Neben dem Namen des Preissets steht, welcher Zeitraum eingestellt ist, z. B. „(1 × Monat, 1. April – 30. April)“.
Um diesen Zeitraum wird die Mitgliedschaft beim Verlängern verlängert. Ein gelbes Warndreieck erscheint, wenn ein
Preisset nur eine Rate für weniger als ein Quartal hat, sein Mitgliedschaftstyp aber ein Jahr läuft. Meist ist
dann der Preis für ein Jahr oder ein Quartal gemeint, und die Laufzeiteinheit gehört umgestellt. Bestehende Raten
ändern sich durch das Umstellen nicht.

Im Formular von Membership Extras muss der Zahlungsrhythmus passen: „4 × Quartal“ lässt sich vierteljährlich oder
jährlich zahlen, „1 × Jahr“ nur jährlich; das Formular bietet nur passende Rhythmen an. Tage und Wochen kennt
Membership Extras nicht; Raten in Wochen entstehen nur beim Verlängern.

### Preisfeldwert (eine Zeile je Anteil)

| Spalte | Bedeutung |
|---|---|
| Item Name, Aktiv am, Abgelaufen am, Aktiv | Angaben aus dem Preisset, nur zur Anzeige |
| Ignorieren | Der Anteil wird beim Verlängern nicht angeboten |
| Extend | Der Anteil wird beim Verlängern mit Menge 1 vorbelegt, auch wenn das Mitglied ihn bisher nicht hatte |
| Novitiate | Anteil nur für neue Mitglieder; wird beim Verlängern nicht angeboten |
| Bidding Round | Kennzeichnet einen Anteil aus der Bieterrunde |
| Exception | Schaltet die Periodenausnahme ein |
| Exception Periods | Eigene Periodenzahl für diesen Anteil, z. B. 6 statt 12 |
| Successor | Der Anteil der nächsten Saison, in den dieser Anteil beim Verlängern übergeht |

Gespeichert wird mit „Absenden“. Es werden nur aufgeklappte Preissets gespeichert; zugeklappte bleiben, wie sie
sind. Ein leeres Feld „Exception Periods“ wird als 0 gespeichert.

### Synchronisieren

„Synchronisieren“ gleicht die Einstellungen mit den Preissets ab: Für jedes neue Preisset entsteht eine Periode,
für jeden neuen Preisfeldwert eine Zeile. Nach dem Anlegen oder Ändern eines Preissets drückt man den Knopf
einmal.

Löscht man ein Preisset, verschwinden seine Periode und seine Zeilen von selbst.

Eine neu angelegte Periode steht auf „1 × Jahr“, wenn das Preisset einen Mitgliedschaftstyp mit einem Jahr
Laufzeit hat, sonst auf „1 × Monat“.

Hinweis: Eine neu angelegte Periode ist zunächst ausgeblendet und hat alle Schalter gesetzt. Man schaltet in den
Optionen „Zeigt die ausgeblendeten Perioden“ ein, stellt die Periode richtig ein und nimmt den Haken bei
„Ausblenden“ heraus (siehe [Kapitel 10](10-bekannte-einschraenkungen.md)).

### Eine neue Saison einrichten

1. Neues Preisset anlegen, z. B. „Ernteanteile 2028“, mit den Jahrespreisen.
2. „Synchronisieren“.
3. Periode des neuen Preissets einstellen: Perioden, Laufzeiteinheit, Start On.
4. Im Preisset der laufenden Saison an der Periode den „Nachfolger“ wählen und bei jedem Anteil den „Successor“.
5. Neue Anteile, die alle bekommen sollen, mit „Extend“ kennzeichnen.
6. „Absenden“.

Eine Kette 2026 → 2027 → 2028 ist möglich. Das Verlängern geht immer eine Stufe weiter.

## Itemmanager Optionen

Administration → CiviMember → Itemmanager Optionen.

![Optionen](../img/optionen.jpg)

| Option | Vorgabe | Wirkung |
|---|---|---|
| Nur offene Zahlungen | Ja | Vorbelegung des Filters „offen“ in der SEPA-Zuordnung eines Kontakts |
| Nur vergangene Zahlungen | Ja | Vorbelegung des Filters „vergangen“ in der SEPA-Zuordnung eines Kontakts |
| Zeigt die ausgeblendeten Perioden in den Einstellungen an | Nein | Ausgeblendete Preissets erscheinen wieder in den Einstellungen |
| AI assistant: API key | leer | Schlüssel des KI-Dienstes. Ohne Schlüssel ist der Assistent aus. Der gespeicherte Schlüssel wird nie angezeigt: Feld leer lassen behält ihn, ein einzelnes Minuszeichen löscht ihn |
| AI assistant: address of the service | `https://api.deepseek.com` | Adresse des Dienstes ohne `/chat/completions` |
| AI assistant: model | `deepseek-chat` | Name des Modells |

Mehr zum Assistenten in [Kapitel 8](08-ki-assistent.md).

## Anzahl der Zusatzzeilen

Im Formular „Zuwendung bearbeiten“ lassen sich Posten hinzufügen. Wie viele leere Zeilen angeboten werden, steht
in der Einstellung `line_item_number` („Maximum additional line items“, Vorgabe 10). Sie ist nicht im
Optionsformular, sondern über die Einstellungen von CiviContribute bzw. die API erreichbar.
