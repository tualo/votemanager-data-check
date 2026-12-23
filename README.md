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

Das Setup legt die vier Fachtabellen an, installiert `pug-texts` und importiert
die Standardtexte. Es importiert die Pug-Templates in
`ds_pug_templates` und die Stylesheets aus `src/scss` in `scss` und registriert die CMS-Seite
`/datencheck` mit dem Template `vm-data-check`. Es installiert keine Beispiel-,
Rechts- oder Stammdaten. Ein bereits anders belegter Standardpfad wird nicht
überschrieben. Domain und Veröffentlichungszeitraum werden wie bei anderen
CMS-Seiten im Mandanten gepflegt.

Ein erneutes Setup ergänzt fehlende Einträge. `--force` setzt die **Templates
und Stylesheets** auf Paketstand zurück, einschließlich der Pug-Konfiguration.
Es überschreibt weder Stammdaten noch Antworten oder die bestehende CMS-Seite.
Eigene Anpassungen vorher sichern.

### Texte pflegen

Überschriften, Formulartexte und Fehlermeldungen lassen sich im Mandanten
unter `#pugtexts` bearbeiten. Die Schlüssel folgen dem Muster
`vm/datacheck/<step>/<textname>`, z. B. `vm/datacheck/login/submit`.
Schrittübergreifende Texte liegen unter `vm/datacheck/page/`.

Die [SQL-Datei](src/sql/install/pug_texts.sql) kann bei vorhandener Tabelle
`pug_texts` auch separat importiert werden:

```bash
mariadb --host=127.0.0.1 --default-character-set=utf8mb4 --database=MANDANT < src/sql/install/pug_texts.sql
```

Weder der erneute Import noch `--force` überschreibt individuell bearbeitete
Texte. Bei bestehenden Installationen ergänzt das Setup zunächst die Texte;
damit sie auch in den Formularen angezeigt werden, müssen die Pug-Templates
aktualisiert werden. Bei angepassten Templates die Änderungen gezielt übernehmen,
statt die Anpassungen mit `--force` zu überschreiben.

### Branding und Hinweise

Im Template `vm-data-check-config` kommen Seitentitel und Überzeile
(`dcTitle`, `dcEyebrow`) standardmäßig aus `pug-texts`. Organisation und Logo
(`dcOrganisation`, `dcLogoUrl`, `dcLogoAlt`), FAQ (`dcFaqUrl`), Footerlinks
(`dcFooterLinks`, Einträge mit `href` und `label`) und der Hinweis beim
Absenden (`dcContactNotice`) werden im Template gepflegt.
Rechtliche Links und Hinweise (insbesondere Impressum und Datenschutz) vor
der Freigabe mit den zuständigen Stellen abstimmen und eintragen. Das Farbschema
steht in `vm.data-check.scss`. Das Formular verwendet jeweils den aktuellen
Seitenpfad; bei einer eigenen Rewrite-Regel müssen die Einträge in `dcStylesheets`
zur Sass-Route passen. Optional gibt es ein
[IHK24-Theme mit Pug-Beispielen für Header und Footer](dev-docs/ihk24-theme.md).

Für Änderungsrückmeldungen (`decision = 'change'`) wird die E-Mail-Vorlage
`vm-data-check-mail` verwendet. Vor dem produktiven Einsatz `dcMailRecipient`
und `dcMailFrom` im Template `vm-data-check-config` mit gültigen Adressen
belegen. Der Versand läuft über den CMS-Mail-Spooler und setzt dessen
Mandanten-Mailkonfiguration voraus.

### Daten befüllen

| Tabelle | Felder und Zweck |
|---|---|
| `vm_nace_codes` | `code`, `label`: Wirtschaftszweig-Katalog; Codes als Text importieren, damit führende Nullen erhalten bleiben |
| `vm_company_data` | `id`, `nace_code`: Unternehmensschlüssel aus dem Quellsystem und bisheriger Wirtschaftszweig; `is_test` nur für fiktive Testdaten auf `1` setzen |
| `vm_access_codes` | `id`, `company_id`: Kennung des Zugangscodes und zugeordnetes Unternehmen; `pwgen_user`, `pwgen_id` und `pwgen_hash` werden vom Testdatenskript befüllt |
| `vm_company_data_response` | Eine Rückmeldung je Unternehmen: Entscheidung, bisheriger Code, ggf. vorgeschlagener Code oder Freitext, Kontaktdaten und Zeitstempel |

