# Changelog

All notable changes to this project will be documented in this file.
The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/).

## [1.0.14] - 2026-12-08

### Sicherheit
- Die Namenssperre aus 1.0.13 ließ sich umgehen: Ein Leerzeichen oder geschütztes Leerzeichen am Ende, ein Zeichen ohne Breite im Namen oder ein kurzer Name wie „IT“ (bei `user.search_min_length` über 2) genügte, und die neue Gruppe hieß im Freigabedialog wie eine Gruppe aus der Benutzerverwaltung oder LDAP. Namen werden jetzt so verglichen, wie man sie liest: ohne Rücksicht auf Groß-/Kleinschreibung, unsichtbare Zeichen, Art und Anzahl der Leerzeichen und Unicode-Kompatibilitätsformen (etwa Vollbreite oder zerlegte Umlaute). Das gilt auch gegenüber anderen benutzerdefinierten Gruppen. Gleich aussehende Buchstaben anderer Schriften (etwa ein kyrillisches „а“ statt „a“) erkennt die Prüfung nicht.
- Neue und umbenannte Gruppen dürfen nicht mehr mit Leerraum oder einem unsichtbaren Zeichen beginnen oder enden und keine Steuerzeichen oder Umschaltungen der Leserichtung enthalten; per WebDAV gibt es dafür 422. Die Oberfläche entfernt Leerzeichen am Anfang und Ende vor dem Speichern selbst. Vorhandene Gruppen bleiben unverändert.
- Trägt eine Gruppe aus der Benutzerverwaltung oder LDAP zufällig genau die Kennung, die eine neue Gruppe bekäme (`customgroup_<adresse>`), entsteht die neue Gruppe unter einer anderen Adresse. Bisher löschte das Anlegen die Freigaben an die vorhandene Gruppe, und beide Gruppen hätten sich die Kennung geteilt.
- Nicht belegte Unicode-Stellen, die Browser unsichtbar darstellen (U+2065, U+FFF0–U+FFF8 und der Bereich U+E0000–U+E0FFF außer den Tag-Zeichen der Flaggen und den Variantenselektoren), sind in Gruppennamen nicht mehr erlaubt und zählen beim Vergleich nicht. Mit ihnen ließ sich die Namenssperre noch umgehen.
- Auf MySQL und MariaDB fand der Vergleich benutzerdefinierte Gruppen mit großen Umlauten nicht („Ärzte“): PHP verkleinerte nur ASCII, die Datenbank alle Buchstaben. Beide Seiten verkleinert jetzt die Datenbank.

### Behoben
- Die Namensprüfung fragt die übrigen Gruppenquellen begrenzt ab: höchstens 200 Treffer je Quelle wie im Freigabedialog, dazu die gleichnamige Kennung direkt. In 1.0.13 blätterte sie bei LDAP durch alle Treffer.
- Umbenennen per WebDAV mit einem Wert, der kein Text ist, ergibt 422 statt eines Serverfehlers.
- Eine ältere Gruppe mit Leerzeichen am Ende („Team “) lässt sich wieder in „Team“ umbenennen; die Namensprüfung fand dabei die Gruppe selbst. Escape oder Verlassen des Felds ohne Änderung benennt sie nicht mehr um.

## [1.0.13] - 2026-12-08

### Sicherheit
- Wird das letzte Mitglied einer Gruppe als Konto gelöscht, verschwindet die Gruppe jetzt über den Kern und mit ihr die Freigaben an sie. Bisher blieben diese Freigaben stehen und gingen an die nächste Gruppe mit demselben Namen über: Wer sie neu anlegte, sah die alten Dateien und Ordner. Beim Anlegen einer Gruppe werden solche verwaisten Freigaben an denselben Namen entfernt.
- Eine benutzerdefinierte Gruppe darf nicht mehr wie eine Gruppe aus der Benutzerverwaltung oder LDAP heißen, auch nicht in anderer Groß-/Kleinschreibung. Im Freigabedialog standen sonst zwei gleich benannte Gruppen, und wer die falsche wählte, gab an die selbst angelegte Gruppe frei. Mit „Mehrere Gruppen mit demselben Namen erlauben“ bleibt es wie bisher; vorhandene Gruppen bleiben unverändert.
- Die Mitgliedersuche beim Hinzufügen antwortet nur noch denen, die auch hinzufügen dürfen (Gruppenbesitzer, Administratoren), und liefert höchstens 200 Treffer. Bisher verriet sie auch Nichtmitgliedern, wer in einer fremden Gruppe ist, und ließ sich mit einer beliebig großen Trefferzahl zu sehr vielen Datenbankabfragen treiben.
- Gäste und Mitglieder der Gruppen aus `customgroups.disallowed-groups` legen keine Gruppen mehr an, auch nicht per WebDAV. Bisher blendete die Einstellung nur den Abschnitt in den Einstellungen aus.
- Mit `customgroups.disallow-admin-access-all` sehen Administratoren auch unter `remote.php/dav/customgroups/users/<benutzer>/` nur noch ihre eigenen Mitgliedschaften. Bisher ließ sich dort die Zuordnung aller Gruppen abrufen.
- Das Anzeigen der Mitgliederliste legt kein Gastkonto mehr an und verschickt keine Einladung, wenn eine Mitgliedschaft auf ein gelöschtes Konto zeigt. Gäste entstehen nur noch beim Hinzufügen eines Mitglieds.

