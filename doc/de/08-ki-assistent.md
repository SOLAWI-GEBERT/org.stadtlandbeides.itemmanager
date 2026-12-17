# 8 KI-Assistent

[Zurück zum Inhalt](README.md)

Der Assistent ist ein freiwilliger Chat auf der Seite „SEPA-Zuordnung für alle Mitglieder“
([Kapitel 7](07-sepa-zuordnung.md)). Er schlägt Zuordnungen für die Fälle vor, die nicht von selbst passen:
Sammeleinzüge, Teilzahlungen, Einzüge im falschen Monat. Gebucht wird erst, wenn ein Mensch den Vorschlag
bestätigt. Die Oberfläche des Assistenten ist englisch.

## Einschalten

Administration → CiviMember → Itemmanager Optionen:

| Feld | Inhalt |
|---|---|
| AI assistant: API key | Schlüssel des Dienstes. Ohne Schlüssel ist der Assistent aus: kein Knopf, kein Aufruf |
| AI assistant: address of the service | Vorgabe `https://api.deepseek.com` |
| AI assistant: model | Vorgabe `deepseek-chat` |

Der Schlüssel wird nach dem Speichern nie wieder angezeigt. Feld leer lassen behält ihn, ein einzelnes
Minuszeichen (`-`) löscht ihn.

Der Dienst muss die Chat-Schnittstelle von DeepSeek sprechen (`/chat/completions` mit Werkzeugaufrufen). Die
Kosten trägt der Inhaber des Schlüssels.

## Datenschutz

| Was | Geht an den Dienst? |
|---|---|
| Nummern von Kontakten, Raten und Einzügen | ja |
| Datum, Betrag, offener Betrag, Zustand | ja |
| Namen | **nein** |
| IBAN, BIC, Mandatsreferenz | **nein** |
| API-Schlüssel | nur im Anmeldekopf an den Dienst selbst, nie in den Browser |
| Was man selbst in den Chat tippt | **ja, unverändert** |

Die KI nennt einen Kontakt nur mit seiner Nummer; die Seite setzt den Namen erst im Browser ein. Im Chat steht
deshalb der Hinweis, keine Namen zu tippen.

## Bedienen

1. Wie in Kapitel 7 Finanzart und Zeitraum wählen und die Analyse starten. Ohne Analyse gibt es keine Vorschläge.
2. „AI assistant“ öffnet den Chat.

![Chat des Assistenten](../img/ki-chat.jpg)

3. Kontakte in der Liste anhaken und „Propose links“ drücken, oder eine eigene Frage tippen und „Send“.
4. Die Antwort steht im Chat. Darunter erscheint die Liste „Proposals“ mit Kontakt, Rate, Einzug, Betrag und
   einer kurzen Begründung.

![Vorschläge](../img/ki-vorschlaege.jpg)

5. Vorschläge abwählen, die nicht gebucht werden sollen, dann „Link confirmed proposals“. Gebuchte Vorschläge
   werden grün und als „linked“ markiert, die Zeile des Kontakts aktualisiert sich. Abgewählte bleiben liegen.

![Gebuchte Vorschläge](../img/ki-gebucht.jpg)

6. „Discard proposals“ verwirft die Liste, „New conversation“ beginnt den Chat neu.

## Was der Assistent darf

Der Assistent hat genau drei Werkzeuge und keinen freien Zugriff auf die CiviCRM-API:

| Werkzeug | Wirkung |
|---|---|
| `list_contacts` | Nummern der analysierten Kontakte je Zustand |
| `get_contact` | Raten und Einzüge eines Kontakts im Zeitraum mit Datum, Betrag, offenem Betrag bzw. Rest |
| `propose_link` | meldet einen Vorschlag an. Der Server prüft ihn, gebucht wird nichts |

Regeln für Vorschläge:

* Ein Vorschlag gilt für einen Kontakt aus der Analyse und ist entweder ein Einzug für mehrere Raten oder mehrere
  Einzüge für eine Rate.
* Raten und Einzüge müssen zum Kontakt und zur Finanzart gehören. Fremde Raten, verbrauchte Einzüge und
  Vorschläge, die sich in einer Antwort überschneiden, weist der Server ab.
* Verteilt wird beim Buchen wie in Kapitel 7: älteste zuerst, keine Überzahlung.
* Je Frage arbeitet der Assistent höchstens acht Schritte. Je Aufruf werden höchstens zehn Vorschläge gebucht.
* Beim Buchen prüft der Server alles noch einmal. Nötig ist „Zuwendungen bearbeiten“.

## Störungen

Fehler stehen im Chat, gebucht wird dabei nichts:

| Meldung | Ursache |
|---|---|
| The AI service rejected the API key. | Schlüssel falsch oder gesperrt |
| The AI service could not be reached. | Adresse falsch oder Dienst nicht erreichbar |
| The balance of the AI service account is used up. | Guthaben beim Dienst verbraucht |
| The AI service answered with an error (…). | Dienst gestört; die Meldung nennt den Fehlercode |
| The assistant needed too many steps and was stopped. Please narrow the question. | mehr als acht Schritte; weniger Kontakte wählen oder genauer fragen |

![Fehlermeldungen im Chat](../img/ki-fehler.jpg)

## Geprüft

Die automatischen Tests laufen gegen einen nachgebauten Dienst und prüfen unter anderem, dass keine Namen, IBAN,
BIC, Mandatsreferenzen oder der Schlüssel in den Anfragen stehen. Gegen den echten Dienst von DeepSeek wurde mit
vier Fällen probiert (ein Einzug für zwei Monate, ein Quartalseinzug, zwei Einzüge für eine Rate, Teilzahlung);
alle vier wurden richtig vorgeschlagen und gebucht. Eine KI kann sich irren: Jeden Vorschlag vor dem Bestätigen
ansehen.
