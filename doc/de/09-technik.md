# 9 Technik

[Zurück zum Inhalt](README.md)

## Aufbau

| Ort | Inhalt |
|---|---|
| `itemmanager.php` | Hooks: Rechte, Menü, Reiter am Kontakt, Aktionen an Zuwendung und Mitgliedschaft, Posten im Zuwendungsformular |
| `CRM/Itemmanager/Form` | Formulare: Einstellungen, Optionen, Verlängern, Posten bearbeiten/stornieren, Rahmen der SEPA-Zuordnung |
| `CRM/Itemmanager/Page` | Seiten und ihre Datenendpunkte („Stub“) |
| `CRM/Itemmanager/Service` | `LineItemChange` (der einzige Weg, einen bestehenden Posten zu ändern: Posten, Zuwendung, Status, Buchung, Planbetrag; legt auch fehlende Posten des Zukunftsscans an), `LineItemCancel` (Posten stornieren, mit der letzten aktiven Position auch die Mitgliedschaft), `TargetValues` (Sollwerte einer Rate), `SepaLink` (Zuordnung rechnen und buchen), `SepaAssistant` (KI-Assistent) |
| `CRM/Itemmanager/Logic` | Verlängern: `RenewalPaymentPlanBase`, `RenewalInstallmentPlan`; Einheit der Perioden: `CRM/Itemmanager/PeriodType.php` |
| `CRM/Itemmanager/Util.php`, `Util/LineItemEditor.php` | Hilfsfunktionen, Buchungslogik der Posten |
| `Civi/`, `schema/` | API-4-Entitäten und Tabellenbeschreibung |
| `templates/`, `js/`, `css/` | Smarty-Vorlagen, Skripte, Stile |
| `settings/` | Einstellungen `itemmanager_*` |
| `managed/`, `ang/` | Gespeicherte Suche „Line_Items“ und zwei FormBuilder-Formulare |
| `sql/` | Upgrade-Schritte 4000 bis 4500 |
| `l10n/` | Übersetzung `de_DE` |
| `tests/phpunit` | PHPUnit-Suiten |

Gerüst: civix 24.09.1, `AutomaticUpgrader`. Klassen `CRM_…` nach PSR-0 ab dem Wurzelverzeichnis, `Civi\…` nach
PSR-4 unter `Civi/`.

## Tabellen

### `civicrm_itemmanager_periods` (API 4 `ItemmanagerPeriods`)

| Feld | Bedeutung |
|---|---|
| `price_set_id` | Preisset; beim Löschen des Preissets wird die Zeile mitgelöscht |
| `periods` | Anzahl der Perioden |
| `period_type` | Laufzeiteinheit: 0 Tag, 1 Woche, 2 Monat, 3 Jahr, 4 Quartal (`CRM_Itemmanager_PeriodType`) |
| `period_start_on` | Starttag (Tag und Monat zählen) |
| `hide` | auf der Einstellungsseite ausblenden |
| `reverse` | Jahrespreis nicht teilen |
| `itemmanager_period_successor_id` | Periode der nächsten Saison |

### `civicrm_itemmanager_settings` (API 4 `ItemmanagerSettings`)

| Feld | Bedeutung |
|---|---|
| `price_field_value_id` | Preisfeldwert; beim Löschen wird die Zeile mitgelöscht |
| `itemmanager_periods_id` | zugehörige Periode |
| `itemmanager_successor_id` | Nachfolger (Zeile dieser Tabelle) |
| `ignore`, `extend`, `novitiate`, `bidding` | Schalter, siehe [Kapitel 3](03-einstellungen.md) |
| `enable_period_exception`, `exception_periods` | Periodenausnahme |

### Geänderte Kern-Tabelle

`civicrm_line_item.unit_price`, `.line_total`, `.tax_amount`: `DECIMAL(20,4)` (Schritt `upgrade_4500`, auch bei
der Neuinstallation). NULL, Vorgabe und Kommentar bleiben wie im Kern.