### Behoben
- Ein beim Anlegen per WebDAV mitgeschickter Anzeigename wird geprüft wie beim Umbenennen: nicht leer, 2 bis 64 Zeichen, kein Leerzeichen am Anfang. Dieselben Regeln gelten für Gruppen, die ohne Anzeigename entstehen (etwa per COPY).
- Weniger Datenbankabfragen: Die Mitgliederliste liest die Gastkennzeichen und die Mitgliedersuche die persönliche Vorschlagssperre gebündelt statt einzeln je Konto.

## [1.0.11] - 2026-11-25

### Behoben
- Die Felder „Gruppenname“ (Gruppe erstellen und umbenennen) und „Mitglied hinzufügen“ tragen eine sichtbare Beschriftung über dem Feld. Vorher stand der Name nur als Platzhalter im Feld und verschwand beim Tippen.

## [1.0.10] - 2026-11-25

### Behoben
- Die Knöpfe „Umbenennen“ und „Löschen“ sind groß genug zum Treffen (24 × 24 px). Seit 1.0.9 lag „Umbenennen“ zu dicht am Gruppennamen.

## [1.0.9] - 2026-11-24

### Behoben
- Gruppen- und Mitgliederzeilen sind kein Tab-Halt ohne Namen mehr. Der Gruppenname ist ein Knopf, der die Mitglieder zeigt; die Aktionen der Zeilen erreicht Tab vorwärts und rückwärts in derselben Reihenfolge. Auf Geräten ohne Mauszeiger stehen die Aktionen immer da.
- Nach dem Umbenennen (Enter oder Escape), dem Löschen oder dem Verlassen einer Gruppe steht der Fokus auf einem Gruppennamen statt am Seitenanfang.

## [1.0.8] - 2026-11-24

### Behoben
- Im Feld „Benutzer zu dieser Gruppe hinzufügen“ öffnet sich die Vorschlagsliste nicht mehr schon beim Fokus, und Tab verlässt das Feld, ohne den markierten Vorschlag zu übernehmen. Vorher wurde beim Weitertabben ungefragt jemand Mitglied und benachrichtigt.

## [1.0.7] - 2026-11-20

Redesign-Linie: übernimmt aus main 0.10.6.

### Behoben
- Neuinstallation über Alttabellen (`oc_custom_group`, `oc_custom_group_member`) oder nach einer halb gelaufenen Erstinstallation brach mit „table already exists“ ab. Die Migration legt nur noch fehlende Tabellen an.

## [1.0.6] - 2026-11-13

### Geändert
- Benutzerdefinierte Gruppen stehen als Karte unter „Teilen“; der eigene Bereich und der Menüeintrag „Gruppen“ entfallen.

## [1.0.5] - 2026-11-04

### Geändert
- Setzt owncloud.online 11.1 voraus.

## [1.0.4] - 2026-10-29

### Behoben

- Mitglied hinzufügen: Enter übernimmt nur Treffer zum aktuellen Suchtext;
  vorhandene Gastkonten stehen in den Vorschlägen als Gast.
- Mitglieder-Leiste: gültige ARIA-Rollen, Vorschlagsliste als
  Kombinationsfeld; beim Öffnen stehen Fokus und Ansicht in der Leiste,
  Escape schließt sie, der Fokus kehrt zur Gruppe zurück.
- Tooltips verschwinden mit ihrem Element.
- CSV-Import ohne gültige Zeile meldet einen Fehler.
- Rollenbezeichnungen werden nicht mitten im Wort getrennt.

## [1.0.3] - 2026-10-08

### Behoben

