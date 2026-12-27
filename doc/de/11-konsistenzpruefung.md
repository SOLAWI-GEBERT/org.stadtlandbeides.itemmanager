# 11 Konsistenzprüfung

Die Konsistenzprüfung zeigt auf einer Seite, wo Mitgliedschaften, Zuwendungen, SEPA-Daten und die Daten von
Membership Extras nicht zusammenpassen. **Sie zeigt nur an und ändert nichts.** Für die Reparatur gibt es die
vorhandenen Werkzeuge (Pflege, SEPA-Zuordnung, CiviSEPA-Übersicht); die Seite verlinkt das jeweils passende.

Aufruf: Administration → CiviMember → **Itemmanager Konsistenzprüfung** (`civicrm/items/consistency`).
Nötiges Recht: „CiviCRM verwalten“ (`administer CiviCRM`).

## Übersicht

Die Seite führt alle Prüfungen sofort aus und zeigt je Prüfung die Zahl der Funde. Die Prüfungen sind in vier
Bereiche geordnet. Jede Prüfung trägt eine Stufe:

| Stufe | Bedeutung |
|---|---|
| Prüfen | Die Daten widersprechen sich. Das sollte geklärt werden. |
| Hinweis | Die Form ist auffällig, kann aber gewollt sein. Zahlen einmal ansehen und im Blick behalten. |

Ein Klick auf die Fundzahl öffnet die Einzelansicht mit den ersten 200 Datensätzen und einem Link zum Kontakt.

## Die Prüfungen

### Mitgliedschaften

| Prüfung | Stufe | Was gefunden wird |
|---|---|---|
| Zahlungszuordnung ohne Zuwendung | Prüfen | Mitgliedschaft ist mit einer gelöschten Zuwendung verknüpft. Reparatur: Pflege, „Verwaiste Zuordnungen“. |
| Zahlungszuordnung ohne Mitgliedschaft | Prüfen | Zuwendung ist mit einer gelöschten Mitgliedschaft verknüpft. |
| Status Neu oder Aktuell nach dem Enddatum | Prüfen | Mitgliedschaft ist beendet, der Status zeigt sie als laufend. |
| Zwei laufende Mitgliedschaften derselben Art mit überlappendem Zeitraum | Prüfen | zum Beispiel nach doppelter Verlängerung. |
| Status Wartend nach dem Startdatum | Hinweis | Mitgliedschaft läuft seit über 30 Tagen und ist noch „Pending“. |
| Laufende Mitgliedschaft ohne verknüpfte Zuwendung | Hinweis | es gibt keine Rate zu dieser Mitgliedschaft. |
| Laufende Mitgliedschaft mit festgesetztem Status | Hinweis | Status ist überschrieben; CiviCRM schaltet ihn am Ende nicht um. |

### Zuwendungen

| Prüfung | Stufe | Was gefunden wird |
|---|---|---|
| Zuwendung lange nach Fälligkeit noch „In Bearbeitung“ | Prüfen | über 60 Tage fällig, nie als erhalten gebucht. |
| Zuwendung ohne Posten | Prüfen | Reiter, Pflege und Verlängerung überspringen sie. |
| Betrag der Zuwendung weicht von der Summe ihrer Posten ab | Prüfen | mehr als ein Cent Unterschied. Reparatur: Pflege. |
| Zuwendung lange nach Fälligkeit noch offen | Hinweis | über 60 Tage fällig und noch „Pending“. |
| Buchungen eines Postens ergeben nicht seinen Betrag | Hinweis | mehr als ein Cent Unterschied zwischen dem Posten (mit Steuer) und der Summe seiner Buchungszeilen, auch wenn Buchungszeilen ganz fehlen. Betrifft nur die Buchhaltung in CiviCRM, nicht den Betrag der Zuwendung. Stornierte, fehlgeschlagene und erstattete Zuwendungen zählen nicht. |
| Offener Dauerauftrag ohne offene Zuwendung | Hinweis | Ratenplan steht offen, alle Raten sind erledigt oder es gibt keine. Ohne SEPA-Mandate. |

### SEPA (nur mit CiviSEPA)

| Prüfung | Stufe | Was gefunden wird |
|---|---|---|
| SEPA-Gruppe geschlossen, Zuwendungen nie als erhalten gebucht | Prüfen | Einzug über 30 Tage her, „Zahlung erhalten“ fehlt. |
| SEPA-Gruppe nach dem Einzugsdatum noch offen | Prüfen | Gruppe wurde nie geschlossen, also nie an die Bank gegeben. |
| SEPA-Gruppe mit einem Status, den CiviSEPA nicht verwendet | Prüfen | zum Beispiel „Data Entry“. Die Gruppe erscheint in der Übersicht nicht. |
| Gruppenstatus doppelt vorhanden | Prüfen | derselbe Statusname steht zweimal in der Optionsliste. |
| Offene SEPA-Zuwendung mit anderem Betrag als ihr Mandat | Prüfen | Rate wurde geändert, der Einzug nicht. |
| Dauerauftrag noch offen, obwohl das Mandat beendet ist | Hinweis | Mandat COMPLETE oder INVALID. |
| Einmalmandat nie eingezogen | Hinweis | Status OOFF, Fälligkeit über 30 Tage her. |

### Verbindung zu Membership Extras (nur mit Membership Extras)

| Prüfung | Stufe | Was gefunden wird |
|---|---|---|
| Abo-Position ohne Ratenplan oder Posten | Prüfen | Verweis ins Leere. |
| Abo-Positionen: falscher Vorgabewert für „entfernt“ | Prüfen | Spalte `is_removed` hat nicht die Vorgabe 0; ausstehende Upgrades ausführen. |
| Offener Ratenplan ohne Abo-Positionen | Hinweis | Membership Extras kann diesen Plan nicht bearbeiten. Der Itemmanager arbeitet trotzdem damit. |
| Offener Ratenplan ohne Zahlungsprozessor | Hinweis | weder Prozessor noch SEPA-Mandat. Der Itemmanager arbeitet trotzdem damit. |

## Grenzen

- Die Fristen (60 Tage für Zuwendungen, 30 Tage für SEPA-Gruppen und Mitgliedschaften) sind fest.
- Kontakte im Papierkorb werden mitgezählt.
- Testdaten (`is_test`) werden nicht geprüft.
- Die Prüfung liest nur. Sie stößt keine Reparatur an und schreibt kein Protokoll.

## Technik

Die Prüfungen stehen in `CRM/Itemmanager/Util/ConsistencyCheck.php`. Jede Prüfung besteht aus einer Zählabfrage
und einer Listenabfrage über denselben `FROM`-Teil. Eine neue Prüfung ist ein weiterer Eintrag in `checks()`.
Tests: `tests/itemmanager/16-konsistenzcheck.spec.js` im Testprojekt.
