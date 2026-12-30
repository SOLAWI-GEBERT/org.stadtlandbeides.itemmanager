# 2 Installation und Rechte

[Zurück zum Inhalt](README.md)

## Voraussetzungen

| Komponente | Hinweis |
|---|---|
| CiviCRM | ab 6.21; die Tests laufen mit CiviCRM 6.21 auf Joomla 6 |
| PHP | 8.3 bis 8.5; die Tests laufen mit PHP 8.5 |
| Membership Extras (`uk.co.compucorp.membershipextras`) | Pflicht, legt die Zahlungspläne an |
| CiviSEPA (`org.project60.sepa`) | Pflicht, liefert Mandate und Einzüge |
| FormBuilder (`org.civicrm.afform`), SearchKit (`org.civicrm.search_kit`) | Pflicht, gehören zu CiviCRM |

Membership Extras und CiviSEPA müssen vor dem Itemmanager installiert sein.

## Installieren

1. Die Erweiterung in das Erweiterungsverzeichnis von CiviCRM legen:

   ```bash
   cd <Erweiterungsverzeichnis>
   git clone https://github.com/SOLAWI-GEBERT/org.stadtlandbeides.itemmanager.git
   ```

   `dev` ist der Entwicklungsstand, `main` enthält die Veröffentlichungen.
2. Unter Administration → Systemeinstellungen → Erweiterungen „Itemmanager“ installieren.

## Was die Installation verändert

* Zwei eigene Tabellen: `civicrm_itemmanager_periods` und `civicrm_itemmanager_settings`.
* **Eine Kern-Tabelle wird geändert:** In `civicrm_line_item` bekommen `unit_price`, `line_total` und
  `tax_amount` vier statt zwei Nachkommastellen (`DECIMAL(20,4)`). Nur so lässt sich ein Jahrespreis geteilt durch
  zwölf ohne Verlust speichern. Nach einem Update des CiviCRM-Kerns sollte man prüfen, ob die Spalten noch vier
  Stellen haben.
* Eine gespeicherte Suche „Line_Items“ mit zwei Anzeigen und zwei FormBuilder-Formularen für die Postenliste an
  der Zuwendung.
* Der Reiter „Anteil Übersicht“ am Kontakt.
* Vier Einträge im Menü Administration → CiviMember.

## Menü

| Eintrag | Seite | Kapitel |
|---|---|---|
| Itemmanager Pflege | Abweichungen bei allen Mitgliedern finden und beheben | [6](06-pflege.md) |
| Itemmanager SEPA-Zuordnung | Einzüge und Raten aller Mitglieder verknüpfen | [7](07-sepa-zuordnung.md) |
| Itemmanager Einstellungen | Perioden und Nachfolger | [3](03-einstellungen.md) |
| Itemmanager Optionen | Schalter und KI-Zugang | [3](03-einstellungen.md) |

Weitere Aufrufe:

* Reiter „Anteil Übersicht“ am Kontakt mit den Knöpfen „Solawi Verlängerung“, „Posten aktualisieren“,
  „SEPA-Zahlungen verknüpfen“ und „Neu laden“.
* In der Zuwendungsliste eines Kontakts die Aktion „Scan Future Items“ (Zukunftsscan).
* An der Mitgliedschaft der Link „Renew periods“ (Verlängern).
* In der Ansicht einer Zuwendung „Bearbeiten“ und „Stornieren“ an jedem Posten.

## Rechte

| Seite | Nötiges Recht |
|---|---|
| Einstellungen, Synchronisieren, Optionen | CiviCRM verwalten |
| Pflege (Seite und Anwenden) | CiviCRM verwalten |
| SEPA-Zuordnung für alle Mitglieder, KI-Assistent | CiviCRM verwalten; zum Buchen zusätzlich „Zuwendungen bearbeiten“ |
| Reiter „Anteil Übersicht“, Verlängern, „Posten aktualisieren“, Zukunftsscan | Zugriff auf CiviCRM |
| SEPA-Zuordnung eines Kontakts | lesen: Zugriff auf CiviContribute; buchen: „Zuwendungen bearbeiten“ und der Kontakt muss bearbeitbar sein |
| Posten bearbeiten und stornieren | Mitgliedschaften bearbeiten |

Die Erweiterung meldet außerdem die Rechte „Itemmanager: add line item“, „edit line item“ und „cancel line item“
an. Sie werden bisher nirgends geprüft (siehe [Kapitel 10](10-bekannte-einschraenkungen.md)).

## Einstellung in Membership Extras

Membership Extras nimmt die Ratenzahl aus den Perioden des Itemmanagers, wenn in den Zahlungsplan-Einstellungen
von Membership Extras „Use Itemmanager for Payment Plan Automation ?“ eingeschaltet ist
(`use_itemmanager_as_period_source`, Vorgabe aus). Ohne diesen Schalter rechnet Membership Extras mit seinen
eigenen Zahlungsplänen.

## Übersetzung

Die Oberfläche ist deutsch übersetzt (`l10n/de_DE`). Die SEPA-Zuordnung für alle Mitglieder und der
KI-Assistent sind bisher nur englisch.