- Gruppenliste und Mitgliederliste: Namen brechen um, statt mit „…“ zu enden
  (Mitglieder) oder die Spalte „Deine Rolle“ bei 320–390 px aus dem Fenster
  zu schieben (Gruppen; der Kern vererbt an Tabellen white-space: nowrap).
  Zeilen bleiben mindestens 50 px hoch; passt eine Spalte trotzdem nicht,
  rollt die Liste in ihrem eigenen Bereich.
- Vorschläge beim Hinzufügen eines Mitglieds und der Gruppenname im Kopf der
  Mitgliederliste brechen um.

## [1.0.2] - 2026-10-07

### Fixed

- Sprache: Beim Hinzufügen von Mitgliedern fragte die Eingabe „Add multiple users and guests“, „No users found“ und „Could not add the following users: {users}“ im Kernkatalog ab, der diese Texte nicht kennt – Vorschlagszeile, Hinweis und Fehlermeldung standen englisch. Sie kommen jetzt aus dem Katalog der App („Keine Benutzer gefunden“ statt „Keine Anwender gefunden“).
- Anrede: Der Bestätigungsdialog beim Ändern der eigenen Rolle siezte im Du-Katalog (de), „Your role“ duzte im Sie-Katalog (de_DE). Titel jetzt „Rollenänderung bestätigen“.
- de_CH: zwölf genutzte Texte ergänzt (u. a. Dialog „Rollenänderung bestätigen“, „Als CSV exportieren/importieren“, „Benutzer (Gast)“), Schweizer Schreibung ohne ß.
- Aus main 0.10.5 übernommen: „Gruppe verlassen“ vor dem Laden der Liste schickt wirklich ein DELETE an den Server; übersetzte Vorlagen mit LF-Zeilenenden.

## [1.0.1] - 2026-09-23

### Fixed

- Deutsch: Die Einstellungssektion hieß „Benutzerdefinierte Gruppe“ (Einzahl), jetzt „Benutzerdefinierte Gruppen“.

## [1.0.0] - 2026-09-22

Redesign-Linie (owncloud.online Redesign 11.1). Nur im Zweig `redesign`.
Im Redesign-Kern Ende zu Ende geprüft (tests/visual/pruefe-customgroups.js,
45/45; gegen den vorherigen Stand 32/42 bzw. 43/45).

### Fixed

- Enter beim Umbenennen einer Gruppe legte eine zusätzliche Gruppe mit dem
  Text an, der noch (nicht abgeschickt) im Anlegefeld stand: der Handler
  "submit form" traf auch das Umbenennen-Formular.
- "Gruppe verlassen" brach mit "Cannot read properties of undefined (reading
  'destroy')" ab, wenn die Mitgliederliste beim Klick noch lud.
- Dialoge "Mitglied entfernen", "Gruppe verlassen" und "eigene Rolle ändern"
  zeigten Namen doppelt maskiert ("Probe &amp; Team").
- Nach dem Hinzufügen eines Mitglieds sprang die Vorschlagsliste ungefragt auf
  und verdeckte die Mitgliedertabelle (Rolle ändern, Entfernen nicht
  erreichbar, bis die Liste geschlossen wurde).
- „Als CSV importieren" war per Tastatur nicht erreichbar (Dateifeld
  ausgeblendet, Beschriftung ohne Fokus) und stand als 24 px hoher grauer
  Kasten neben den Pillen-Knöpfen. Jetzt fokussierbar, Enter/Leertaste
  öffnen die Dateiauswahl, gleiche Form wie „Als CSV exportieren".
- Gehaltene Leertaste auf einer Aktion: Die Wiederholungen werden jetzt
  beendet statt nur übergangen – der Leertasten-Handler des Kerns für
  Anker klickte sie sonst selbst (mehrere Dialoge übereinander).
- Unit-Tests liefen gegen den Redesign-Kern nicht: PageControllerTest übergab
  8 statt 9 Konstruktorargumente, GroupsCollectionTest prüfte die
  Adminrolle über einen Mock ohne isAdmin(), dynamische Eigenschaften in 7
  Testklassen. Neu: Test für canCreateGroups der App-Seite und für die
  Gruppenliste von Nicht-Admins (205 Tests).

### Changed

- Keine Links mehr auf Upstream-Domains (CHANGELOG als "Upstream #N"),
  info.xml-Autor BW-Tech GmbH, README neu; tote Upstream-CI entfernt
  (sonar-project.properties, Transifex-Konfiguration l10n/.tx).

## [0.10.5] - 2026-09-24

Rückportierung der Fehlerbehebungen aus der Redesign-Linie (1.0.x), soweit
sie ohne den Redesign-Kern laufen. 0.10.5 statt 0.10.4: unter 0.10.4 steht
auf redesign bereits ein Stand ohne diese Fehlerbehebungen, und zwei Stände
unter einer Nummer lassen sich auf einer Instanz nicht auseinanderhalten.

