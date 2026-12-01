# Entscheidungen zum Datencheck

## Paket und Layout

- Eigenständiges CMS-Paket mit Pug und Sass. Installationsmuster und Gestaltung
  orientieren sich an `votemanager-application` und `votemanager-candidates`;
  keine Abhängigkeit von deren Funktionen, Daten, Branding oder Styles.
- Die Vorlagen des bisherigen Datenchecks geben die Ansichten vor. Die neue
  Oberfläche nutzt eine responsive Karte, gruppierte Auswahlfelder und auf
  breiten Bildschirmen eine zweispaltige Zusammenfassung. Die Bedienung benötigt
  kein JavaScript. Projektspezifische Bilder, Rechtstexte und Fristen werden
  nicht aus den alten Screenshots übernommen.
- Ein Mandanten-Command installiert SQL, Templates, Sass und die CMS-Seite.
  Standard-Updates erhalten Anpassungen. `--force` betrifft nur die Ansichten
  und SCSS. Es wird kein Setup der Schwesterpakete ausgeführt.

## Fachlicher Ablauf (abgestimmt)

1. Zugangscode aus dem Brief eingeben. „Ihre Daten“ zeigt den bisher
   gespeicherten Wirtschaftsschwerpunkt.
2. „Ja“ und „Unternehmen besteht nicht mehr“ führen direkt zur
   Zusammenfassung. „Nein“ führt zur Suche nach Code oder Bezeichnung. Ist
   keine Auswahl getroffen, folgt eine verpflichtende Freitextbeschreibung.
3. In der Zusammenfassung sind Vorname, Nachname, Funktion und E-Mail Pflicht,
   das Telefon ist optional.
4. Pro Unternehmen wird genau eine Rückmeldung gespeichert. Die ursprüngliche
   Zuordnung bleibt unverändert. Nach dem Absenden wird der erfolgreiche
   Eingang angezeigt, eine Bestätigungsmail wird nicht versandt.

## Daten und Zugriff

- Abgestimmte Tabellen: `vm_access_codes`, `vm_nace_codes`, `vm_company_data`
  und `vm_company_data_response`. Unternehmensschlüssel und Wirtschaftszweig-Codes
  sind Textschlüssel; Zugangscodes werden als Hash gespeichert. Die Antwort
  enthält die ursprüngliche Zuordnung zur Nachvollziehbarkeit und verwendet
  den Unternehmensschlüssel als Primärschlüssel. Auch paralleles Absenden
  erzeugt damit keine zweite Antwort und schreibt nicht in die Stammdaten.
- Pug rendert die Zustände; die serverseitige PHP-Ablaufsteuerung prüft die
  POST-Aktion, den Session-CSRF-Token, die Code-Zuordnung und die Eingaben.
  Der Status ist je Mandant getrennt und wird bei Abschluss verworfen.
  Tabellenzugriffe laufen gebunden über die Mandantenverbindung, nicht über
  eine öffentliche DS-Freigabe.
- `check_access` ist eine registrierte Pug-Funktion und die Austauschstelle für
  die produktive Prüfung. Der Platzhalter akzeptiert im explizit aktivierten
  Testmodus einen Code nur bei Endziffer `1`, vollständiger Übereinstimmung
  des Hashs und einem markierten Testunternehmen. Standardmäßig gibt er
  keinen Datensatz frei. Das Paket generiert oder versendet keine Codes.

## Integrationstest

Der Test benötigt den Composer-Autoloader einer CMS-Installation und eine
**leere, ausschließlich für Tests bestimmte** MariaDB-Datenbank namens `dc_test`
mit dem lokalen Benutzer `dc_test`. Er legt dort Tabellen an und befüllt sie mit
fiktiven Daten; eine nicht leere Datenbank wird abgewiesen. Das Passwort wird
über `DC_TEST_DB_PASSWORD` bereitgestellt.

```bash
php tests/integration.php /pfad/zur/cms-installation/vendor/autoload.php 3306
```