## Einstellungen

| Name | Vorgabe | Bedeutung |
|---|---|---|
| `itemmanager_filter_open_payments`, `itemmanager_filter_past_payments` | 1 | Vorbelegung der Filter der SEPA-Zuordnung |
| `itemmanager_show_hiden_periods` | 0 | ausgeblendete Perioden anzeigen |
| `itemmanager_ai_api_key` | leer | Schlüssel des KI-Dienstes |
| `itemmanager_ai_base_url` | `https://api.deepseek.com` | Adresse des Dienstes |
| `itemmanager_ai_model` | `deepseek-chat` | Modell |
| `line_item_number` | 10 | Zahl der Zusatzzeilen im Zuwendungsformular |

Quelle: `settings/Itemmanager.setting.php`.

## Routen

| Pfad | Klasse | Recht laut Menü | Zweck |
|---|---|---|---|
| `civicrm/admin/setting/itemmanager` | `Form_ItemmanagerSetting` | administer CiviCRM | Einstellungen |
| `civicrm/admin/setting/itemmanagerstub` | `Page_ItemmanagerSettingStub` | administer CiviCRM | Inhalt eines Preissets |
| `civicrm/admin/setting/itemmanagersync` | `Page_SyncStub` | administer CiviCRM | Synchronisieren |
| `civicrm/admin/setting/itemmanageroptions` | `Form_ItemmanagerOptions` | administer CiviCRM | Optionen |
| `civicrm/items/tab` | `Page_Dashboard` | access CiviCRM | Reiter „Anteil Übersicht“ |
| `civicrm/items/tabstub` | `Page_DashboardStub` | access CiviCRM | Inhalt einer Mitgliedschaft, Bereinigen |
| `civicrm/items/renewperiods` | `Form_RenewItemperiods` | access CiviCRM + edit contributions | Verlängern |
| `civicrm/items/update` | `Page_UpdateItems` | access CiviCRM + edit contributions | „Posten aktualisieren“ |
| `civicrm/items/updatestub` | `Page_UpdateItemsStub` | access CiviCRM + edit contributions | Analyse und Anwenden dazu |
| `civicrm/items/maintenance` | `Page_ItemMaintenance` | administer CiviCRM | Pflege |
| `civicrm/items/maintenancestub` | `Page_ItemMaintenanceStub` | administer CiviCRM | Analyse und Anwenden dazu |
| `civicrm/items/futurescan` | `Page_FutureContributionScan` | access CiviCRM + edit contributions | Zukunftsscan |
| `civicrm/items/futurescanstub` | `Page_FutureContributionScanStub` | access CiviCRM + edit contributions | Analyse und Anwenden dazu |
| `civicrm/items/linksepawrapper` | `Form_LinkSepaWrapper` | access CiviContribute | SEPA-Zuordnung eines Kontakts |
| `civicrm/sepastub` | `Page_LinkSepaPaymentsStub` | access CiviContribute | Abschnitt je Finanzart (GET), Aktionen (POST) |
| `civicrm/items/sepalinkall` | `Page_SepaLinkAll` | administer CiviCRM | SEPA-Zuordnung für alle |
| `civicrm/items/sepalinkallstub` | `Page_SepaLinkAllStub` | administer CiviCRM | Analyse und Aktionen dazu |
| `civicrm/items/sepaassistantstub` | `Page_SepaAssistantStub` | administer CiviCRM | KI-Assistent (`chat`, `apply`) |
| `civicrm/lineitem/edit`, `civicrm/lineitem/cancel` | `Form_LineItemEdit`, `Form_LineItemCancel` | edit memberships | Posten bearbeiten, stornieren |

Zusätzlich zum Menü prüft der Code (`CRM_Itemmanager_Access`):

- **Ansehen** (Reiter, SEPA-Zuordnung): Der Kontakt muss für den Benutzer sichtbar sein.
- **Ändern** (Verlängern, „Posten aktualisieren“, Zukunftsscan, Bereinigen, Pflege, SEPA): „edit contributions“ und
  das Recht, den Kontakt zu bearbeiten. Ohne dieses Recht fehlen die Knöpfe.