### Fixed

- Enter beim Umbenennen einer Gruppe legte zusätzlich eine neue Gruppe mit
  dem Text aus dem Anlegefeld an (der Anlege-Handler traf beide Formulare).
- „Gruppe verlassen“ brach mit „reading 'destroy'“ ab, wenn die
  Mitgliederliste beim Klick noch lud. Der Ersatzeintrag aus der ersten
  Behebung (Redesign-Linie) schickte zudem keine Anfrage an den Server: Der
  Kern hält jeden nicht vom Server geladenen Eintrag für neu, und Backbone
  löscht neue Modelle nur lokal – die Mitgliedschaft blieb bestehen, ohne
  Meldung. Jetzt geht das DELETE wirklich an den Server.
- Bestätigungsdialoge (Mitglied entfernen, Gruppe verlassen, eigene Rolle
  ändern) zeigten Namen doppelt maskiert (`Probe &amp; Team`).
- „Als CSV importieren“ ist per Tastatur erreichbar (Enter/Leertaste öffnen
  die Dateiauswahl).
- Eine gehaltene Leertaste auf einer Aktion öffnet nicht mehr mehrere
  Bestätigungsdialoge übereinander.
- Mitgliederzeilen werden über die Nutzerkennung statt über ihre Position
  angesprochen. Traf die Mitgliederliste ein, während der Server das
  Verlassen noch bearbeitete, verschwand sonst die Zeile eines anderen
  Mitglieds aus der Anzeige, und die eigene Zeile fehlte, wenn das Verlassen
  scheiterte (etwa als letzter Gruppenverwalter).
- Die übersetzten Handlebars-Vorlagen sind einheitlich mit LF-Zeilenenden
  in den Zeichenketten übersetzt (vorher sechs Dateien mit CRLF); nur
  Leerraum im erzeugten HTML, kein Verhaltensunterschied.
- Unit-Tests liefen auf main mit 24 Fehlern (PageControllerTest übergab seit
  dem canCreateGroups-Fix 8 statt 9 Konstruktorargumente); dazu neue Tests
  für canCreateGroups und die Einschränkung auf eigene Gruppen.

## [0.10.4] - 2026-09-07

### Fixed

- Barrierefreiheit: Gruppenzeilen, Umbenennen und Löschen sind per Tastatur
  bedienbar (tabindex an den Zeilen, Enter/Leertaste), Symbol-Knöpfe haben
  einen zugänglichen Namen, der Löschen-Knopf verwies auf eine nicht
  vorhandene Zeichenkette (Name leer), Tabellenköpfe mit scope="col".

## [0.10.3] - 2026-09-07

### Fixed

- Gruppenverwaltung wieder benutzbar: sechs übersetzte Handlebars-Vorlagen
  fehlten im Baum, und PageController::index() gab canCreateGroups nicht an
  die Vorlage weiter – das Anlegeformular fehlte auf der App-Seite immer.

## [0.10.2] - 2026-08-13

### Changed

- Produktname, Beschreibung und uebersetzte Zeichenketten nennen owncloud.online;
  Verweise auf Fehlerbereich, Repository und Dokumentation zeigen auf das eigene
  Repository. Screenshots aus fremden Repositories entfernt.

## [0.9.1] - 2024-04-11

 - Upstream #626 - fix: implement hooks to properly cleanup users upon complete removal


## [0.9.0] - 2024-02-21

 - Upstream #610 - fix: drop JavaScript function tipsy() in favor of bootstrap tooltip
 - Core 10.15.0 will require this.


## [0.8.0] - 2023-10-25

### Added

 - Upstream #603 - Add Menu Icon

### Fixed

 - Upstream #605 - fix: prevent non-admins from retrieving all customgroups
 - Upstream #611 - fix: Fix missing where clause in inGroupByUri()


## [0.7.2] - 2023-08-11

### Changed

 - Upstream #578 - [full-ci] Adjust dispatch calls for Symfony 5
 - Minimum core version 10.11, minimum php version 7.4
 - Dependencies updated
 - Strings updated


## [0.7.1] - 2023-09-16

### Fixed

 - Upstream #536 - Fix 'Import as CSV'-button alignment on small screens
 - Translation updates


## [0.7.0] - 2022-08-19

### Added

 - Upstream #513 - Respect sharing autocompletion personal setting
 - Upstream #521 - feat: add guest invitation
 - Upstream #522 - Implement batch action for inviting users to groups


