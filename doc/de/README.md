# Itemmanager – Handbuch

Der Itemmanager verwaltet die Posten (Positionen, englisch „Line Items“) von Mitgliedschaften mit Zahlungsplan.
Er ist für Solawis gebaut: Die Preisfeldwerte eines Preissets sind die Anteile, die ein Mitglied für eine Saison
bucht, und Preise und Anteile ändern sich jedes Jahr.

Stand: Version 4.5.0 (Branch `dev`), geprüft mit CiviCRM 6.21 auf Joomla 6.

## Inhalt

| Kapitel | Thema | Für wen |
|---|---|---|
| [1 Konzept und Begriffe](01-konzept.md) | Wie Anteile, Raten, Mitgliedschaft und SEPA zusammenhängen | alle |
| [2 Installation und Rechte](02-installation.md) | Voraussetzungen, Einrichten, Menü, Rechte | Administration |
| [3 Einstellungen](03-einstellungen.md) | Perioden, Nachfolger, Synchronisieren, Optionen | Administration |
| [4 Reiter „Anteil Übersicht“ und Verlängern](04-reiter-und-verlaengern.md) | Übersicht am Kontakt, neue Saison anlegen | Mitgliederverwaltung |
| [5 Posten bearbeiten](05-posten.md) | Posten einer Rate ändern, stornieren, hinzufügen | Mitgliederverwaltung |
| [6 Pflege und Reparatur](06-pflege.md) | Pflege für alle, Zukunftsscan, „Posten aktualisieren“ | Kasse, Administration |
| [7 SEPA-Zuordnung](07-sepa-zuordnung.md) | Einzüge mit Raten verknüpfen, einzeln und für alle | Kasse |
| [8 KI-Assistent](08-ki-assistent.md) | Vorschläge für die SEPA-Zuordnung, Datenschutz | Kasse, Administration |
| [9 Technik](09-technik.md) | Routen, Tabellen, Dienste, Tests | Entwicklung |
| [10 Bekannte Einschränkungen](10-bekannte-einschraenkungen.md) | Was noch nicht richtig arbeitet | alle |
| [11 Konsistenzprüfung](11-konsistenzpruefung.md) | Widersprüche in Mitgliedschaften, Zuwendungen, SEPA und Membership Extras anzeigen | Kasse, Administration |

## Die Funktionen im Überblick

| Aufgabe | Werkzeug | Aufruf |
|---|---|---|
| Saison einrichten | Itemmanager Einstellungen | Administration → CiviMember → Itemmanager Einstellungen |
| Mitglied in die neue Saison übernehmen | Solawi Verlängerung | Kontakt → Reiter „Anteil Übersicht“ |
| Anteil eines Mitglieds mitten im Jahr ändern | Posten bearbeiten, „auf künftige anwenden“ | Zuwendung → Posten → Bearbeiten |
| Preis eines Anteils hat sich geändert | Itemmanager Pflege, „Preise abgleichen“ | Administration → CiviMember → Itemmanager Pflege |
| Raten liegen am falschen Tag | Itemmanager Pflege, „Datum angleichen“ | wie oben |
| Raten eines Mitglieds prüfen | Zukunftsscan oder „Posten aktualisieren“ | Zuwendungsliste bzw. Reiter „Anteil Übersicht“ |
| Einzüge als Zahlung auf die Raten buchen | SEPA-Zuordnung | Reiter „Anteil Übersicht“ oder Administration → CiviMember → Itemmanager SEPA-Zuordnung |
| Unklare Einzüge zuordnen lassen | KI-Assistent | auf der Seite SEPA-Zuordnung für alle Mitglieder |
| Daten auf Widersprüche prüfen (nur Anzeige) | Konsistenzprüfung | Administration → CiviMember → Itemmanager Konsistenzprüfung |

Die Bilder stammen aus den automatischen Testläufen und zeigen erfundene Kontakte.
