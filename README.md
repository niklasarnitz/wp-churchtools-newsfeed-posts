# ChurchTools Newsfeed Sync

WordPress-Plugin, das Posts aus einer frei waehlbaren WordPress-Kategorie automatisch in eine frei waehlbare ChurchTools-Gruppe spiegelt.

## Funktionen

- ChurchTools URL und Login-Token in den Plugin-Einstellungen
- Auswahl einer WordPress-Kategorie per Dropdown
- Auswahl einer ChurchTools-Gruppe per Dropdown aus `GET /post/groups`
- Automatisches Erstellen eines ChurchTools-Posts beim Verentlichen
- Automatisches Aktualisieren des ChurchTools-Posts bei spaeteren Aenderungen
- HTML-zu-Markdown-Konvertierung des WordPress-Inhalts
- Upload von Beitragsbildern und eingebetteten Bildern ueber `/files/unknown/app-upload` und Uebergabe als `imageIds`

## Installation

1. Diesen Ordner als Plugin nach `wp-content/plugins/churchtools-newsfeed-sync` legen.
2. Plugin in WordPress aktivieren.
3. Unter `Einstellungen > ChurchTools Newsfeed Sync` konfigurieren.

## Hinweise

- Das Plugin nutzt das ChurchTools Login-Token im Header `Login-Token`.
- Fuer die Gruppenauswahl wird der Endpunkt `GET /post/groups` verwendet. Dadurch erscheinen nur Gruppen, in denen der Token posten darf.
- Bilder werden nach dem Erstellen oder Aktualisieren des ChurchTools-Posts hochgeladen.