## [0.6.2] - 2021-06-23

### Added

- Implement UI and client handling for CSV import -  Upstream #415
- feat: export and import group members as csv - Upstream #409

### Fixed

- Fix wrong UI messages when changing your own group role as admin - Upstream #445
- Improve UI when trying the change the role of a group admin - Upstream #443
- Use group id for csv import - Upstream #442
- Change absolute notification URL to a relative one - Upstream #419

## [0.6.1] - 2021-03-05

### Changed

- [Security] Bump http-proxy from 1.16.2 to 1.18.1 -  Upstream #367
- [Security] Bump js-yaml from 3.10.0 to 3.14.1 - Upstream #380


## [0.6.0] - 2020-02-06

### Changed

- Update server min-version - Upstream #308

## [0.5.1] - 2020-01-28

### Fixed

- Validation for max allowed number of chars in custom groups name - Upstream #291
- Allow user to add to group even when enumeration to group is imposed - Upstream #293

### Changed

- [Security] Bump atob from 2.0.3 to 2.1.2 - Upstream #228
- [Security] Bump bower from 1.8.2 to 1.8.8 - Upstream #239
- [Security] Bump handlebars from 4.0.11 to 4.7.2 - Upstream #281, Upstream #295, Upstream #297, Upstream #299

## [0.5.0] - 2019-12-20

### Added

- Deny admin access when system config is set - Upstream #273
- Add Support for PHP 7.3 - Upstream #226

### Fixed

- App should only be shown if it is whitelisted for guests - Upstream #271
- [Security] Bump tar from 2.2.1 to 2.2.2 - Upstream #238
- [Security] Bump extend from 3.0.1 to 3.0.2 - Upstream #230
- [Security] Bump fstream from 1.0.11 to 1.0.12 - Upstream #232
- [Security] Bump mixin-deep from 1.3.0 to 1.3.2 - Upstream #235
- [Security] Bump sshpk from 1.13.1 to 1.16.1 - Upstream #236
- [Security] Bump stringstream from 0.0.5 to 0.0.6 - Upstream #237

### Changed

- Drop Support for PHP 7.0 - Upstream #275

## [0.4.1] - 2019-05-16

### Added

- Add validation for group creation - Upstream #197

## [0.4.0] - 2018-12-03

### Changed

- Set max version to 10 because core platform is switching to Semver

### Fixed

- Sort groups when requested from DB, fixes Oracle - Upstream #187
- Fix double encoding when displaying group name to delete - Upstream #165
- PHP 7.2 support - Upstream #164

## [0.3.6] - 2018-01-11

### Fixed

- restrict autocomplete results when sharing restrictions in place Upstream #117

## [0.3.5] - 2017-09-15

### Added

- Adding more dispatcher events for the app - Upstream #94 Upstream #103

### Changed

- Add option to prevent duplicate display names - Upstream #82
- Use event names with namespace - Upstream #102
- Set min version to 10.0.3 - Upstream #98
- Align package.json versions with core - Upstream #101

### Fixed

- Deleting a custom group now properly deletes associated shares Upstream #92
- Fix member search in member sidebar to use all search fields - Upstream #106
- Fix closing sidebar, reset selection - Upstream #96
- Improve spinners in members view - Upstream #97
- Prevent registering select event twice on autocomplete - Upstream #95

## [0.3.4] - 2017-07-19

### Added

- Added events for when administrating groups and members - Upstream #74

### Changed

- "Group admin" is now renamed to "Group owner" - Upstream #67
- Server administrators now always see "Administrator" as role - Upstream #67

### Fixed

- Ellipsize long member names - Upstream #78
- Fix when avatars are disabled - Upstream #68
- Implement method that returns users in group - Upstream #73
- Move restriction checkbox to the sharing section - Upstream #72
- Allow restricting group creation to subadmins - Upstream #70
- Show settings section above 'additional' in admin - Upstream #65
- Added enabling of testing app in the setup. - Upstream #71

## [0.3.1] - 2017-05-22

### Fixed

- Register section for the app in settings - Upstream #62

## [0.2.0] - 2017-04-18

### Added

- Added notification for removal of membership - Upstream #56
- Added notification for role changes - Upstream #56

### Changed

- Simplified notification subject line - Upstream #56

## [0.1.1] - 2017-03-27

### Added

- Publish notification when adding user - Upstream #28
- Added member autocomplete - Upstream #43
- Use display names for members - Upstream #45
- Adding app category to app info.xml - Upstream #48

### Fixed

- Fixes spinner issues - Upstream #47