- **Aufruf**: Alle ändernden Endpunkte nehmen nur POST-Aufrufe der eigenen Skripte an (Kennung
  `X-Requested-With`, die fremde Seiten nicht setzen können). Das gilt auch für Synchronisieren und Bereinigen.
- **Umfang**: „Posten aktualisieren“ und Zukunftsscan ändern nur Posten des Kontakts, dessen Seite offen ist.

## Dienst `CRM_Itemmanager_Service_SepaLink`

Ein Objekt je Kontakt und Finanzart. Wichtige Methoden:

| Methode | Zweck |
|---|---|
| `getOverview(nurOffen, nurVergangen, von, bis)` | Zeilen je Periode: Raten links, verknüpfte bzw. freie Einzüge derselben Periode rechts, offene Beträge |
| `linkRow(Periode)`, `unlinkRow(Periode)`, `linkAll(exactOnly, von, bis)`, `unlinkAll(von, bis)` | verknüpfen und lösen |
| `crossLink(Raten, Einzüge)` | Kreuzverknüpfung 1:n oder n:1 |
| `preview(Raten, Einzüge)` | rechnet die Zahlungen einer Kreuzverknüpfung, ohne zu buchen |
| `getSummary(von, bis)`, `getFigures(von, bis)` | Kennzahlen für die Seite „alle Mitglieder“ bzw. Zahlen ohne Namen für den Assistenten |

Gebucht wird mit `Payment.create`. Die `trxn_id` der Zahlung hat das Format
`SDD@<Mandat>#finance#<fid>#contribution#<Einzug>#rate#<Rate>`; das ältere Format ohne `#rate#` wird weiter
gelesen. Verknüpfen und Lösen über mehrere Raten läuft ohne gemeinsame Datenbank-Transaktion.

## Dienst `CRM_Itemmanager_Service_SepaAssistant`

`chat(Verlauf, Nachricht)` führt die Werkzeug-Schleife: POST an `<Adresse>/chat/completions` mit Modell,
`temperature` 0 und den drei Werkzeugen `list_contacts`, `get_contact`, `propose_link`; höchstens acht Runden.
Die Antwort des Modells wird unverändert in den Verlauf zurückgegeben (wichtig für Modelle mit
`reasoning_content`). Ergebnis: Antworttext, geprüfte Vorschläge, Fehler.

## Posten an der Zuwendung

Die Postenliste in der Ansicht einer Zuwendung kommt aus der gespeicherten Suche „Line_Items“ (zwei Anzeigen,
mit und ohne Steuer) und den FormBuilder-Formularen `afLineItems` und `afLineItemsTax`.

## Tests

* **PHPUnit:** `tests/phpunit/suites` (`settings`, `dashboard`, `lineitemedit`, `maintenance`, `migration`,
  `renewperiods`, `sanity`, `unit`, `util`). Sie brauchen eine CiviCRM-Testumgebung mit Membership Extras und CiviSEPA.
* **Ende-zu-Ende:** Playwright-Suite im Repository
  [csa_e2e](https://github.com/SOLAWI-GEBERT/csa_e2e) (Ordner `tests/itemmanager`, Stufen 01 bis 14). Sie
  bedient die Oberfläche in Joomla und prüft nach jedem Schritt die Daten. Für den KI-Assistenten antwortet dort
  ein nachgebauter Dienst nach Drehbuch. Bekannte Fehler sind als erwartete Fehlschläge markiert und in
  [Kapitel 10](10-bekannte-einschraenkungen.md) aufgeführt.

## Entwicklung

Entwickelt wird auf `dev`; `main` enthält die Veröffentlichungen. Nach Änderungen an Texten die Übersetzung
(`l10n/de_DE/LC_MESSAGES/itemmanager.po`) ergänzen und die `.mo`-Datei neu erzeugen.
