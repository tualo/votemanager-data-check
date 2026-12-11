# IHK24-Theme für den Online-Datencheck

Das [alternative Stylesheet](../src/scss/vm.data-check.ihk24.scss) orientiert sich
am Grundlayout der [IHK 24](https://www.ihk.de/): weißer Kopfbereich,
dunkelblaue Schrift und Bedienelemente, weißer Inhaltsbereich und hellblauer
Footer. Es nutzt das bestehende Datencheck-Formular. Logos, Webfonts und
Funktionen der IHK-Website werden nicht eingebunden.

## 1. Stylesheet und Inhalte im Mandanten konfigurieren

`./tm votemanager-data-check --client=<MANDANT>` importiert das neue Stylesheet.
Kein `--force` verwenden, wenn vorhandene Mandantenanpassungen erhalten bleiben
sollen. Anschließend im CMS-Template
[`vm-data-check-config`](../src/Templates/vm-data-check-config.pug) die vorhandene
Zeile für `dcStylesheets` ersetzen, statt beide Themes gleichzeitig zu laden.
Weitere bereits konfigurierte Stylesheets beibehalten:

```pug
- var dcStylesheets = ['./scss/vm.data-check.ihk24.min.css', './vm/select.css']
```

**Für Header und Footer sind keine neuen Pug-Blöcke zwingend nötig.** Der Header
ist bereits vorhanden und zeigt `dcLogoUrl` mit `dcLogoAlt` oder alternativ
`dcOrganisation`. Der vorhandene Footer erscheint erst, wenn `dcFooterLinks`
mindestens einen Eintrag enthält.

Beispiel für die Konfiguration. Vorhandene Variablen ersetzen, neue ergänzen.
Die lokalen Pfade sind Platzhalter für die freigegebenen Mandanteninhalte:

```pug
- var dcOrganisation = 'IHK Beispiel'
- var dcLogoUrl = ''
- var dcLogoAlt = 'IHK Beispiel'
- var dcHomeUrl = 'https://www.ihk.de/'
- var dcHeaderLinks = [{ href: '/kontakt', label: 'Kontakt' }]
- var dcFooterAddress = []
- var dcFooterLinks = [{ href: '/impressum', label: 'Impressum' }, { href: '/datenschutz', label: 'Datenschutz' }]
```

`dcHomeUrl`, `dcHeaderLinks` und `dcFooterAddress` werden erst von den
optionalen Blöcken unten verwendet. Leere Listen lassen die jeweiligen
Bereiche weg. Für ein Logo in `dcLogoUrl` den Pfad zur freigegebenen,
lokal gehosteten Datei eintragen; für eine Adresse `dcFooterAddress` mit den
freigegebenen Adresszeilen füllen.

## 2. Optional: Verlinktes Logo und Servicenavigation

Im CMS-Template [`vm-data-check`](../src/Templates/vm-data-check.pug) den
vorhandenen Header ersetzen. Das bestehende `main.dc-shell.dc-main` nur um
die ID ergänzen; seinen Inhalt unverändert lassen.

```pug
        a.dc-skip-link(href='#dc-main') Zum Hauptinhalt
        header.dc-header
            .dc-shell.dc-header__inner
                a.dc-header__brand(href=dcHomeUrl)
                    if dcLogoUrl
                        img.dc-logo(src=dcLogoUrl, alt=dcLogoAlt || dcOrganisation || dcTitle)
                    else
                        span= dcOrganisation || dcTitle
                if dcHeaderLinks.length
                    nav.dc-header__links(aria-label='Service')
                        each item in dcHeaderLinks
                            a(href=item.href)= item.label
        main#dc-main.dc-shell.dc-main
```

## 3. Optional: Footer mit Adresse und rechtlichen Links

Den vorhandenen Footer-Block am Ende desselben Templates durch Folgendes
ersetzen. Der Footer bleibt dabei ein Geschwisterelement von `main`:

```pug
        if dcFooterAddress.length || dcFooterLinks.length
            footer.dc-footer
                .dc-shell.dc-footer__inner
                    if dcFooterAddress.length
                        address.dc-footer__address
                            if dcOrganisation
                                strong= dcOrganisation
                            each line in dcFooterAddress
                                p= line
                    if dcFooterLinks.length
                        nav.dc-footer__links(aria-label='Rechtliche Informationen')
                            each item in dcFooterLinks
                                a(href=item.href)= item.label
```

Nach dem Speichern `/datencheck` auf schmalen und breiten Bildschirmen öffnen
und Logo, Links sowie die Tab-Reihenfolge prüfen. Das Standardlayout lässt
sich über `./scss/vm.data-check.min.css` wieder auswählen. Für dessen
ursprüngliche Kopf- und Fußzeile auch die optionalen Pug-Blöcke zurücknehmen.
