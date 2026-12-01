# votemanager-data-check

Eigenständiges tualo-CMS-Paket für den Online-Datencheck. Unternehmen können
den hinterlegten Wirtschaftsschwerpunkt bestätigen, eine Änderung melden oder
angeben, dass das Unternehmen nicht mehr besteht.

## Admin-Anleitung

### Installation

Voraussetzungen sind ein eingerichteter CMS-Mandant mit Pug und `tualo/sass`
(`./tm install-sql-scss --client=<MANDANT>` bei Bedarf). Der Pfad zum
Dart-Sass-Programm muss in der Serverkonfiguration als `scss.cmd` hinterlegt sein.

```bash
composer require tualo/votemanager-data-check
./tm votemanager-data-check --client=<MANDANT>
```

Das Setup legt die vier Fachtabellen an, importiert die Pug-Templates in
`ds_pug_templates` und `vm.data-check.scss` in `scss` und registriert die CMS-Seite
`/datencheck` mit dem Template `vm-data-check`. Es installiert keine Beispiel-,
Rechts- oder Stammdaten. Ein bereits anders belegter Standardpfad wird nicht
überschrieben. Domain und Veröffentlichungszeitraum werden wie bei anderen
CMS-Seiten im Mandanten gepflegt.

Ein erneutes Setup ergänzt fehlende Einträge. `--force` setzt die **Templates
und das Stylesheet** auf Paketstand zurück, einschließlich der Pug-Konfiguration.
Es überschreibt weder Stammdaten noch Antworten oder die bestehende CMS-Seite.
Eigene Anpassungen vorher sichern.

### Branding und Hinweise

Im Template `vm-data-check-config` werden Seitentitel und Überzeile
(`dcTitle`, `dcEyebrow`), Organisation und Logo (`dcOrganisation`, `dcLogoUrl`,
`dcLogoAlt`), FAQ (`dcFaqUrl`), Footerlinks (`dcFooterLinks`, Einträge mit `href`
und `label`) und der Hinweis beim Absenden (`dcContactNotice`) gepflegt.
Rechtliche Links und Hinweise (insbesondere Impressum und Datenschutz) vor
der Freigabe mit den zuständigen Stellen abstimmen und eintragen. Das Farbschema
steht in `vm.data-check.scss`. Das Formular verwendet jeweils den aktuellen
Seitenpfad; bei einer eigenen Rewrite-Regel muss `dcStylesheet` zur Sass-Route passen.

### Daten befüllen

| Tabelle | Felder und Zweck |
|---|---|
| `vm_nace_codes` | `code`, `label`: Wirtschaftszweig-Katalog; Codes als Text importieren, damit führende Nullen erhalten bleiben |
| `vm_company_data` | `id`, `nace_code`: Unternehmensschlüssel aus dem Quellsystem und bisheriger Wirtschaftszweig; `is_test` nur für fiktive Testdaten auf `1` setzen |
| `vm_access_codes` | `code_hash`, `company_id`: SHA-256 des vollständigen Briefcodes (32 Byte binär) und zugeordnetes Unternehmen; den Briefcode nicht im Klartext in der Datenbank speichern |
| `vm_company_data_response` | Eine Rückmeldung je Unternehmen: Entscheidung, bisheriger Code, ggf. vorgeschlagener Code oder Freitext, Kontaktdaten und Zeitstempel |

Erst den Katalog importieren, dann Unternehmen und anschließend die
Code-Zuordnungen. Code-Hash beim Import aus dem vollständigen, unveränderten
Briefcode erzeugen; bei der Eingabe werden nur äußere Leerzeichen entfernt.
Die Tabellen sind nicht als öffentliche Datasets registriert. Rückmeldungen
werden über einen berechtigten mandantenspezifischen Datenbankzugang ausgewertet.
Das Absenden verändert keine Unternehmensstammdaten und löst keine E-Mail aus.

### Testbetrieb und Freigabe

**Der mitgelieferte Briefcode-Prüfer ist nicht für den Produktivbetrieb
freigegeben.** `dcTestMode` ist standardmäßig `false`, der Platzhalter verweigert
dann jede Anmeldung. Für einen Test in einem separaten Testmandanten:

1. Einen fiktiven Wirtschaftszweig und ein fiktives Unternehmen mit `is_test = 1`
   anlegen.
2. Einen Testcode wählen, der auf `1` endet. Den Hash als
   `UNHEX(SHA2('<TESTCODE>', 256))` mit diesem Unternehmen in `vm_access_codes`
   verknüpfen.
3. Im Testmandanten `dcTestMode` in `vm-data-check-config` auf `true` setzen.
   Nur der **vollständig** hinterlegte Code für ein Testunternehmen wird akzeptiert.

Für den Produktivbetrieb die registrierte Pug-Funktion `check_access` in
[`src/Pug/CheckAccess.php`](src/Pug/CheckAccess.php) ersetzen. Ihr Vertrag:
bei gültigem Code den SHA-256-Hash der zugehörigen Tabellenzeile (hexadezimal),
sonst `null` zurückgeben. Die Ablaufsteuerung überprüft die Zuordnung vor jedem
Schritt erneut. Produktive Codeprüfung, Versand und Schutz vor Anmeldeversuchen
müssen vor Veröffentlichung nach den Vorgaben des Betreibers eingerichtet sein.

Entwicklungsentscheidungen: [dev-docs/entscheidungen.md](dev-docs/entscheidungen.md).
