# 10 Bekannte Einschränkungen

[Zurück zum Inhalt](README.md)

Stand: Version 4.5.0 (`dev`), Dezember 2026. Jeder Punkt ist durch einen automatischen Test belegt, der zurzeit
als erwarteter Fehlschlag läuft. In Klammern steht die Nummer des Testfalls bzw. des Hinweises aus dem Testplan
im Repository [csa_e2e](https://github.com/SOLAWI-GEBERT/csa_e2e).

Die Spalte „Umgang“ sagt, wie man bis zur Behebung damit arbeitet.

## Posten bearbeiten

| Einschränkung | Umgang |
|---|---|
| „Auf künftige Zuwendungen anwenden“ ist nicht auf das Mitglied begrenzt: Es ändert die offenen Raten **aller** Mitglieder mit demselben Anteil (H1, E6) | Haken nur setzen, wenn die angezeigte Anzahl zu den Raten dieses Mitglieds passt. Sonst die Raten einzeln ändern |
| Stornieren der letzten aktiven Position kündigt die Mitgliedschaft bei Zahlungsplänen von Membership Extras nicht, weil die Vorlagepositionen des Plans mitzählen (H22, E4) | Mitgliedschaft von Hand beenden |
| Finanzart einer Rate mit nur einer Position auf eine Finanzart mit Steuer ändern bricht mit einem Fehler ab; Position und Rate sind dann schon gespeichert, die Buchung nicht (H39, E10) | Finanzart nicht über dieses Formular wechseln |
| Nach einer Mengenänderung wird die Laufzeit der Mitgliedschaft nicht angepasst (H4) | bei Bedarf von Hand |

## Pflege, Zukunftsscan, „Posten aktualisieren“

| Einschränkung | Umgang |
|---|---|
| Kein Statusfilter: Auch bezahlte, an die Bank gegebene und stornierte Raten werden als Fund angeboten und beim Anwenden geändert (H2; P-3, D-5, K-2) | Mit „Ab Datum“ die abgerechneten Monate ausschließen; bezahlte Raten nicht anhaken |
| Bei einer bezahlten Rate wird dabei auch die Zahlungsbuchung auf den neuen Betrag umgeschrieben (H3, P-9) | wie oben |
| Die Vorlagepositionen des Zahlungsplans in Membership Extras folgen einer Preisänderung nicht (H8; P-10, K-4b) | ohne Wirkung auf die Raten; die Anzeige im Reiter „Zahlungsplan“ von Membership Extras zeigt den alten Preis |
| Steueranzeige in der Analyse: Ohne Steuer an der Finanzart zeigt die Spalte „Steuer“ einen Wert mit 1 %; angewendet wird 0 (H7; P-8, UI-3) | Anzeige ignorieren |
| Hat eine Position nach einer früheren Bearbeitung mehrere Buchungszeilen, setzt der Preisabgleich jede davon auf den vollen Betrag (H23, P-11) | Buchungen solcher Raten prüfen |
| Datum angleichen mit Starttag 29 bis 31: Die Februar-Rate rutscht in den März (H9, D-6) | Starttag 1 bis 28 wählen |
| Zusammensetzung „stornieren“: Der Betrag der Rate wird nicht neu berechnet (Positionen 95 €, Rate 100 €) (H27, Z-3) | Rate danach ansehen und Betrag berichtigen |
| Zusammensetzung bei einem Fehler in der frühesten Rate: Der Test dazu (Z-4) ist noch als bekannt markiert; die Vergleichsgrundlage wurde bereits umgebaut (H6) | Ergebnis vor dem Anwenden prüfen |
| Gelöschter Preisfeldwert: Die Analyse schlägt „Preis 0 €“ vor (H29, U-7) | Fund nicht anwenden; Preisfeldwerte deaktivieren statt löschen |
| Mit Steuer an der Finanzart meldet der Zukunftsscan Positionen, deren Steuer oder Summe abweicht, ändert beim Anwenden aber nur bei abweichendem Einzelpreis. Solche Funde erscheinen bei jedem Lauf wieder; die Pflege meldet sie gar nicht (H38; RU-0, RU-T, RU-Ws, RU-Zs) | wiederkehrende Funde dieser Art sind kein Bedienfehler |
| Die Pflege prüft auch Kontakte im Papierkorb (H30) | Funde solcher Kontakte nicht anhaken |
| Fehlende Raten werden gemeldet, aber nicht angelegt (4.7) | Rate von Hand anlegen |

## Einstellungen

| Einschränkung | Umgang |
|---|---|
| Eine durch „Synchronisieren“ neu angelegte Periode ist ausgeblendet, und an ihren Anteilen sind Ignorieren, Extend, Novitiate und Exception gesetzt (A-1b) | Option „Zeigt die ausgeblendeten Perioden“ einschalten, Periode einstellen, Haken entfernen |
| Leeres Startdatum wird beim Speichern still auf heute gesetzt (A-5) | Startdatum immer ausfüllen |
| Das Speichern prüft die übergebenen Zeilen nicht: Unvollständig übertragene Formulardaten setzen Nachfolger und Schalter auf 0 (H32, A-10) | nach dem Speichern die Nachfolger kontrollieren |
| Die Option „Empfangsdatum … beibehalten“ wird nirgends gelesen; das Datum der Rate bleibt immer | – |

## Verlängern

| Einschränkung | Umgang |
|---|---|
| Jahreszahler (1 Periode): Die neue Rate hängt am alten Zahlungsplan, dessen Betrag wird überschrieben; die Rate hat den Preis einer Periode (H15, V-2) | Jahreszahler nach dem Verlängern prüfen und berichtigen |
| Periodenausnahme: Der Betrag kommt aus der Ausnahme, die Ratenzahl aus der Periode, z. B. 12 statt 6 Raten zu 190 € (H35, V-9) | Anteile mit Ausnahme nicht über „Solawi Verlängerung“ verlängern oder die überzähligen Raten löschen |
| Zwei Mitgliedschaften in einem Plan (z. B. Halber Anteil und Förderbeitrag): Das Formular bietet je Mitgliedschaft alle Positionen an; es entstehen zwei Pläne mit doppelten Beiträgen (H33, V-17) | bei der zweiten Mitgliedschaft „Skip“ wählen bzw. die Mengen der fremden Positionen auf 0 setzen |
| Der Beginn der Mitgliedschaft wird auf den Beginn der neuen Saison gesetzt statt beim Beitrittsdatum zu bleiben (H17, V-13) | Beginn von Hand berichtigen, falls er gebraucht wird |
| Der neue Plan hat keine Vorlagepositionen in Membership Extras, und die Mitgliedschaft zeigt weiter auf den alten Plan (H17, V-11) | ohne Wirkung auf die Raten |
| Negative Menge wird angenommen und bucht einen Plan mit negativen Raten (V-7b) | keine negativen Mengen eingeben |
| War die Position in der letzten Rate storniert, ist Menge 0 vorbelegt; die Mitgliedschaft würde ohne Hinweis übersprungen (V-15) | Mengen vor dem Speichern prüfen |
| Raten sind immer monatlich; Perioden mit Einheit Jahr oder Woche werden nicht richtig umgesetzt (H16) | Einheit „Monat“ verwenden |
| Direkter Aufruf des Formulars ohne Fenster verliert den Kontakt | über den Reiter öffnen |

## Reiter „Anteil Übersicht“

| Einschränkung | Umgang |
|---|---|
| „Gebucht“ zeigt bei einem vollen Jahr „Apr to Sep“ statt „Jan to Dec“ und über den Jahreswechsel den falschen Anfang: Die Monate werden als Text sortiert (H14; DB-2, DB-3) | Zeitraum an den Zuwendungen ablesen |
| Nach „Verwaiste Zuordnungen bereinigen“ bleibt die Warnung bis zum Neuladen stehen (H36) | „Neu laden“ |

## Rechte und Sicherheit

| Einschränkung | Umgang |
|---|---|
| Die Datenendpunkte von Pflege, Zukunftsscan und „Posten aktualisieren“ prüfen kein Formular-Token; ein Aufruf von einer fremden Seite im Namen eines angemeldeten Benutzers wird ausgeführt (H21, S-3) | Verwaltung nur in einem eigenen Browserfenster, danach abmelden |
| Der Endpunkt des Zukunftsscans ändert Daten mit dem Recht „Zugriff auf CiviCRM“ (H10, S-1) | „Zugriff auf CiviCRM“ nur an vertrauenswürdige Benutzer vergeben |
| Die eigenen Rechte „add / edit / cancel line item“ werden nicht geprüft; es gilt „Mitgliedschaften bearbeiten“ | – |
| Die alte Route `civicrm/items/repaircontribution` ist für Administratoren noch erreichbar und legt bei jedem Aufruf einen neuen Zahlungsplan an (H11) | nicht aufrufen |

## Geld und Rundung

| Einschränkung | Umgang |
|---|---|
| Positionen haben vier Nachkommastellen, Zuwendungen zwei: 12 × 83,33 € = 999,96 € statt 1000 € | Jahrespreise wählen, die durch die Periodenzahl teilbar sind |
| Die vier Nachkommastellen ändern eine Kern-Tabelle; ein Update des Kerns könnte sie zurücksetzen | nach Kern-Updates prüfen |
| Eingabe „83.3333“ bei deutscher Zahleneinstellung wird als 833 333 gelesen (Verhalten des Kerns) | Komma verwenden |

## SEPA-Zuordnung und KI-Assistent

Hier gibt es zurzeit keine bekannten Fehler. Zu beachten:

* Verknüpfen und Lösen über mehrere Raten läuft ohne gemeinsame Transaktion; schlägt eine Rate fehl, bleiben die
  anderen gebucht. Der Fehler wird je Rate gemeldet.
* Die Seite „SEPA-Zuordnung für alle Mitglieder“ und der Assistent sind noch nicht ins Deutsche übersetzt.
* Der Assistent wurde gegen den echten Dienst nur mit wenigen Fällen probiert. Jeden Vorschlag vor dem
  Bestätigen ansehen.