Für Testdaten in der MariaDB-Datenbank `disposable2` kann
[`scripts/seed-test-data.sh`](scripts/seed-test-data.sh) verwendet werden. Das
Skript legt standardmäßig zehn fiktive Unternehmen mit `is_test = 1` und je
einem Zugangscode-Eintrag an. Die Felder `firma_1` bis `firma_4` enthalten
einen fiktiven Firmennamen, `00000`, `Testort` und eine `Teststraße` mit Nummer.
`wahlgruppe` und `wahlbezirk` werden als vorhandenes Wertepaar zufällig aus
`stimmzettel` gewählt. Für jedes Unternehmen wird außerdem ein vorhandener
Eintrag aus `vm_nace_codes` verwendet; `vm_access_codes.id` wird auf dieselbe
Kennung wie `company_id` gesetzt. Anschließend füllt `setPWGenRandom` die
`pwgen_id`- und `pwgen_user`-Werte aus `pwgen_precalc`; für `pwgen_hash` wird
wie im PWGen-Client ein zufälliges 5-stelliges Passwort mit bcrypt (cost 10)
gehasht. Das Skript gibt `company_id`, `pwgen_id`, `pwgen_user` und das
Klartext-Testpasswort nach erfolgreichem Einfügen im Terminal aus. Diese Ausgabe
vertraulich behandeln. Dafür müssen `setPWGenRandom` und `pwgen_precalc` mit
genügend unbenutzten Einträgen für `userid8` und `username7` verfügbar sein.
Das Skript bricht ab, wenn vorhandene Zugangszeilen noch leere `pwgen_id`- oder
`pwgen_user`-Werte haben, damit die Prozedur keine bestehenden Zeilen verändert.
Die Anzahl ist als Parameter von 1 bis 500 einstellbar. Vorher muss der
NACE-Katalog in `disposable2` vorhanden sein.

Die Verbindung kann über die MariaDB-Client-Konfiguration oder
`MARIADB_DEFAULTS_FILE` eingerichtet werden; optional lassen sich
`MARIADB_HOST`, `MARIADB_PORT` und `MARIADB_USER` setzen. Für die
Zugangsdaten-Erzeugung werden außerdem Python 3 und `htpasswd` mit
BCrypt-Unterstützung benötigt:

```bash
MARIADB_HOST=127.0.0.1 MARIADB_USER=myuser ./scripts/seed-test-data.sh 10
```

Das Skript fügt nur neue Datensätze hinzu und löscht oder überschreibt keine
vorhandenen Testdaten.

Die Tabellen sind nicht als öffentliche Datasets registriert. Rückmeldungen
werden über einen berechtigten mandantenspezifischen Datenbankzugang ausgewertet.
Das Absenden verändert keine Unternehmensstammdaten und löst keine E-Mail aus.

### Vorhandene Klartext-Zugangspasswörter migrieren

`POST /votemanager-data-check/convert-access-codes` migriert `vm_access_codes`
im Mandanten der angemeldeten Sitzung. Die Spalte `converted` aus dem
Paket-DDL muss vorhanden sein. Registriere den Scope mit
`install-sql-bsc-scopes --client=<mandant>` und gewähre
`votemanager-data-check.convert-access-codes` nur dem zuständigen Administratorkonto.

Mit Bash, `curl` und `jq` (Host und gegebenenfalls Unterpfad ergänzen):

```bash
url='https://<HOST>/votemanager-data-check/convert-access-codes'
read -rs -p 'Session-Cookie (NAME=WERT): ' cookie
printf '\n'
args=()
while true; do
    response=$(curl --fail-with-body --silent --show-error --request POST \
        --header 'X-Data-Check-Migration: 1' --cookie "$cookie" \
        "${args[@]}" "$url") || { printf '%s\n' "$response" >&2; break; }
    printf '%s\n' "$response"
    jq -e '.success == true and has("next_after")' <<<"$response" >/dev/null || break
    jq -e '.next_after == null' <<<"$response" >/dev/null && break
    after=$(jq -er '.next_after | strings' <<<"$response") || break
    args=(--data-urlencode "after=$after")
done
unset cookie
```

Der Header darf für fremde Origins nicht per CORS freigegeben werden. Die Route
überspringt leere Werte, erkannte Passwort-Hashes und bereits markierte Zeilen.
Pro Aufruf werden höchstens 25 Zeilen bearbeitet und separat bestätigt. Die
Antwort enthält `success`, `converted` (Anzahl in diesem Block) und
`next_after` (für das Formularfeld `after` im nächsten POST). Erst
`next_after: null` bedeutet, dass der Durchlauf beendet ist; ein Block mit
`converted: 0` kann trotzdem einen Folgeblock haben. Bei Fehlern bleiben
früher bestätigte Blöcke erhalten. Ein Neustart ohne `after` ist möglich.
Während der Migration keine Zugangscodes importieren oder ändern.
Nach Abschluss die Scope-Berechtigung wieder entziehen.

### Testbetrieb und Freigabe

Das Login-Formular erwartet einen 7- bis 12-stelligen String: zuerst den
`pwgen_user` (2 bis 7 Zeichen), direkt gefolgt vom Klartext-Passwort (5 Zeichen).
`check_access` prüft das Passwort mit `password_verify` gegen `pwgen_hash`;
Klartext-Passwörter werden nicht in der Session gespeichert; die Session hält
nur einen Fingerprint des bcrypt-Hashes. Bei aktiviertem `dcTestMode` werden
nur Unternehmen mit `is_test = 1` zugelassen. Vor einer öffentlichen Freigabe
sind insbesondere HTTPS, Schutz vor Brute-Force-Versuchen und ein geeignetes
Rate-Limit einzurichten.

Entwicklungsentscheidungen: [dev-docs/entscheidungen.md](dev-docs/entscheidungen.md).
