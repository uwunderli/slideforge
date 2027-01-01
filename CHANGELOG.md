# Changelog

All notable changes to this project are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 4.71.0 — 2027-01-01
- **Hilfe im eigenen Tab:** kleines (?) unten rechts und F1 starten «Erkläre mir …» des Hub (`hub-hilfe-app.js`, braucht Hub ≥ 3.1.0; ohne den Baustein passiert nichts).

## 4.70.0 — 2027-01-01
- **Gruppen: Start-Übergang.** Im Reiter «SignForge › Gruppen» stehen zwischen Titel und «Gruppe auflösen» zwei Symbole: **Hart** (Schnitt) und **Überblenden**. SignForge blendet die erste Folie der Gruppe so ein (braucht SignForge ab 0.59.0). Nochmal klicken = wie die Playlist.

## 4.69.3 — 2027-01-01
- **Filmstreifen und Raster:** Die Miniaturen rechnen Massstab und Höhe aus der tatsächlichen Breite des Vorschaufelds. Vorher ragte die Folie um die Breite von Rahmen und Innenabstand rechts und unten heraus (Rahmen fehlte, Text abgeschnitten). Beim Ändern der Miniatur-Grösse ändern sich Breite und Höhe jetzt gemeinsam.

## 4.69.2 — 2027-01-01
- **Vorschaubilder (Filmstreifen, Raster, Miniaturen):** Formen mit Strich (z. B. der Rahmen um die Folie) sind nicht mehr rechts und unten abgeschnitten. Der Kasten rechnete ausserhalb der Präsentation ohne `box-sizing:border-box` und ragte um die Strichbreite über den Rand.

## 4.69.1 — 2027-01-01
- **Ebenenliste:** Dynamische Felder heissen in der Ebenenliste wie ihr echter Wert (z. B. «Allianz Gottesdienst», «Sonntag, 10. Januar 2027»), nicht wie der Beispieltermin.

## 4.69.0 — 2027-01-01
- **Dynamisches Feld, Reiter Kalender:** Zuerst der Kalender, dann die Angabe; «Anzeigen» ist gesperrt, bis ein Kalender gewählt ist. Zur Wahl stehen alle Felder des Kalenders aus OfficeForge (z. B. Referent, Moderation, Beschreibung, Tags) zusätzlich zu Datum, Beginn, Ende, Titel und Ort. Neue Marken `{termin.beschreibung}`, `{termin.tags}` und `{termin.f.FELDNAME}` (Personenfelder mit dem Namen der Person).

## 4.68.0 — 2027-01-01
- **Termin-Marken in Vorschaubildern und beim Darstellen:** Miniaturen, Filmstreifen und der Stand beim Laden zeigen Datum, Uhrzeit, Titel und Ort des echten nächsten Termins (Kalender des Feldes bzw. Termin der Folie) statt leer («Uhr ·»). Der Termin wird 5 Minuten zwischengespeichert.

## 4.67.8 — 2027-01-01
- **Speichern:** Ein Klick auf «Speichern» meldet «Gespeichert.» auch dann, wenn nichts Neues zu speichern war.

## 4.67.7 — 2027-01-01
- **Dynamische Felder je Feld:** Kalender, Muster und Vorschau gelten nur für das markierte Feld. Vorher zeigten im Editor alle dynamischen Felder denselben Termin, sobald man bei einem den Kalender oder das Muster änderte (gespeichert war es schon je Feld).

## 4.67.6 — 2027-01-01
- **Menüband:** Die Grösse der Dateiknöpfe (Speichern, Kopie, Vorlage) lässt sich einstellen und bleibt. Der Server setzte sie beim Speichern immer auf 2×2 zurück.

## 4.67.5 — 2027-01-01
- **Dynamisches Feld:** Die Bühne zeigt den echten nächsten Termin schon beim Öffnen der Folie, nicht erst bei markiertem Feld (vorher stand dort der Beispieltermin «BibleStudy»).

## 4.67.4 — 2027-01-01
- **Dynamisches Feld:** Die Bühne zeigt den geholten Termin sofort (vorher blieb der Beispieltermin stehen, obwohl die Vorschau im Panel schon den echten zeigte).

## 4.67.3 — 2027-01-01
- **`{termin.datum}`** zeigt das Datum ausgeschrieben («Sonntag, 10. Januar 2027»), vorher die Kurzform «So 10.1.».

## 4.67.2 — 2027-01-01
- **Menüband:** Entfernte Knöpfe (z. B. «Kopie speichern», «Vorlage speichern» in der Gruppe Datei) bleiben entfernt. Der Server setzte sie zurück, weil die Dateiablage-Knöpfe nicht im Katalog der Seite stehen; der Browser meldet jetzt alle Einträge, die er selbst gezeigt hat, als sichtbar.

## 4.67.1 — 2027-01-01
- **Dynamisches Feld, Reiter Kalender:** Kalender (OfficeForge), Muster im Titel und «auch in Ort, Beschreibung und Tags» stehen direkt im Reiter, ohne Zwischenauswahl. Ohne gewählten Kalender gilt der Termin der Folie.

## 4.67.0 — 2027-01-01
- **Dynamisches Textfeld mit drei Reitern** (Urs 1.1.2027): *Datum* (Format und Versatz in Tagen frei wählbar), *Kalender* (Termin aus dem Kalender: Datum, Wann, Beginn, Ende, Titel, Ort) und *Countdown* (bis Termin oder Uhrzeit, Format). Jede Auswahl setzt das Feld auf eine Angabe; mehrere Marken in einem Text weiterhin unter «Mehrere Angaben in einem Text».
- **Eigener Kalender je Feld:** Unter «Termin aus» ein OfficeForge-Kalender mit Muster im Titel (auch in Ort, Beschreibung und Tags), sonst der Termin der Folie. Vorschau im Editor mit dem echten nächsten Termin.
- **Behoben (4.66.0):** Die Adresse `data-sf-dyn-src` wurde nie eingesetzt, Termin-Marken blieben ausserhalb von SignForge leer.

## 4.66.1 — 2027-01-01
- **Menüband anpassen wird gespeichert:** Eine Änderung am Aufbau wird am Layout des Hub-Bausteins selbst erkannt. Vorher galt sie oft als «nichts geändert» (nur Reiter gemerkt) und wurde nie gespeichert.

## 4.66.0 — 2027-01-01
- **Dynamisches Textfeld: Termin-Marken aus dem Kalender der Folie.** `{termin.datum|zeit|ende|titel|ort|wann}` und `{countdown:termin}` holen den nächsten Termin aus dem Kalender und Muster, die im Reiter «SignForge › Termine» der Folie stehen (auch in Ort, Beschreibung und Tags, wenn gewählt) — im Editor, in der Präsentation und in SignForge, neuer Abruf `dyn_termin.php`. Die Gruppe im Menü heisst «Termin (Kalender)».

## 4.65.0 — 2027-01-01
- **Startseite: Reiter «Vorlagen»** (Urs): zwischen «Zuletzt geöffnet» und «Öffnen» zeigt die eingebettete FileForge-Ansicht gleich den vordefinierten Vorlagen-Ordner (Hub ≥ 3.0.10); «Neu aus Vorlage» legt daraus eine neue Präsentation an. Ohne Hub 3.0.10 oder ohne Vorlagen-Ordner: die Vorlagen als Kacheln, dazu «Andere Vorlage aus FileForge …» und «Vorlagen-Ordner wählen …». Der Menüband-Knopf «Aus Vorlage …» öffnet diesen Reiter statt des Dialogs.

## 4.64.8 — 2027-01-01
- **Filmstreifen-Vorschau mit unscharfem Hintergrund:** Bei Folien mit Bildfilter (z. B. Unschärfe, Schwarz-Weiss) fehlte der Rahmen rechts und unten im Vorschaubild. Hintergrund und Objekte liegen in der Vorschau jetzt in zwei getrennten Ebenen mit fester Reihenfolge (Urs).

## 4.64.7 — 2027-01-01
- Reiter «SignForge» › «Termine»: Die Option heisst «auch in Ort, Beschreibung und Tags suchen» (SignForge ab 0.51.2 und OfficeForge ab 2.171.5 durchsuchen auch die Tags eines Termins).

## 4.64.6 — 2027-01-01
- Reiter «SignForge» › «Termine»: die Stufe («ab n Tage vorher bis Ende») steht kompakt in einer Zeile statt in lauter vollbreiten Feldern.

## 4.64.5 — 2027-01-01
- Reiter «SignForge» › «Termine»: die Kalender-Auswahl zeigt die Namen der Kalender statt ihrer Kennungen (Feld `label` statt `name`).

## 4.64.4 — 2027-01-01
- Reiter-Symbol «SignForge» steht jetzt vor dem Zwischenablage-Symbol (Urs).

## 4.64.3 — 2027-01-01
- Die gemerkte Rasteransicht wird jetzt wirklich wiederhergestellt: sie wird am Ende des Editor-Starts gesetzt (vorher lief sie zu früh, vor dem Laden der Folien).

## 4.64.2 — 2027-01-01
- Gruppen: Beschriftung «Anzahl Folien» ohne Klammer (brach um); im Zahlenfeld ist höchstens die Zahl der Folien der Gruppe eintragbar (Urs).

## 4.64.1 — 2027-01-01
- Rasteransicht: die geöffnete, aber nicht markierte Folie zeigt den Gruppenrahmen wieder (er fehlte bei ihr); nur markierte Folien blenden ihn aus.

## 4.64.0 — 2027-01-01
- **Ansicht und Reiter werden gemerkt** (Urs): Die Rasteransicht bleibt nach dem Neuladen (Strg+Umschalt+R) bestehen, ebenso der zuletzt gewählte Unterreiter im Reiter «SignForge» (Datum & Zeit / Termine / Gruppen). Gespeichert je Person in `editor_ui` (`viewMode`, `sgSubtab`).

## 4.63.2 — 2027-01-01
- Raster und Filmstreifen: ausgewählte und offene Folien zeigen den Gruppenrahmen nicht (Urs), nur das Namensschild.

## 4.63.1 — 2027-01-01
- Reiter «SignForge» › «Gruppen»: Auswahl «Diese Folie gehört zur Gruppe» entfernt (Urs), die Gruppen-Symbole decken es ab.

## 4.63.0 — 2027-01-01
- **Datum & Zeit und Termine für mehrere markierte Folien** (Urs): was du änderst, gilt für alle markierten Folien (Raster oder Filmstreifen); Felder mit unterschiedlichen Werten zeigen «verschieden» und bleiben unverändert, bis du sie änderst. Neue Schnittstelle `signforge_folien`; gespeichert wird nur, was sich geändert hat.

## 4.62.1 — 2027-01-01
- Reiter «SignForge» › «Gruppen»: Erklärtext oben entfernt (Urs).

## 4.62.0 — 2027-01-01
- **Gruppen im Reiter «SignForge» neu aufgeteilt** (Urs): jede Gruppe hat einen Rahmen in ihrer Farbe; Zeile 1 = Name, Zeile 2 = Anzeigefolge («Reihenfolge wie in der Präsentation» oder «Zufällig») und bei «Zufällig» die Anzahl Folien (leer = alle). Neue Felder `reihenfolge` und `anzahl` an der Gruppe in der .cfs; das alte `modus` wird weitergeschrieben (eine = zufällig mit 1). Braucht SignForge ≥ 0.50.0.

## 4.61.0 — 2027-01-01
- **Gruppen mit Symbolen** (Urs): ein Symbol «Gruppe bilden» macht aus einer oder mehreren markierten Folien eine Gruppe; je Gruppe ein Symbol mit der Gruppennummer legt die markierten Folien hinein; ein Symbol löst die Gruppe wieder auf (die Folien bleiben). In der Auswahlleiste der Rasteransicht und im Reiter «SignForge» › «Gruppen». Die frühere Auswahl «Zu Gruppe …» und der Textknopf «Gruppe bilden» entfallen.

## 4.60.1 — 2027-01-01
- Rasteransicht: neben «Gruppe bilden» die Auswahl «Zu Gruppe …»: markierte Folien gleich einer vorhandenen Gruppe zuordnen (oder aus der Gruppe nehmen) (Urs).

## 4.60.0 — 2027-01-01
- **Gruppen auch im Filmstreifen** und **Rahmen in der Gruppenfarbe um jede Folie** (Raster und Filmstreifen), dazu das Namensschild (Urs).

## 4.59.0 — 2027-01-01
- **Rasteransicht zeigt Gruppen** (Urs): Folien einer SignForge-Gruppe haben einen Farbrahmen in der Gruppenfarbe und unten links den Gruppennamen. In der Auswahlleiste der Rasteransicht fasst der Knopf «Gruppe bilden» mehrere markierte Folien zu einer neuen Gruppe zusammen.

## 4.58.0 — 2027-01-01
- **Reiter «SignForge» › «Gruppen»:** Mehrere in der Folienleiste markierte Folien lassen sich gleich zu einer neuen Gruppe zusammenfassen oder einer bestehenden Gruppe zuordnen (Urs).

## 4.57.2 — 2027-01-01
- Reiter «SignForge» › «Datum & Zeit»: Feld «Dauer» entfernt (Urs).

## 4.57.1 — 2027-01-01
- Reiter «SignForge»: «Datum & Zeit» steht an erster Stelle und ist die Vorgabe.

## 4.57.0 — 2027-01-01
- **Reiter «SignForge» › «Datum & Zeit»** (Urs): Start/Ende mit Datum und Uhrzeit, Wochentage, jährlicher Bereich mit Jahreszeit, Dauer je Folie, wie bisher in SignForge; gespeichert in der Präsentation (`anzeige`), gleiche Prüfungen wie SignForge. Termin-Stufen mit «bis … vor Beginn».

## 4.56.3 — 2027-01-01
- Reiter «Öffnen»: Dateiansicht füllt die ganze Fläche (Urs), unten etwas Abstand.

## 4.56.2 — 2027-01-01
- Reiter «Öffnen»: Dateiansicht bis 44 rem hoch und 80 rem breit (4.56.1 war zu klein, 4.56.0 zu gross).

## 4.56.1 — 2027-01-01
- Reiter «Öffnen» der Startseite: Dateiansicht kleiner (höchstens 36 rem hoch, 64 rem breit), Knöpfe rücken an die Liste.

## 4.56.0 — 2027-01-01
- **Startseite mit seitlichen Reitern** wie im Office: «Zuletzt geöffnet» und «Öffnen» (FileForge-Dateistruktur gleich eingebettet, Hub ≥ 3.0.6).
## 4.55.0 — 2027-01-01
- **Reiter «SignForge»** im Editor (nur sichtbar, wenn SignForge im selben Hub läuft): Unterreiter «Termine» (Folie nur bei passendem Termin) und «Gruppen» (zufällig eine / mischen). Gespeichert in der Präsentation (`anzeige` je Folie, `sfGruppen` je Datei).

## [4.54.24] - 2026-12-31
### Changed
- Uhr-Anzeige «Studiouhr» im Baustein «Uhr»: die Dreier-Markierungen bei 12, 3, 6 und 9 Uhr sind durch je einen einzelnen Punkt ersetzt (wie im Baustein «Studio-Uhr»): derselbe Ring, die vier Punkte etwas grösser (Radius 3,1 statt 2,35). Die gemeinsame Funktion `baueStudioRing` kennt keine Markierungen mehr; Element, Zeichnung und Stil `studio-mark-dot` sind entfernt.

## [4.54.23] - 2026-12-31
### Changed
- Baustein «Studio-Uhr»: die Dreier-Markierungen bei 12, 3, 6 und 9 Uhr sind entfernt (Element, Zeichnung, Stil); der Ring der 60 Sekundenpunkte läuft dort normal weiter, die vier Punkte sind nur etwas grösser (Radius 3,1 statt 2,35). Die Uhr-Anzeige «Studiouhr» der Uhr behält ihre Markierungen.

## [4.54.22] - 2026-12-31
### Fixed
- Baustein «Studio-Uhr»: die Siebensegment-Zeit lag breiter als der Punktering (Urs, Test am Beamer). Sie ist auf 58 % verkleinert (93 von 200 Zeicheneinheiten, rund 61 % des Ring-Innendurchmessers von 153), das Datum steht kleiner (7,5 Einheiten) darunter innerhalb des Rings; die Viertel-Markierungen bleiben frei.

## [4.54.21] - 2026-12-31
### Changed
- Baustein «Studio-Uhr»: die Digitalzeit HH:MM erscheint in selbst gezeichneten Siebensegment-Ziffern (Segmente als SVG, ausgeschaltete sehr dunkel, eingeschaltete leuchtend grün, Doppelpunkt ohne Blinken); keine Schrift, nichts von Fremdservern. Datum bleibt weiss in normaler Schrift.

## [4.54.20] - 2026-12-31
### Added
- Präsentationsmodus: neuer Baustein «Studio-Uhr» in der rechten Leiste neben «Uhr» und «Timer» (einklappbar, verschiebbar, in der Höhe änderbar, im Menüband unter den Bausteinen ein- und ausblendbar). Auf Schwarz: Digitalzeit HH:MM grün in der Mitte, Datum weiss klein darunter, die Sekunden als Punktering (graue Punkte; gerade Minute füllen sie sich grün leuchtend, ungerade erlöschen sie). Zeit des Servers in der Zeitzone des Hubs (`SfZeitzone`).

## [4.54.19] - 2026-12-27
- Textbearbeitung im Editor: Das Eingabefeld folgt dem sichtbar gemessenen Bühnenfaktor (Schrift, Zeilenhöhe, Position), damit es so gross ist wie der Text auf der Bühne.

## [4.54.18] - 2026-12-27
- Editor-Vorhören: Knopf wurde von einer Panel-Regel (`.button-sm {width:100%}`) auf volle Breite gezogen und schob Regler und Zeit hinaus; behoben.

## [4.54.17] - 2026-12-27
- Text bearbeiten (Maus, Touch, Stift): Tipp auf ein gewähltes Textobjekt startet die Bearbeitung mit der Schreibmarke an der getippten Stelle; Doppeltipp markiert das Wort, Dreifachtipp den ganzen Text. Verschieben des Objekts bleibt unverändert.

## [4.54.16] - 2026-12-27
- Editor: Vorhören-Zeile bleibt in der Panelbreite (Knopf, Regler, Zeit), Regler ziehbar ohne Zurückspringen; Text bearbeiten setzt die Schreibmarke an die getippte Stelle statt alles zu markieren; Markierung im Textmodus ist lesbar.

## [4.54.15] - 2026-12-27
- Editor-Vorhören bricht beim Auswahl- und Folienwechsel nicht mehr ab; Stopp per ⏹ (auch nach Rückkehr zur Datei), Esc, Dateiende oder Verlassen der Seite.

## [4.54.14] - 2026-12-27
- Editor-Vorhören: eine Zeile über die Panelbreite (Knopf, Positionsregler, Zeit); Hinweistext zeigte {type} unersetzt, jetzt behoben.

## [4.54.13] - 2026-12-27
- Editor: Audio und Video lassen sich im Eigenschaftspanel mit ▶/⏹ vorhören (mit Position und Dauer); das Vorhören endet beim Wechsel der Auswahl oder Folie.

## [4.54.12] - 2026-12-27
- Weiterspielen über Folienwechsel: Reveal pausierte das Medium trotzdem (data-ignore fehlte), und die Rückfrage «Auf dieser Folie läuft noch eine Mediendatei» kam weiter. Beides behoben.

## [4.54.11] - 2026-12-27
- Audio und Video: neue Eigenschaft «Über Folienwechsel weiterspielen» (`keepPlaying`, Standard aus). Ein laufendes Medium wird beim Weiterschalten nicht mehr pausiert und zurückgespult; es läuft bis zum Ende, bis Stopp/Pause in der Konsole oder bis zum Ende der Präsentation. Die Konsole zeigt es mit ▶⏸⏹ und Position auch auf den Folgefolien.

## [4.54.10] - 2026-12-19
- Fernsteuerung: eine Referenten-Ansicht holt sich die Führung nicht mehr erzwungen von einer anderen Referenten-Ansicht zurück (Folie sprang zwischen Rechner und Tablet hin und her); sie folgt deren Position, eigene Eingabe holt die Führung wie bisher.

## [4.54.9] - 2026-12-19

### Fixed
- Import: 4.54.7/4.54.8 griffen nicht bei Layouts, deren Platzhalter-Rollen nicht als Bibelstelle erkannt werden (Urs' Set: `bibelstelle1`/`bibelvers2`, Platzhalterzahl 0): dort lief der Zweig «je Vers eine Folie». Das Zusammenfassen der Verse einer Bibelstelle-Folie gilt jetzt auch dort (Kapazität 1); die Rollenzuordnung selbst bleibt offen (siehe 4.54.0).

## [4.54.8] - 2026-12-19

### Changed
- Import: zusammengefasste Verse einer Bibelstelle-Folie stehen als ein Fliesstext (mit Leerzeichen verbunden, ohne Verszahlen und Zeilenumbrüche), wie in StudyForge; Referenz weiter als Bereich.

## [4.54.7] - 2026-12-19

### Fixed
- Import (.cft/Haken): eine Bibelstelle-Folie mit mehreren Versen ergab bei Layouts mit nur einem Vers-Platzhalter eine Folie je Vers (`array_chunk($vs, $cap)`). Jetzt bleiben alle Verse auf einer Folie: überzählige Verse stehen zusammen im letzten Platzhalter (Verszahl vor jedem Vers, Referenz als Bereich, z. B. «Psalm 50,9-13»); Folgefolien nur noch über die Vorauswahl des Layouts 4.39.10.

## [4.54.6] - 2026-12-19

### Geändert
- Neue .cfs aus einer .cft: Zeichen, die FileForge im Dateinamen nicht annimmt (`< > : " | ? *`, Steuerzeichen), werden weggelassen statt durch «-» ersetzt («Was kann ich Jesus geben?» wird «Was kann ich Jesus geben.cfs»); Schrägstriche werden zu «-», doppelte Leerzeichen zusammengezogen. Der Titel der Präsentation bleibt unverändert.

## [4.54.5] - 2026-12-19
### Fixed
- `.cft` aus einem verbundenen Hub (Wunderli) öffnen: «Die Datei liess sich nicht öffnen» (Urs 19.12.). Wahrscheinliche Ursache (aus dem Code, am Server nicht nachgestellt): der Name der neuen .cfs kommt aus dem Titel der .cft und wurde nur von «/» und «\» befreit; FileForge lehnt Namen mit `<>:"|?*`, Punkt/Leerzeichen am Ende, Gerätenamen und über 255 Byte mit `bad_request` ab, bevor der andere Hub etwas sieht. `Workspace::cfsName` bereinigt jetzt alle diese Fälle.
- Fehlercodes ohne eigenen Text (`bad_request`, `import_failed`, `bad_type`, `ppt_unsupported` u. a.) erscheinen nicht mehr als pauschales «liess sich nicht öffnen»: neue `ff.err.*`-Texte (de), Rückfall auf die Meldungen in `ff_api.php`, sonst der pauschale Text mit dem Code in Klammern.
- Fehlerprotokoll der `.cft`-Öffnung nennt zusätzlich den Verweis (ohne Dateiinhalt).

## [4.54.4] - 2026-12-17
### Fixed
- Vorlagenliste «mal alle drei Sets, mal nur eins» (Urs 17.12.): `templates.php` rief bei jedem Aufruf `Presentation::removeOrphanSlideTemplates()` auf, und das löschte die Arbeitskopien der Vorlagen-Sets aus FileForge, weil deren Besitzer `ff` nicht in users.json steht. Der nächste Neuaufbau (alle 60 s) öffnete sie wieder, der nächste Seitenaufruf löschte sie erneut. Arbeitskopien des Besitzers `ff` werden nie mehr als verwaist entfernt. Ursache gefunden durch ha-bkb (Lesebefund Biel).

## [4.54.3] - 2026-12-17
### Fixed
- Design › Schriftstile: die Vorschau rechnete den Zeichenabstand in Pixeln, Editor und Präsentation rechnen ihn als Teil der Schrifthöhe (em). Ein Wert von 0,5 sah in der Vorschau normal aus und gab auf der Folie einen halben Schrifthöhen-Abstand zwischen den Buchstaben (Urs 17.12., «Blockzitat / Illustration»). Die Vorschau rechnet jetzt in em, die Schrittweite ist 0,01, die Beschriftung nennt die Einheit. `ASSET_VERSION` 895. Bestehende Werte werden nicht verändert.

## [4.54.2] - 2026-12-17
### Added
- Design › Folienelemente: doppelte Kennungen werden mit einem Hinweis angezeigt («Doppelte Kennung: …»), denn sonst steht im Editor nur das erste Element mit dieser Kennung als Set-Platzhalter zur Verfügung (Urs 17.12.: «Bibelvers 2 ist nicht da»). `ASSET_VERSION` 894.

## [4.54.1] - 2026-12-17
### Security
- Set-Platzhalter-Auswahl: Wert und Name werden für HTML maskiert (die Namen stammen aus dem frei eingebbaren Design, Controller X-1); `setRole`/`logosRole` werden beim Speichern einer Folie auf `[A-Za-z0-9_]{1,40}` begrenzt, sonst entfernt. Rollen im Design werden klein gespeichert (X-2).

## [4.54.0] - 2026-12-17
### Changed
- Set-Platzhalter im Editor: die Auswahl kommt aus den Folienelementen des Designs des Sets (Name und Kennung wie auf der Design-Seite) statt aus einer festen Liste im Code (Urs 17.12.). Eigene Elemente wie «Zitat 3» sind damit als Platzhalter wählbar und liefern ihren Schriftstil. Nur ein Set ohne Folienelemente zeigt die eingebauten Rollen; eine schon gesetzte Rolle bleibt wählbar. Der Import füllt weiter die Kennungen, die er kennt (z. B. `heading1`, `scripture_ref`, `scripture_verse`, `list_item`); andere Elemente setzt man von Hand. `ASSET_VERSION` 893.

## [4.53.2] - 2026-12-17
### Fixed
- Vorlagenliste schwankte «je nach Laune» (Urs 17.12.): das Öffnen der grossen Sets (16–23 MB) ging über die Zeit, der Lauf brach ab und der Zwischenstand ging verloren, sodass mal nur ein Set, mal alle erschienen. Jetzt wird der Fortschritt nach jeder Datei gespeichert, die Zeitgrenze je Lauf ist 12 s mit Nachholen im nächsten Lauf, und der Lauf wird nicht mehr vorzeitig beendet (`set_time_limit` 120). Nach höchstens ein paar Neuladungen stehen alle Sets in der Liste und bleiben.

## [4.53.1] - 2026-12-17
### Fixed
- `ASSET_VERSION` 891 → 892: seit 4.47.1 wurden editor.js, design-editor.js u. a. geändert, ohne die Versionsnummer der Skriptadressen anzuheben; Browser zeigten die alten Dateien (kein Feld «Anführungszeichen»/«Aufzählungszeichen», Speichern-Korrektur 4.47.1 nicht wirksam). Ab jetzt laden alle die neuen Dateien.

## [4.53.0] - 2026-12-17
### Changed
- Vorlagen-Ordner (FileForge): Vorlagen sind nur noch Folien-Sets und kommen ausschliesslich aus dem gewählten Ordner. Jede .cfs im Ordner ist ein Set; keine Einzelvorlagen, kein Unterordner `Folien-Sets`. Neue und duplizierte Vorlagen werden direkt in den Ordner gelegt. Lokale Altbestände und freigegebene lokale Vorlagen mischen sich bei gewähltem Ordner nicht mehr unter; damit entfällt das Schwanken der Liste zwischen «viele Dateien» und «nur die Sets» beim Neuladen (Urs 17.12.).

## [4.52.0] - 2026-12-17
### Changed
- Anführungszeichen des Schriftstils nur zur Anzeige: der Editor schreibt die vom Stil ergänzten Zeichen nicht mehr in den gespeicherten Text (`quotesAuf`/`quotesZu` aus `Design::applyStyle`, `textOhneStilZeichen` beim Speichern). Ein späterer Stilwechsel gilt damit für alle Folien (Urs 17.12., Controller S-2). Schon gespeicherte Zeichen bleiben im Text stehen.

## [4.51.1] - 2026-12-17
### Fixed
- Aufzählungszeichen: das Zeichen steht in einfachen Anführungszeichen im CSS (doppelte schlossen das style-Attribut und liessen Rand und Einzug der Liste wegfallen; Controller B-1).
- Zurück/Wiederholen: gleiche Aktion auf zwei verschiedenen Folien kurz nacheinander verwirft die zweite nicht mehr (Schlüssel mit Folien-Id); ein abgebrochener oder fehlgeschlagener Schritt legt keinen leeren Eintrag im Verlauf ab (Controller S-1, S-1b).

## [4.51.0] - 2026-12-17
### Added
- Schriftstile (Design › Schriftstile): Feld «Aufzählungszeichen» (Punkt, Strich, Quadrat, Kreis, Haken, Pfeil, keines) für die Listenpunkte («- » im Text) von Textobjekten, die mit dem Stil verknüpft sind (Urs 17.12.: «bei Listenpunkt die Listenpunkte dazu»). Wirkt im Editor und in der Präsentation; die zeilenweise Listen-Animation zeigt weiter ihre eigenen Zeichen.

## [4.50.0] - 2026-12-17
### Added
- Textfeld mit Spalten (1–4, Abstand einstellbar; Eigenschaften › Text-Stil): der Text füllt die erste Spalte bis zur Höhe des Felds und läuft dann in die nächste über. Ohne feste Höhe werden die Spalten gleichmässig verteilt. Anzeige im Editor und in der Präsentation (CSS-Spalten); «Jede Zeile» einzeln animiert gibt es mit Spalten nicht. PPTX-/PDF-Export: nicht angepasst.

## [4.49.0] - 2026-12-17
### Added
- Schriftstile (Design › Schriftstile): Feld «Anführungszeichen» (keine, «…», "…", „…“). Das Zeichen kommt zum Text des verknüpften Textobjekts dazu, **wenn es noch nicht da ist** (vorn und hinten einzeln geprüft); von Hand gesetzte Zeichen bleiben, nichts wird doppelt (Urs 17.12.).

## [4.48.0] - 2026-12-17
### Changed
- Zurück/Wiederholen gilt auch für Übergang und Automatisch-weiter (auf mehrere Folien), «Beim Präsentieren überspringen», Folienname und «Vorlage anwenden» (Urs 17.12.: «Zurück und Wiederholen auf alle Arbeitsstufen»). Jede dieser Änderungen ist ein Schritt im Verlauf der Folien-Aktionen; nur die betroffenen Folien kommen aus dem Verlauf, übrige Folien behalten ihren heutigen Stand.
## [4.47.1] - 2026-12-17
### Fixed
- Folie wechseln während des Speicherns: der Editor schrieb den gespeicherten Stand in die danach geöffnete Folie zurück. Die Folie, auf die man klickte, zeigte dann den Inhalt der vorigen («auf die leere Folie geklickt, plötzlich Inhalt drin») und speicherte ihn beim nächsten Mal wirklich. Rückschreiben jetzt in die gespeicherte Folie (nach Id).

## [4.47.0] - 2026-12-16
### Changed
- Export, Import und «Hintergrund-Video vorbereiten» laufen über Task Manager und Prozess Manager des Hubs (Urs 16.12.: «Jeder Prozess eines Apps wandert in den Task Manager und von da in den Prozess Manager»). Kein eigener Prozessstart mehr (`exec … &`, `setsid`, `proc_open` losgelöst): `BackgroundJob::bestellen` ruft `api/tasks.php?op=lauf`, der Prozess Manager führt `scripts/run-export.php`, `scripts/run-import.php` und `scripts/vorbereiten.php` aus (Manifest `pm-laeufer.json`, Läufer `export`, `import`, `vorbereiten`). Der Lauf steht im Task Manager (App SlideForge) und ist dort stoppbar. Kann der Hub nicht, meldet das Fenster «Prozess Manager nicht verfügbar: …» (kein Rückfall).
- Ablage von Export/Import: `data/auftraege/<id>/` (Upload, Ergebnis, job.json) statt `data/jobs/`. Die Status-Abfrage zeigt einen Auftrag ohne Lebenszeichen (Lauf gestoppt/verloren) als gescheitert.
- Vorbereiten: der Läufer liest seinen Auftrag über den Schlüssel (nicht mehr über einen Pfad), meldet nichts mehr als «nur gemeldet» an den Task Manager und bricht bei SIGTERM (Stoppen im Task Manager) ab.
### Removed
- Eigene Warteschlange `data/jobs/` samt `BackgroundJob::spawn`/`cliPhpBin`. Offene Aufträge der alten Ablage werden nicht weitergeführt; der Takt (`hooks/takt.php`) löscht `data/jobs/` nach einem Tag, fertige Aufträge in `data/auftraege/` nach zwei Tagen.
### Hinweis zur Einrichtung
- `pm-laeufer.json` liegt in der App-Wurzel und muss im Installer-Paket stehen; die Läufer-Dateien in `scripts/` brauchen das Ausführungsrecht.

## [4.46.1] - 2026-12-15
### Fixed
- Import-Dialog (`#importDialog`) liegt ausserhalb von `.container.sf-set`: bekommt `sf-set`, damit die `.hub-admin-field`-Regeln aus `sf-ff.css` (24–34, 84) greifen. Andere Seiten/Dialoge mit `.hub-admin-field` (agenda, profile, templates, admin_settings, present_ribbon) liegen alle in `.sf-set`.

## [4.46.0] - 2026-12-15
### Changed
- Hub-Standards (Controller-Gegenprüfung Gruppe B): Startseite mit «Ribbon anpassen» (`customizeButton`) und Vorgabekürzeln (Ctrl+Alt+N/O/I); Agenda-, Profil- und Import-Seite mit `.hub-admin-field`/`.hub-toggle`/`.hub-list-tab` (Container `.sf-set`) statt nackter Label/Select; «Fusszeile» statt «Fußzeile».
- `hub-ribbon.css` und alle Hub-Bausteine kommen nur noch vom Hub (`hub_asset`); `sf_hub_asset()` ohne Rückfallpfad.
### Removed
- Mitgeführte Hub-Kopien: `assets/css/hub-ribbon.css`, `assets/js/hub-confirm.js`, `hub-float-dialog.js`, `hub-page-busy.js`, `hub-secure-delete.js`, `hub-split.js`, die tote `hub-user-menu.js` und `assets/vendor/hub/css/hub-kit.css`; tote Regeln `.import-opt-check`, `.profile-check-row`.

## [4.45.2] - 2026-12-15
### Added
- Vorlagen-Seite: zeigt die Zuordnung der Standardvorlage ins Leere (Datei in FileForge umbenannt/verschoben, lokale Vorlage weg), meldet «fehlt» mit Hinweis und bietet Admins «Als Standardvorlage zuordnen» (Auswahl aus den Folien-Sets der Liste; Backend: nur Admin, nur im Zustand «fehlt», ändert keine Datei). «Standardvorlage neu anlegen» gibt es nur, wenn keine Vorlage «Schlicht» in der Liste steht. Voreinstellung bleibt «Schlicht».

## [4.45.1] - 2026-12-15
### Fixed
- Standardvorlage ableiten: lokale Kopien, die schon in den Vorlagen-Ordner übernommen wurden (`data/tplstore/*.json` › `migrated`, `TemplateStore::migratedAll`), werden nie Standard; stattdessen gilt deren Ordner-Datei (Ref), auch wenn ihre Arbeitskopie noch fehlt (Id dann leer, Auflösung beim Lesen). Die Vorlagen-Seite meldet das dann nicht als «fehlt» und legt nichts neu an.
### Changed
- `defaultLayoutSetId` merkt sich auch «keine» je Anfrage; `Workspace::cleanup` holt die Ref der Standardvorlage einmal vor der Schleife.

## [4.45.0] - 2026-12-15
### Added
- Standardvorlage «Schlicht» als ausdrückliche Zuordnung `default_template` in data/config.json (FileForge-Ref oder lokale Id), gleich für lokale und Vorlagen-Ordner-Dateien, ohne in die .cfs zu schreiben. Anfangswert (nur abgeleitet): Folien-Set, das genau «Schlicht» heisst, Ordner-Datei vor lokaler Kopie. Geschrieben vom Update-Haken (`DesignMigration::standardvorlage`, eigene Erledigt-Marke) oder `scripts/migrate-design.php --standard=<Ref|Id> --run`.
- Vorlagen-Liste: ★ «Standard»; Umbenennen und Löschen der Standardvorlage lehnt das Backend ab (Feld fehlt zusätzlich); fehlt sie, meldet die Seite das und bietet Admins «Standardvorlage neu anlegen» (aus seed/layout-sets/schlicht, nur auf Knopfdruck).
- Design-Seite, Reiter Farben: «Palette übernehmen aus Hub-Set» (Farbrollen gleichen Namens aktualisieren, neue anlegen, nichts löschen, nicht Vorhandene melden; Rückfrage über HubConfirm; keine dauernde Verbindung).
### Changed
- Die Arbeitskopie der Standardvorlage wird vom Aufräumen (Workspace::cleanup) nicht mehr entfernt.
### Removed
- Marke `default_layout_set` in meta.json (Seed, Skripte, Presentation::markDefaultLayoutSet, Titelsuche mit `template_shared`); eine alte Marke gilt nur noch einmalig beim Ableiten des Anfangswerts.

## [4.44.3] - 2026-12-15
### Changed
- Hub-Dialogkomponente 2.127.0 nachgezogen: Doppelklick auf die Kopfzeile maximiert/stellt wieder her.

## [4.44.2] - 2026-12-15
### Fixed
- Farbwähler: `SfPalette` reicht `sets` und `defaultSetId` des Hubs (Hub 2.124+) durch und schreibt sie in `#hub-palette`; `HubColorPicker` zeigt damit überall (Editor, Design-Seite, Einstellungen) die Hub-Paletten mit Set-Auswahl und Trennlinien. Ein Cache ohne `sets` wird neu geholt; `brandColors` bleibt das Standard-Set. Eigene Iteration überspringt die Marker `sep`/`break`.
- Design-Seite: «Entfernen» bei Folienelementen fragt wieder über `HubConfirm.ask` (kein `window.confirm`).

## [4.44.1] - 2026-12-15
### Fixed
- Design-Seite: Reiter sind Links (`a.hub-list-tab`, wie settings_nav.php) statt Browser-Knöpfe, mit Pfeil-, Pos1- und Ende-Tasten (role=tablist/tab, aria-selected); Farben und Folienelemente als Tabelle mit einer Kopfzeile und ausgerichteten Spalten.
- Farbrollen eines Sets ohne gespeichertes Design: Text, Akzente und Hintergrund kommen aus den echten Farben der Layout-Folien (häufigste Textfarbe = Text, häufigster Hintergrund = Hintergrund), erst danach aus den globalen Textvorlagen.

## [4.44.0] - 2026-12-15
### Added
- Vorlagenliste: «Löschen» auch für Vorlagen im Vorlagen-Ordner. Die Datei kommt in den FileForge-Papierkorb (`app-file.php?action=delete`, wiederherstellbar), das Schreibrecht prüft FileForge als die Person; Arbeitskopie und Anzeigename werden aufgeräumt. Standardvorlage bleibt nicht löschbar.
- `scripts/migrate-vorlagen.php`: einmalige Übernahme bestehender lokaler Vorlagen je Person in den Vorlagen-Ordner (Probelauf, `--run`, Sicherung, Erledigt-Marke, überschreibt nie, Hub-Protokoll).

## [4.43.1] - 2026-12-15
### Fixed
- Vorlagenliste: Rechte je Vorlage statt Admin-Sonderweg. Umbenennen mit Bearbeitungsrecht (`Presentation::canEdit`), Freigabe und Löschen nur für die Besitzerin/den Besitzer; ein Admin ohne Freigabe kann fremde lokale Vorlagen nicht mehr löschen. Standardvorlage bleibt nicht löschbar.
- Fehler beim Ablegen neuer Vorlagen im Vorlagen-Ordner gehen ins Hub-Protokoll (`HubApp::log`).

## [4.43.0] - 2026-12-15
### Changed
- Einstellungen › Folienvorlagen: nur noch eine Liste der Vorlagen (Name mit Autospeichern, Art/Folienzahl/Grösse, Bearbeiten, Design, Duplizieren, Freigabe, Löschen; Standardvorlage markiert, nicht löschbar) und «Neue Vorlage» (Kopie der Standardvorlage). Art Folien-Set/Einzelvorlage folgt dem Inhalt.
- Der Vorlagen-Ordner wird unter «Allgemein» gewählt (eine Zeile, für alle Personen).
### Removed
- Reiter Textvorlagen, Vorlageelemente, Farben, Schriftarten (Design je Vorlage unter «Design»), Schreibwege von `TextTemplate`/`ElementLink` (Altdaten `text_templates.json`, `element_text_links.json` bleiben als lesende Quelle liegen), Zuordnung «Art/aus» und die Oberfläche «In Vorlagen-Ordner übernehmen», Import/Export (.chs) und «→ Set» auf der Seite, Ziehen zum Sortieren.
### Fixed
- Dubletten in der Vorlagenliste: dieselbe Datei in der Wurzel und in `Folien-Sets/` erschien zweimal; es zählt die im Unterordner.

## [4.42.7] - 2026-12-15
### Fixed
- `constants.php` nach `src/constants.php` verschoben: die neue Root-Datei fehlte im Paket des Hub-Installers (nur gelistete Pfade wie `src/`, `config.php`), `config.php` brach mit Fatal ab, die Rauchprobe gab HTTP 500 (4.42.6 auf Biel zurückgebaut).

## [4.42.6] - 2026-12-15
### Fixed
- Update-Haken: Konstanten in `constants.php` ausgelagert (von `config.php` und Haken gemeinsam geladen), `t()`/`I18n` im Haken geladen; die Design-Migration lokaler Sets bricht ohne `config.php` nicht mehr ab. Die Sicherung je Set wird verworfen, wenn die Migration vor dem Schreiben scheitert (keine Anhäufung bei jedem Update).

## [4.42.5] - 2026-12-15
### Fixed
- Update-Haken kippt das Update nicht mehr (4.42.4 endete auf Biel mit Exit 255): Start ohne `config.php` (keine Sitzung, keine Hub-Anmeldung, kein App-Schlüssel, keine Zeitzonen-Abfrage beim Hub, kein Schreiben in `data/` ausser der Migration), nur Konstanten und Autoloader; Fatal und Ausnahme werden zu Exit 0 mit kurzer Meldung vorne. Im Haken nie ein Hub-Aufruf (`SF_HAKEN`).

## [4.42.4] - 2026-12-15
### Fixed
- Design-Migration (Update-Haken und `migrate-design.php`) schreibt nichts mehr, was FileForge verfehlen kann: Sets mit FileForge-Bindung und die Marke `default_layout_set` bei ihnen bleiben unberührt; ihr Design wird im Speicher aus dem Altbestand abgeleitet und beim ersten Speichern auf der Design-Seite geschrieben (Arbeitskopie und FF-Datei). Migriert werden nur lokale Sets/Marken. Zählung `ffBound` statt `ffSaved`/`ffFailed`.

## [4.42.3] - 2026-12-15
### Changed
- Design-Migration: Sicherungen der meta.json liegen unter `data/backups/design/<set-id>/` statt neben dem Original. Fehlt die Standardvorlage (keine Marke, kein freigegebenes Set «schlicht»), meldet der Lauf das ins Hub-Protokoll (`design.migration.keine_standardvorlage`, Warnung); Exit bleibt 0.

## [4.42.2] - 2026-12-15
### Added
- Update-Haken `scripts/update-haken.php <von> <nach>` (Konvention des Hub-Installers, `AppInstaller::HAKEN`): führt nach dem Ersetzen der Dateien die fehlende Design-Migration aus, ohne Takt. Idempotent, Sicherung `meta.json.vor-design-<zeit>` vor dem Schreiben, Erledigt-Marke `data/migration/design-4.42.1.json` nur nach Lauf ohne Fehler; Fehler einzelner Sets oder nicht schreibbare `data/` kippen das Update nicht (Exit 0, Meldung, Hub-Protokoll).
### Changed
- Design-Migration als Klasse `DesignMigration` (`run`, `erledigt`, `markieren`); `scripts/migrate-design.php` (Probelauf/`--run`) und der Update-Haken rufen dieselbe Funktion. Die Standardvorlage wird vor dem Markieren ebenfalls gesichert.

## [4.42.1] - 2026-12-15
### Fixed
- Design speichern schreibt auch in die FileForge-Datei zurück (`Design::save` → `Workspace::save`, Antwort `ff`); die Seite meldet, wenn nur die Arbeitskopie gespeichert ist.
- Lesen schreibt nicht mehr: `Design::forSet` leitet das Design aus dem Altbestand nur im Speicher ab, `findDefaultLayoutSetId` setzt keine Marke. Aufbau und Marke sind die Migration `scripts/migrate-design.php` (Update-Schritt, Probelauf ohne `--run`, Sicherung der meta.json).
- Standardvorlage: Marke zählt auch nach Privatstellen, sonst nur die freigegebene Vorlage «schlicht»; kein beliebiger Ersatz mehr.
- Handformatierung: eine Feldliste (`Design::STYLE_FIELDS`) für Anwenden (PHP) und Vergleich (`linkedStyleId`, Bootstrap `designStyleFields`) inkl. Grossbuchstaben, Kapitälchen, Zeilenabstand, Zeichenabstand.
- Design-Seite: Farbwahl über HubColorPicker, Rückfragen über HubConfirm, Vorschau auf Palettenrolle «background», Formatknöpfe als Hub-Knöpfe, Bearbeitbarkeit nur aus der API-Antwort (`canEdit`), Fehlertext statt Fehlercode, `set` wie in der API geprüft.
- Publikumsansicht und Vorschaubild lesen Folien über `Presentation::getSlides` (mit Design).
- Stille Fänger melden an `HubFehlerLog`; Altbestand-Aufbau: Hintergrund verdrängt Rolle «Text» nicht mehr, Zitat-Stil mit freier id, bestehende Verknüpfung «Zitat» bleibt.

## [4.42.0] - 2026-12-15
### Added
- Design je Folien-Set (Backend E1/E2): Farbpalette, Schriftstile und Folienelemente liegen im Set (`meta.json` → `design`, reist in der .cfs mit). Neue Klasse `Design` (`forSet`, `save`, `resolvedStyles`, `applyToSlides`); fehlt der Block, wird er einmalig aus den globalen Textvorlagen, Element-Verknüpfungen und Rollen (inkl. Zitat und Bibelvers) aufgebaut.
- Text-Objekte tragen `styleId`; `Presentation::getSlides` überschreibt ihre Stilfelder aus dem Design des Sets (eigenes Set, zugewiesenes Set, sonst Standardvorlage), Änderungen der Vorlage ziehen in den Folien mit. Von Hand geänderte Schrift, Grösse, Farbe, Schnitt oder Ausrichtung löst die Verknüpfung.
- `public/design_api.php` (get/save, CSRF, Lesen/Bearbeiten nach Präsentationsrecht); Editor bezieht Stile und Palette aus dem Design.
### Changed
- Standardvorlage ist nicht löschbar und behält ihren Namen (Backend lehnt ab, Knopf fehlt); «Neue Vorlage» ist eine Kopie der Standardvorlage; `design` wird mit kopiert, exportiert und importiert.

## [4.41.4] - 2026-12-13
### Added
- PHP-Fehler (Fatal, nicht abgefangene Ausnahmen, gedrosselte Warnungen) landen im Hub-Protokoll (Ereignis `php.fehler`/`php.warnung`, Modul slideforge) über `HubFehlerLog` aus shared; eingebunden in config.php (nach dem Laden von shared), public/api.php und public/upload.php (eigene Exception-Handler melden zusätzlich). Setzt das neue shared und Hub 2.120.0 voraus; ohne die Klasse tut die App wie bisher.








## [4.41.3] - 2026-12-13

### Fixed
- Speichern (HTTP 500 «Allowed memory size exhausted» in CfsThumb): grosse Bilder werden für das Vorschaubild und beim Hintergrund-Entfernen nur noch dekodiert, wenn sie in den freien Arbeitsspeicher passen; sonst ohne Vorschau, kein Fatal.

## [4.41.2] - 2026-12-08

### Changed
- App-Vertrag (Installieren/Entfernen): gescheiterte Exporte/Importe und nicht gefangene Fehler stehen im Hub-Protokoll.

## [4.41.1] - 2026-12-08

### Changed
- ffmpeg/ffprobe kommen zuerst vom Hub-Dienst `ffmpeg` (Hub ≥ 2.86.0); die bisherigen Ordner sind nur noch Rückfall.

## [4.41.0] - 2026-12-06

### Fixed
- Kalender-Objekt lädt im SignForge-Player im Takt wirklich neu: Laufzeit nimmt bei gesetztem `window.SF_DATENFELD_URL` den Gastgeber-Vertrag (`?objekt=<id>&art=kalender` → `{ok, svg}`), neuer Haken `hooks/kalender.php` (signierter AppCall); Render-Haken liefert das Kalender-Skript mit. In SlideForge selbst bleibt es bei `kalender.php`.

## [4.40.2] - 2026-12-06

### Fixed
- PHP-Zeitzone kommt aus dem Hub (`api/zeitzone.php`, 10 Min Zwischenspeicher, Rückfall Europe/Zurich) statt aus dem Container (UTC); gilt für Datenfeld/DynText, Kalender und Haken.

## [4.40.1] - 2026-12-06

### Fixed
- «Bildschirme trennen»: Personen ohne Bearbeiten-Recht fragen die Anzahl nicht mehr ab (vorher 403 im 15-s-Takt).

## [4.40.0] - 2026-12-06

### Added
- Knopf «Bildschirme trennen» (Menüband-Reiter «Präsentation» im Editor, Gruppe «Geräte» im Präsentationsmodus; Icon, Mouseover mit Kürzel und Anzahl, Kürzel im Dialog «Ribbon anpassen» einstellbar): trennt alle Bildschirme, die diese Präsentation zeigen. Hub-Anzeigegeräte, die von SlideForge mit dieser Präsentation bespielt wurden (`<Präsentation>/geraete.json`), werden geleert; «Bildschirme» (SignForge «SlideForge live») wird ausgeschaltet. Nur mit Bearbeiten-Recht, Rückfrage nur bei verbundenen Bildschirmen, Knopf inaktiv ohne; Meldung «N Bildschirme getrennt». `geraet_api.php`: `trennen_zahl`, `trennen`.

## [4.39.10] - 2026-12-05

### Fixed
- Import: Folien mit Bibelstelle(n) (`verses`) und Stichworten (`text`), deren Layout nur Verse-Platzhalter hat («Bibelvers-Block»), ergaben eine leere Folie (die Stichworte hatten dort keinen Platz) plus Einzelvers-Folien. Jetzt zwei Folien: erst «Überschrift und Inhalt» mit Überschrift und Stichworten (und Bildern/Tabellen/Notizen), dann die Bibelstellen-Folie mit allen Versen (das kleinste Layout, das alle Verse aufnimmt, z. B. «Bibelstelle Block - 2 Stellen»; mehr Verse als Platzhalter → Folgefolien).
- Notizen einer Folie ohne sichtbaren Inhalt erzeugen keine leere Hauptfolie mehr, sondern hängen an der ersten Versfolie; Hinweis `folie_leer` für erzeugte Folien ohne Inhalt.

## [4.39.9] - 2026-12-05

### Changed
- Import: Eine Tabellenschrift je Präsentation: nach dem Aufbau aller Folien gilt die kleinste der angepassten Schriften (40…22 px, darunter Warnung `table_small`) für alle Tabellen und Fortsetzungsfolien; Zellenrand und Höhe werden dafür neu gerechnet, die Tabelle bleibt in der Fläche zentriert.
- Aufbauende Listen, die auf einem Titel-/Abschnittslayout (Untertitel als Textfeld) stehen, werden auf «Überschrift und Inhalt» gesetzt; Hinweis `liste_layout_ersetzt` nennt beide Layouts.

## [4.39.8] - 2026-12-05

### Fixed
- Import: Layoutname aus `slides[].layout` wird robuster aufgelöst (Unicode-NFC, Leerraum/NBSP, Gross-/Kleinschreibung, Umlaute als ae/oe/ue, Schlüssel «ueberschrift_und_inhalt» = «Überschrift und Inhalt», Aliase «Titel und Inhalt»/«Title and Content»); ein Treffer hat Vorrang vor jeder Heuristik. Standardlayout ist «Überschrift und Inhalt» (sonst erstes mit Titel- und Inhaltsrolle); seit 4.39.5 wählte der Rückfall durch das Untertitelfeld «Titel»/«Abschnitt». Aufbauende Listen fallen nie auf «Abschnitt», sondern auf «Überschrift und Inhalt». Layouts mit rollenlosem Inhaltsfeld (Set «Schlicht») geben dessen Lage und Schrift.
- Warnung `layout_unknown` nennt jetzt den gewählten Layoutnamen und das stattdessen genommene Layout.

## [4.39.7] - 2026-12-05

### Changed
- Zeitstrahl (neue Importe, `gap` gesetzt, ab drei Ereignissen): gleiche Kastenbreite ≤ (2 Plätze der Seite − `gap`), Kasten mittig auf dem Ereignis, Ereignisse gleichmässig zwischen halber Kastenbreite und Strahlende verteilt (kein Klemmen an den Rand, das die Kästen ineinander schob), Nachbarn einer Seite mindestens `gap` auseinander; unter 300 px Kastenbreite zwei Ebenen je Seite (nah/fern). Jahresbeschriftungen an der Achse, Kästen mit Abstand dahinter. Gleiche Rechnung in `sf-timeline.js` und `TimelineRenderer.php`; bestehende Zeitstrahlen unverändert.
- Import: Blöcke (Zeitstrahl, Tabelle, Bilder) in Layouts mit niedrigem Inhaltsfeld reichen bis 80 px über den unteren Rand (bisher nur die Feldhöhe → Zeitstrahl oben, untere Hälfte leer); der einzige Block ist in der Fläche unter der Überschrift zentriert. Das behebt auch die winzige Tabellenschrift (Tabellen bekamen nur ~100 px Höhe und fielen auf 12 px zurück): 7 Zeilen füllen jetzt ca. 700 px mit ca. 30 px Schrift.

## [4.39.6] - 2026-12-05

### Fixed
- `CHANGELOG.md` war in 4.39.5 versehentlich auf 19 Zeilen gekürzt: Verlauf wiederhergestellt.
- Zeitstrahl: Der grössere Abstand des Strahls zu den Kästen (Jahresbeschriftungen) gilt nur bei neuen Importen (`gap` gesetzt); bestehende Zeitstrahlen bleiben unverändert.
- `LayoutSet::applyLayoutToSlide(…, $legacyRanking)`: alte Vorrangregel (`primaryLogosRole`) bleibt auf Wunsch erhältlich; Editor und StudyForge-Import nutzen die Rollen-Rangfolge. (Die Logos-/Agenda-Importer rufen `fillSlideFromLayout`, nicht diese Funktion, und sind nicht betroffen.)

## [4.39.5] - 2026-12-05

### Changed
- Import: importierte Text-Objekte tragen die Rolle des Layouts (Überschrift → Titelrolle, Fliesstext/Liste → Inhaltsrolle bzw. Untertitel beim Layout «Titel»); `LayoutSet::applyLayoutToSlide` verteilt damit nach Rollen, nur Objekte ohne Rolle nach Lesereihenfolge (dort Aufzählungen zuletzt, nie als Titel). Aufbauende Liste ohne `layout`: Layout «Überschrift und Inhalt»; die Schrift der Liste wird nach dem Anwenden an die Fläche angepasst (56…32 px bei 1920 Breite), `[color]`-Absatzformat bleibt.

## [4.39.4] - 2026-12-05

### Changed
- Zeitstrahl-Import: `**fett**`/`*kursiv*` in Ereignistexten werden nicht mehr roh gezeigt (fetter Anfang → fetter Titel, übrige Zeichen entfernt); Beschriftungsgrösse so gewählt, dass kein Kasten über die Strahlhälfte hinausragt (bis 22 px, sonst Warnung `zeitstrahl_dicht`); einziger Block füllt die Inhaltsfläche, Strahl in der Mitte. Zeichner (JS und PHP): Feld `gap` (Mindestabstand der Kästen, Import 28 px) und Abstand des Strahls zu den Kästen wächst mit der Höhe der Jahresbeschriftungen (kein Hineinlaufen von «ca. 640»/«622/621» in die Nachbarkästen).
- Tabellen-Import: Schrift bis 40 px so gross, dass alle Zeilen in die Inhaltsfläche passen (bis 22 px ohne Warnung, darunter `table_small`), Zellenrand füllt die Fläche (Text vertikal mittig), Tabelle zentriert; Spaltenbreiten (ohne eigene Angabe) nach Textlänge (12–65 %).

## [4.39.3] - 2026-12-05

### Fixed
- Layout anwenden (Editor und Import, ein gemeinsamer Code `LayoutSet::applyLayoutToSlide`): Eine Folie mit nur einem Text («Abschnitt», «Titel») bekommt ihn in den ersten Titel-Platzhalter (document_title, heading1–5 vor Inhalten, Untertitel zuletzt) statt in den Untertitel; leere Platzhalter lassen keinen Platzhaltertext («Überschrift 1», «Untertitel») auf der Folie stehen (der steht nur in der Layout-Vorschau).

## [4.39.2] - 2026-12-05

### Changed
- Import (Haken und .cft): Folien mit ausdrücklich gewähltem Layout eines Folien-Sets (`layoutSet` oder Set-.cfs) laufen nach dem Aufbau durch denselben Codepfad wie das manuelle Zuweisen im Editor (`LayoutSet::findLayout` + `applyLayoutToSlide`): Inhalte in Lesereihenfolge auf die Rollen/Platzhalter (Titel, Untertitel, Bibelstelle, Inhalte …), Hintergrund, Schmuck, Schrift und Farben des Layouts, statt der eigenen Platzierung des Importcodes. Folien ohne gewähltes Layout, Einzelvorlagen und PPTX-Vorlagen unverändert.

## [4.39.1] - 2026-12-05

### Fixed
- Import (Haken und .cft): Folien mit ausdrücklich gewähltem Layout (`slides[].layout`) bekommen `layoutKey` und `layoutSetSlideId` des Layouts des Folien-Sets (`layoutSet` oder Set-.cfs), wie `LayoutSet::applyLayoutToSlide` sie beim Anwenden im Editor setzt; das Vorlagen-Panel markiert dann die passende Vorlage. Bei Rückfall auf das Standardlayout keine Markierung.

## [4.39.0] - 2026-12-05

### Added
- `import-studyforge`/.cft: ist `vorlage{ref}` ein Folien-Set (.cfs mit mehreren Layoutfolien, auch auf einem verbundenen Hub), wird die Datei als Arbeitskopie geöffnet (wie `TemplateStore`) und ihre Id als `meta.layout_set_id` der neuen Präsentation gesetzt: Menüband «Folien-Set», Vorlagenliste und Layouts stimmen. Einzelvorlage (eine Folie): wie bisher nur die Layout-Inhalte. Das Lesen läuft als die Person über FileForge; scheitert die Zuweisung, bleibt die Präsentation mit den Layouts und der Warnung `folienset_nicht_zugewiesen`.
- Beim Öffnen einer .cft zeigt ein kurzer Hinweis (HubConfirm) die Warnungen als Text (`ff.warn.*`): Layout nicht angewendet/unbekannt, Vorlagenwarnung, Liste ungültig usw. (bisher nur die Anzahl, still).

### Changed
- Klartext statt allgemeiner Meldung, wenn die Vorlage nicht gelesen werden kann (`template_denied`, `template_fetch_failed` mit `read_only`/`ref_unavailable`/`peer_timeout`/`unreachable`/`changed`, `template_too_large`, `template_invalid`, `layoutset_not_found`), in lang/de.php (du-Form).

## [4.38.3] - 2026-12-05

### Fixed
- Dateidialog (FileForge): `hub-files.js` wird mit der versionierten Hub-Adresse geladen (`sf_hub_asset`, wie die anderen Hub-Bausteine); ohne Version blieb ein altes Skript ohne «Freigaben» und «<Hub> (verbunden)» im Zwischenspeicher.

## [4.38.2] - 2026-12-05

### Added
- Ordner in verbundenen Hubs: `ziel.ref` (und damit das Ablegen beim Öffnen einer .cft) behält die Hub-Kennung; bei fremder Hub-Kennung (oder wenn die eigene nicht bekannt ist: `hub.refsHub`/`hub.publicHost`/Host von `hub.apiBaseUrl`) geht `action=create&folder=<ff:Hub:Ablage:Pfad/>` an FileForge statt `repo`+`dir` (nie in eine gleichnamige lokale Ablage); lokal unverändert.
- Beim Öffnen einer .cft werden die FileForge-Codes `read_only`, `changed`, `ref_unavailable`, `peer_timeout`, `unreachable`, `no_access`, `too_large` durchgereicht (Lesen und Ablegen) und als lesbare Meldungen gezeigt (`ff.err.*` in lang/de.php, du-Form), auch wenn `Workspace::open` mit dem Peer-Verweis scheitert.

## [4.38.1] - 2026-12-05

### Fixed
- `.cft` öffnen: Speicher (`sf_import_memory()`) wird vor dem Lesen von `folien.json` angehoben (Controller H1).

## [4.38.0] - 2026-12-05

### Added
- `.cft` (StudyForge) aus FileForge öffnen: ZIP mit `manifest.json` (`folienVersion` 1) und `folien.json` (= Nutzlast von `import-studyforge`, ohne `ziel`); SlideForge liest sie über FileForge als die Person, prüft sie (ZIP-Grenzen, `folien.json` bis 64 MB gezählt gelesen), ruft denselben Importcode wie der Haken und legt die .cfs im Ordner der .cft ab (Name = Titel, belegt → «Name (1).cfs», nie ersetzen). `hooks/open.php` und «Öffnen» (`ff_api` `open`) nehmen `.cft`; Fehler `cft_invalid`, `cft_version`, `cft_no_slides`, `peer_not_supported`.

### Changed
- Der Import des Hakens `import-studyforge` steht jetzt als Funktion `sf_import_studyforge()` in `src/StudyForgeImport.php` (Haken = nur Antwortrahmen); `PptxImporter::pruefeZip` und `FfFile::read` nehmen Grenzen als Parameter.

## [4.37.1] - 2026-12-05

### Added
- `import-studyforge`: `slides[].liste.farbe` (`#rrggbb`, Alias `slides[].farbe`) = Farbe des aktiven Listenpunkts statt Akzentfarbe; ungültig → Warnung `liste_farbe_invalid` und Akzentfarbe; übrige Punkte weiter zu 40 % abgeblendet.

## [4.37.0] - 2026-12-05

### Added
- `import-studyforge`: `slides[].liste:{punkte:[…≤30], aktiv:0-basiert|null}` (aufbauende Liste): Aufzählung im Inhaltsfeld des Layouts (Mehrfachrollen-/Slot-Logik wiederverwendet) bzw. im Textfeld, aktiver Punkt in der Akzentfarbe und fett, die übrigen zu 40 % abgeblendet (Schriftfarbe über den Hintergrund gemischt, als `[color=…]`), `aktiv` null = alle normal; ungültiger Index → alle normal + Warnung `liste_aktiv_invalid`; Titel = erste Markdown-Überschrift von `text`, dessen Aufzählung (Rückfall) wird ersetzt. Ohne `liste` unverändert.

## [4.36.3] - 2026-12-05

### Fixed
- Vorlagen-Ordner: Die Liste konnte leer werden (Biel 5.12. 10:48). Ursache (wahrscheinlich, nicht reproduziert): Seite und Liste frischen gleichzeitig auf, öffnen dieselben Arbeitskopien, ein Teil scheitert vorübergehend und überschreibt den Stand mit weniger oder keinen Dateien. Jetzt: eine Auffrischung je Person (Sperre), je Datei abgefangen, bei Fehler/Zeitgrenze bleibt der alte Stand der Datei und es wird nach 15 s erneut versucht; Fehler bei Folienzahl/Grösse werfen die Datei nicht aus der Liste («? Folien», Einzelvorlage).

## [4.36.2] - 2026-12-05

### Changed
- Vorlagen-Ordner: «Art» wird vorbelegt (mehr als eine Folie = Folien-Set, eine = Einzelvorlage; Unterordner «Folien-Sets» bleibt Set; ausdrückliche Zuordnung gewinnt), Dateiliste in Gruppen «Folien-Sets»/«Einzelvorlagen» mit Folienzahl und Grösse, Hinweis zum Übernehmen von Sets. Listen «Folien-Sets»/«Meine Folienvorlagen»: Gruppen «Im Vorlagen-Ordner» und «Noch nicht im Ordner»; lokale Einträge, die schon im Ordner liegen (übernommen oder gleichnamig), erscheinen nicht doppelt; ein Hinweis je Liste statt «FileForge» in jeder Zeile. Nichts wird gelöscht oder auseinandergenommen.

## [4.36.1] - 2026-12-05

### Changed
- Vorlagen-Ordner (Controller zu 4.36.0): Felder im Lab-Stil (`hub-admin-field`/`hub-admin-check`, Stilregeln in `sf-ff.css`, keine Inline-Stile), Zeile wird gezielt gespeichert (Status «speichert …/gespeichert», Liste bleibt, Ladezustand), Fehler der Übernahme als verständliche Texte (`ff.tpl_err.*`), Zeilen «überschreibt» sind nicht vorangekreuzt. `assign` nur für Dateien im gewählten Ordner, höchstens 500; die gemeinsame Arbeitskopie bekommt weder Titel noch fremde Zuordnung (Anzeigename nur in der Liste); `canUseTemplate` prüft den ACL-Eintrag einer Arbeitskopie beim Verwenden gegen FileForge (`Workspace::recheck`).

## [4.36.0] - 2026-12-05

### Added
- Vorlagen-Ordner in FileForge als Quelle der Wahrheit (Urs 5.12.): Ist ein Ordner gewählt, kommen Folien-Sets (Unterordner `Folien-Sets/`, Datei = Set, jede Folie = Layout) und Einzelvorlagen aus diesem Ordner (`TemplateStore`, Arbeitskopien über `Workspace`, alle Listen über `Presentation::listTemplatesForUser`/`LayoutSet::listForUser`); Änderungen werden über den üblichen Weg in FileForge gespeichert. Einstellungen › Vorlagen: Dateiliste mit Zuordnung je Datei (Art Folien-Set/Einzelvorlage/nicht verwenden, Anzeigename; automatisch gespeichert) und «In Vorlagen-Ordner übernehmen …» mit Vorschau (neu / überschreibt / schon übernommen): Stand der FolienSchmiede gewinnt, überschriebene Dateien kommen vorher nach `_vorher/`, nichts wird gelöscht. Freigeben und Löschen läuft über FileForge. `ff_api.php`: `template_items`, `template_assign`, `template_plan`, `template_migrate`. `Presentation::canUseTemplate` kennt Arbeitskopien aus FileForge (ACL-Eintrag). Ohne gewählten Ordner unverändert.

## [4.35.1] - 2026-12-05

### Fixed
- Layout anwenden / Folie aus Layout / Layout-Satz / Import-Befüllen: Platzhalter mit gleicher Rolle (zwei Inhalte, Vergleich, zwei Bibelstellen) werden alle übernommen statt nur der erste (`LayoutSet::dedupeLayoutObjects` legte gleiche Rollen zusammen, `applyLayoutToSlide`/`fillSlideFromLayout` füllten je Rolle nur ein Feld, `compactDuplicateTextObjects` verwarf zweiten Platzhalter mit gleichem Text). Gemeinsame Regel in `LayoutSet` (`placeholderOrder`, `placeholderSlots`, `sortReadingOrder`, nummerierte Rollen `…_2`), vom Haken `import-studyforge` mitbenutzt. Beim Ändern des Layouts einer Folie werden vorhandene Inhalte gleicher Rolle in Lesereihenfolge auf die Platzhalter verteilt, Überzähliges bleibt erhalten. `fillSlideFromLayout` nimmt je Rolle auch eine Liste von Texten.
- `import-studyforge`: PPTX-Layouts mit mehreren Textplatzhaltern liefern mehrere Inhaltsfelder; feste Grenze erzeugter Folien (500, 422 `limit` mit Hinweis, auch innerhalb einer Folie) und höchstens 20 000 Zierobjekte der Vorlage insgesamt (Controller H6).

## [4.35.0] - 2026-12-05

### Added
- `import-studyforge` (Layout aus Layout-Satz/.cfs): mehrfach vorkommende Rollen (Bibelstellen-Referenz/-Vers, Inhalte) als Platzhalter in Lesereihenfolge, nummerierte Rollen mit Vorrang; `slides[].verses` füllen Vers k in Platzhalter k, mehr Verse → weitere Folien mit demselben Layout, unbenutzte Platzhalter entfallen; `slides[].contents` für mehrere Inhaltsfelder; `layouts[].slots` ({verse, content}) in `layouts`, `cfs-vorlagen`, `vorlagen`. Platzhalterobjekte nach Positivliste bereinigt (`$textOk`), Füllung über `LayoutSet::mergePlaceholderObject`.

## [4.34.3] - 2026-12-05

### Changed
- `import-studyforge` (`layouts`, `cfs-vorlagen`, Auflösen von `slides[].layout`): Layout-Namen wie im Editor (`LayoutSet::slideLabel`: Beschriftung → layoutKey → Rolle; nur ohne alles Dateiname + Nummer), doppelte Namen « (2)», « (3)»; `layouts` liefert je Layout `{n, key, title}`.

## [4.34.2] - 2026-12-05

### Fixed
- `import-studyforge`: Closures `$failX`/`$decorOk`/`$bgOk` standen hinter `$layoutsAusFolien`/`$checkFileRef` und waren dort null → `layoutSet` und `vorlage.ref` scheiterten immer (500). Definitionen vor die Nutzer verschoben, alle `use`-Listen durchgesehen (Controller B1).

### Changed
- Zierobjekte fremder Vorlagen nach Positivliste: nur erlaubte Felder je Typ mit streng geprüften Werten, alles andere verworfen (Controller H1).

## [4.34.1] - 2026-12-05

### Changed
- Vorlagen (PPTX/.cfs/Layout-Satz): Zierobjekte nur der Typen rect/ellipse/shape/image/line, Objekte mit fremden Adressen und Hintergründe ausser Farbe/Verlauf/Asset werden weggelassen; Foliengrösse 100–20 000 px und höchstens 10:1; Auflisten (`cfs-vorlagen`): Fehler je Datei gefangen, Zwischendateien im Fehlerfall gelöscht, Byte-Budget 300 MB; klare Meldung bei ZIP-Grenzen (Controller H1–H5).

## [4.34.0] - 2026-12-05

### Added
- `import-studyforge`: `vorlage:{ref:"ff:…/Titel.cfs"}` (Vorlagen-.cfs aus FileForge als die Person, 100 MB, ZIP-Prüfung; jede Folie = ein Layout, Auswahl per Schlüssel/Beschriftung/Nummer, Medien mit Pixel-/Summengrenze) und Lese-Aktion `cfs-vorlagen` (Ordner-Verweis → .cfs-Dateien, optional mit Layouts). `CfsFile::vorlageLesen/vorlageMedien`.

## [4.33.1] - 2026-12-05

### Changed
- Vorlage (`PptxImporter::vorlage`): Medien in assets/ mit Pixelprüfung (12 000 px Kante, 100 MP) und Summengrenze 100 MB je Vorlage; Zeitgrenze 60 s; Grössen-Grenzen zählen die tatsächlich gelesenen Bytes (nicht die Angabe im ZIP-Verzeichnis). Controller V1/V2/V5.

## [4.33.0] - 2026-12-05

### Added
- `import-studyforge`: optional `vorlage` (PPTX/POTX als Base64, höchstens 30 MB, ZIP-Prüfung gegen Zip-Bomben/Pfad-Tricks), `layoutSet` (Layout-Satz von SlideForge, schliesst `vorlage` aus), `slides[].layout` (Name/Schlüssel, unbekannt → Standardlayout + Warnung) und `ziel` (neue .cfs in FileForge als die Person, Ordner werden angelegt). Aktionen nur lesen: `layouts` (Layout-Namen einer Vorlage), `vorlagen` (Layout-Sätze der Person + Import-Vorlagen). Ohne diese Felder unverändert.
- `PptxImporter::vorlage()` (Layouts, Hintergrund, Zierobjekte ohne Platzhalter, Titel-/Textfeld und Schrift je Layout) und `PptxImporter::pruefeZip()`; `Workspace::alsNeueDatei()` (aus `createNew` herausgelöst).

## [4.32.3] - 2026-12-04

### Changed
- Alle Aufrufe zum Hub (acl, logs, module-nav, fonts, palette, anzeige, tasks, cron-anstoss) gehen signiert mit dem App-Schlüssel (`AppKeyClient::hubHeaders`), die Person als `_ap` (Hub-Admin-Abfrage, Geräte). Kein Modul-Token mehr: `data/.hub-token` wird nicht mehr gelesen, kein `Bearer cfm_`; fehlt der Schlüssel, schlägt der Aufruf mit `no_app_key` fehl (Eintrag im PHP-Fehlerlog). Erstanmeldung des Schlüssels signiert mit sich selbst (`AppKeyClient::ensure` mit `signAs`).

## [4.32.2] - 2026-12-04

### Changed
- import-studyforge: Summengrenze je Folie: Tabellenzeilen + Zeitstrahl-Ereignisse höchstens 40, sonst 422 `limit` mit `hint` «bitte auf mehrere Folien aufteilen». Zeitstrahl belegt im Layout so viele Zeilen Höhe wie Ereignisse (mind. 6).

## [4.32.1] - 2026-12-04

### Changed
- import-studyforge: lesbare Grenzen je Folie, bei Überschreitung 422 `limit` mit `hint` «bitte auf mehrere Folien aufteilen»: Tabelle höchstens 25 Zeilen (inkl. Kopf), Blöcke (Tabellen + Zeitstrahl, ohne Bilder) höchstens 3, Zeitstrahl höchstens 12 Ereignisse (vorher 200 Zeilen/10 Tabellen/60 Ereignisse). Layout: Höhe der Blöcke nach Zeilen verteilt (Zeitstrahl = 10 Zeilen), Schrift aus der verbleibenden Höhe (9–40), keine Überlappung.

## [4.32.0] - 2026-12-04

### Added
- import-studyforge: `slides[].tables:[{caption, kopf, zeilen, colWidths}]` erzeugt Tabellen-Objekte (headerRow bei kopf; 200 Zeilen, 12 Spalten, 10 Tabellen je Folie, Zelle 2000 Zeichen) und `slides[].timeline:{events:[{jahr|label, text, title, sub}]}` ein Zeitstrahl-Objekt (60 Ereignisse, so viele zeichnen Editor und Renderer). Layout: Text oben, Tabelle/Zeitstrahl darunter füllend, Bilder ggf. im unteren Teil. Ohne die neuen Felder unverändert.

## [4.31.1] - 2026-12-03

### Fixed
- import-studyforge: memory_limit-Vergleich rechnet K/M/G um und senkt ein höheres Limit (z. B. 1G) nicht mehr auf 512M (Controller N1).

## [4.31.0] - 2026-12-03
### Added
- import-studyforge: `slides[].images:[{name, mime, data (base64), caption}]`. Bilder landen wie beim PPTX-Import in `assets/` der neuen Präsentation und als Bild-Objekt im Raster unter dem Folientext; `caption` als Textelement unter dem Bild. Nur jpeg/png/gif/webp (kein SVG), Inhalt per getimagesizefromstring geprüft, 8 MB je Bild, 20 je Folie, 12 000 px Kante, Körper max. 64 MB. Fehler 413 `image_too_large`, 422 `image_invalid`/`limit`. Ohne `images` unverändert.

## [4.30.1] - 2026-12-03
### Fixed
- import-studyforge: Textbereiniger entfernt nur noch Steuerzeichen (Cc, ausser Zeilenumbruch/Tab) und Surrogate; ZWJ/ZWNJ bleiben (Emoji-Sequenzen, persische Schrift).

## [4.30.0] - 2026-12-03
### Added
- AppCall-Haken `public/hooks/import-studyforge.php`: StudyForge legt per signiertem Aufruf eine neue Präsentation für die Person an (`{title, slides:[{n,text,notes,verses}], settings}` → `{ok,id,url}`). Je Folie ein Markdown-Textelement, Notizen, Bibelverse als eigene Folien (Titel = Stelle) oder Textblock; nur bekannte `settings`; Grenzen 500 Folien, 1 MB Text.

## [4.29.1] - 2026-12-02
### Added
- Kürzel «Neuer Zettel» (Strg+Alt+Z) auf allen Seiten mit `includes/header.php` (Übersicht, Einstellungen, Kalender, Bibel …): Hub-Baustein `hub-postit-key.js`, braucht Hub ≥ 2.54.0. Der Editor hat es über HubRibbon. ASSET 882.

## [4.29.0] - 2026-11-30

### Neu
- Einfügen › Medien › «Bibelvers»: Übersetzung wählen, Stelle eingeben (Kurzformen wie «Joh 3,16», «1Kor 13,4-7», ganze Kapitel «Psalm 23»), Vorschau, als Textobjekt einfügen (Versnummern klein, Stellenangabe darunter, beides abschaltbar; höchstens 60 Verse).
- Einstellungen › Bibeln (nur Admin): EPUB-Bibel ohne Kopierschutz hochladen (Kürzel, Name, bis 50 MB), Liste mit Anzahl Versen, Löschen. Der Volltext liegt in `data/bibles/<kürzel>.text.json` (Urs 30.11.: Lizenz ist Sache der Gemeinde); das Versverzeichnis für den Logos-Import entsteht dabei wie bisher.

## [4.28.4] - 2026-11-30

### Geändert
- Videos bis 500 MB statt 60 MB (Hintergrund-Video aus MediaForge meldete «Das Medium ist zu gross (max. 60 MB)»); wie MediaForge. Über 100 MB liegen sie beim Speichern als FileForge-Verweis neben der .cfs.

## [4.28.3] - 2026-11-30

### Neu
- «Waagrecht/Senkrecht spiegeln» auch für Formen mit Verlauf (Rechteck, Ellipse, Form; Urs 30.11.: «Wie spiegle ich das?» – «Ja bauen»): jeder Klick spiegelt den Verlauf (Winkel 360 − w bzw. 180 − w).

## [4.28.2] - 2026-11-30

### Behoben
- PowerPoint-Import: gespiegelte Formen mit Verlauf (Urs 30.11.: «Diese Fläche habe ich im Canva gespiegelt, scheinbar ging die Spiegelung durch das PPT nicht mit»): flipH/flipV spiegeln jetzt den Winkel des Verlaufs.

## [4.28.1] - 2026-11-30

### Behoben
- Text-Animation mit Listen (Urs 30.11.: «Bei dieser Folie werden die Listenpunkte nicht animiert, bei einer Text Annimation»): Der Listenpunkt (• ◦ ▪ bzw. «1.») ist ein eigener Teil und erscheint zusammen mit dem ersten Wort bzw. der Zeile, statt von Anfang an dazustehen.

## [4.28.0] - 2026-11-30

### Geändert
- «Speichern unter» und «Kopie speichern» fragen Ordner und Dateinamen in einem Dialog (Urs 30.11.: «Können wir den dateinamen nicht hier
  einbauen. Und Dateien überspeichern …»): Hub-Dialog HubFiles ohne iframe (Hub 2.46.0, FileForge 1.24.0) mit Namensfeld in der Fusszeile,
  bestehende .cfs im Ordner abgeblendet (Klick übernimmt den Namen), gibt es den Namen schon, Rückfrage «Datei ersetzen?».
- `ff_api.php` `save_copy`/`save_copy_only` mit `ueberschreiben: 1`: eine bestehende Datei dieses Namens wird ersetzt (Stand per stat,
  ersetzen wie beim Speichern; Schreibrecht prüft FileForge). Ohne das Feld wie bisher (belegt → «Name (1).cfs»).
- Älterer Hub oder Dialog im iframe (App unter anderer Origin, FileForge vor 1.24.0): wie bisher Ordner wählen, dann Namensabfrage.

## [4.27.3] - 2026-11-30

### Behoben
- Präsentation einfügen (.cfs) bringt die Medien mit (Urs 30.11.: «Kamen die Medien nicht mit?»): Verweise `asset:<datei>` der .cfs werden auf die Zielpräsentation umgeschrieben wie beim Öffnen, grosse Medien (über 100 MB, FileForge-Verweis in meta.external) werden als die einfügende Person aus FileForge dazugeholt.

## [4.27.2] - 2026-11-30

### Behoben
- Vorschau der Text-Animation (Reiter Effekte › Text, Urs 30.11.: «in der Vorschau startet es nicht sauber, sondern alle miteinander»): andere Objekte, die erst eingeblendet werden (Einblenden oder Text-Animation mit Anfang), stehen in der Vorschau nicht mehr von Anfang an da. Die ganze Abfolge zeigt «▶ Abspielen».

## [4.27.1] - 2026-11-30

### Behoben
- Effekte › Start: «Nach «X» ausgeblendet» steht jetzt auch zur Wahl, wenn X eine Text-Animation mit Ende hat (Animieren «Ende» oder «Beide»), nicht nur bei einem Ausblenden-Effekt. So laufen mehrere Texte der Reihe nach durch: der nächste beginnt erst, wenn der vorherige ausgeblendet ist. Urs 30.11.: «Die drei Texte sollen der Reihe nach durchlaufen, aber nicht gleichzeitig.» Das Ende braucht dafür eine Anzeigedauer; ohne sie blendet der Text erst vor dem Folienwechsel aus, und der Bezug gilt wie «nach vorherigem».
- Reihenfolge: ein solcher Bezug bleibt beim Verschieben erhalten (er zählt an der Stelle von X).

## [4.27.0] - 2026-11-30

### Neu
- Referenten-Ansicht › Gruppe «Geräte» › Umschalt-Knopf «Bildschirme» (mit Tastenkürzel einstellbar): An = die Präsentation geht auf die SignForge-Bildschirme, deren Ablauf den Baustein «SlideForge live» enthält; Aus = nur hier üben, nichts geht raus. Nur mit Bearbeiten-Recht. Der Knopf zieht bei jeder Live-Abfrage den Stand vom Server nach (SignForge schaltet beim Fensterbeginn einmal selbst an).
- Haken `hooks/live.php` für SignForge (signierter AppCall, ohne Person): `status` (laufende Präsentationen mit Leader-Person und Stand «Bildschirme»), `auto` (einmal je Fensterbeginn anschalten), `ticket` (Einmal-Ticket 120 s, an die Präsentation gebunden). `player.php` löst `sg_t` ein und öffnet die Zuschauer-Ansicht wie beim Hub-Ticket.

### Geändert
- Präsentation beenden (bzw. Neustart nach Absturz ohne Heartbeat) schaltet «Bildschirme» aus.

## [4.26.0] - 2026-11-30

### Neu
- Datenfeld «Uhr» › Darstellung Digital, Analog oder Studiouhr (wie die Uhren der Referenten-Ansicht): Analog mit Ziffern, Strichen und Zeigern in der Schriftfarbe, Sekundenzeiger in eigener Farbe; Studiouhr mit Ring aus 60 Punkten (füllt und leert sich je Minute), Marken bei 0/15/30/45 und Zeit in der Mitte. Gezeichnet mit `SfZeitwort.uhrZeichnen` im Editor, in der Präsentation und in SignForge gleich.

## [4.25.0] - 2026-11-30

### Neu
- Einfügen › Medien › «QR-Code»: Text oder Adresse eingeben (Web-Adressen werden mit HubUrl richtiggestellt), der Code wird als PNG in die Präsentation gelegt und als Bild eingefügt (`qr_insert.php`, phpqrcode, Fehlerkorrektur H; Rechte wie «Von URL»).

## [4.24.1] - 2026-11-30
### Changed
- Kalender › Format kompakter: Grösse/Farben nebeneinander, Schalter mit ihrer Farbe in einer Zeile, Rahmen in einer Reihe.

## [4.24.0] - 2026-11-30
### Added
- Kalender-Objekt: Schalter je Spalte «Feldname vor dem Wert» (z. B. «Thema: Josia»), in Tabelle und Agenda-Liste; Name = Überschrift der Spalte.

## [4.23.0] - 2026-11-30
### Added
- Kalender-Objekt: Breite je Spalte in % (leer = automatisch). Automatische Spalten richten sich nach dem Inhalt: Datum und Zeit werden nicht mehr gekürzt, lange Titel nehmen den Rest.

## [4.22.1] - 2026-11-30
### Fixed
- Kalender-Objekt: OfficeForge-Felder, die an einen ChurchTools-Dienst gebunden sind (z. B. Predigt), zeigen den Namen der eingeteilten Person statt ihrer CT-Nummer.

## [4.22.0] - 2026-11-30
### Added
- Kalender-Objekt: mehrere Kalender gemischt — OfficeForge-Kalender und beliebig viele iCal-Adressen (je Name und Farbe); «Kalenderfarben zeigen» färbt die Termine nach ihrem Kalender. Alte Objekte (eine Quelle) werden übernommen.

## [4.21.2] - 2026-11-30
### Changed
- Eigenschaften Kalender/Datenfeld: Seitenleiste über die ganze Breite, linksbündig; Überschrift «Kalender»/«Datenfeld»/«Webseite» statt «Formen»; ohne Adresse kein «0 Einträge gefunden» mehr neben dem Fehler.

## [4.21.1] - 2026-11-30
### Fixed
- Video springt beim Ausblenden der Folie nicht mehr auf den Anfang (Urs 30.11.: «Teilweise spulen die Videos am Ende der Folie wieder zurück»): Auch Video-Objekte (nicht nur der Hintergrund) werden erst zurückgespult, wenn die Folie weg ist — frühestens nach 2.5 s, bei längeren Übergängen nach deren Dauer. Läuft ein Video inzwischen wieder (z. B. SignForge-Vorlauf), wird es nicht gespult.

## [4.21.0] - 2026-11-30
### Added
- Hintergrund-Video vorbereiten (Urs 30.11.: «ja, das bauen wir so»): Beim Speichern merkt SlideForge für jedes Hintergrund-Video mit Ausschnitt/Zoom, Bildfilter, Spiegeln oder In/Out/Tempo eine fertige Wiedergabe-Datei vor (MP4 H.264, Folienformat bis 1920×1080, ≤ 30 fps, ohne Ton). Gerechnet wird im Hintergrund über den Hub-Takt (Haken-Kette, ein Auftrag zur Zeit, Fortschritt im Task Manager). Präsentation, Presenter und Gerät spielen dann diese Datei ohne Live-Effekte ab; Überlagerung und Objekte bleiben live, der Editor bleibt live. Ändern sich die Einstellungen, gilt bis zur neuen Datei wieder das Live-Rechnen. Medien › Hintergrund zeigt «Vorbereitet ✓ / wird vorbereitet / Fehler» mit «Neu vorbereiten». Die Datei kommt beim nächsten Speichern in die .cfs, solange die Paketgrenze reicht.
- Zeitleiste (Medien › Hintergrund und Video-Objekt): Bereich In–Out hervorgehoben, ziehbare Marker bei In und Out mit Zeit im Tooltip (Urs 30.11.: «Kannst du hier die In- und Out-Marker noch anzeigen?»).

## [4.20.13] - 2026-11-30
### Fixed
- Hub-Aussehen der Person (Urs 30.11.: «wird das Layout des Users (hier blau) nicht übernommen»): SlideForge im eigenen Tab (SignForge «Folie bearbeiten», direkter Link) zeigte Sand. Der Frühstart brach ohne Rahmen ab und kannte nur den serverseitig gemerkten Wert, der bisher nur nach einer Nachricht des direkten Hub-Rahmens gespeichert wurde. Jetzt liest SlideForge im Rahmen (auch verschachtelt in FileForge/SignForge) das aktuelle Paar aus dem Hub-Fenster und merkt es sich je Person (Server) und im Browser (localStorage); ohne Rahmen gelten diese Werte schon im ersten Bild.

## [4.20.11] - 2026-11-30
### Fixed
- Text-Animation «Anfang» (Urs 30.11., Café 47: «Der ist richtig eingestellt», Text blendet trotzdem aus): Wer einmal «Ende» oder «Beide» gewählt hatte, behielt nach dem Zurückstellen auf «Anfang» den dabei selbst angelegten Ausblende-Schritt (Verblassen bei Klick). Mit Auto-Weiter und auf dem Gerät lief er nach dem Anfang ab. Er wird jetzt beim Ändern der Text-Animation entfernt; bestehende Folien: Text-Animation einmal neu wählen.

## [4.20.10] - 2026-11-30
### Fixed
- Rahmen von Rechteck und Ellipse (Urs 30.11.: «Grüner Rahmen stimmt noch nicht»): Der Strich liegt in Präsentation und Gerät wie im Editor mittig auf der Kante des Objekts, nicht mehr ganz innen. Ein Rahmen am Folienrand bildet so wieder den Rand.
- Hintergrund in der Folie: wird an der Folie abgeschnitten (Unschärfe und Zoom ragen nicht mehr hinaus) und im Übergang nicht in jedem Bild neu gezeichnet (Urs 30.11.: «Übergänge ruckeln sehr stark»).
- Hintergrund-Video: Standbild (Bild bei In) statt Schwarz, bis das Video läuft, und ganz vorgeladen; beim Verlassen der Folie springt das Bild nicht mehr mitten im Übergang auf den Anfang (Urs 30.11.: «Erste Folien eines Sets flackern»).

## [4.20.9] - 2026-11-30
### Fixed
- Pfeiltasten im Filmstreifen (Urs 30.11.: «Ich konnte doch da mal mit der Pfeiltaste durch die Slides navigieren im Filmstreifen … geht nicht mehr»): Nach einem Klick in den Filmstreifen blättern ↑/↓/←/→ wieder die Folien, auch wenn rechts ein Reiter (z. B. Medien › Hintergrund) offen ist und der Editor den Fokus beim Neuzeichnen verschiebt. In Feldern, Reglern, der Video-Zeitleiste, Reitern und auf der Folienfläche behalten die Pfeile ihre Bedeutung.

## [4.20.8] - 2026-11-30
### Changed
- Folienübergang als Einheit (Urs 30.11.: «dass ALLES im gleichen Übergang angezeigt wird und nicht nur der Hintergrund»): der Hintergrund (Bild, Video, Farbe) liegt in der Folie und macht jeden Übergang (Überblenden, Schieben, Zoom …) zusammen mit allen Objekten. Das getrennte Aus- und Einblenden des Inhalts aus 4.20.6 entfällt.

## [4.20.7] - 2026-11-30
### Fixed
- Hintergrund im Folienrahmen: hgRahmenJs nimmt den gemessenen Kasten von `.slides` (getBoundingClientRect), damit Hintergrund und Inhalt genau dieselbe Fläche belegen (Urs 30.11.: «Der grüne Rahmen sollte den Rand bilden»).

## [4.20.6] - 2026-11-30
### Fixed
- Folienübergang «Überblenden» (Urs 30.11.: «Der Übergang ist chaotisch»): der Inhalt der alten Folie blendet in der ersten Hälfte aus, der Inhalt der neuen in der zweiten Hälfte ein; der Hintergrund überblendet durchgehend. Gilt in Präsentation, Presenter und Geräte-Wiedergabe (SignForge), andere Übergänge unverändert.
- Ausblende-Effekte ohne Klick: beim Verlassen der Folie kamen schon ausgeblendete Objekte während des Übergangs zurück; jetzt bleiben sie weg, und vorwärts spielen noch nicht gelaufene Ausblende-Effekte beim Wechsel ab.

## [4.20.5] - 2026-11-30
### Fixed
- Speichern mit grossen Videos (Biel 30.11.: HTTP 413 bei 125 MB): Grösse der .cfs wird vorab gerechnet (CfsFile::groesse). Über Grenze − 10 MB werden Videos aus der Medienverwaltung (mf:-Verweis) auf die Abspielfassung von MediaForge 1.9.0 verkleinert (gleicher Dateiname, nur .mp4); bleibt es über der Grenze, Meldung «Nicht gespeichert … wäre X MB, höchstens Y MB» mit den drei grössten Medien und Folie, ohne Hochladen. Grenze `paket_max_mb` in data/config.json, Vorgabe 100.
- Folienübergang: Hintergrund (Bild und Video) macht denselben Übergang wie die Folie (data-background-transition je Folie, je Richtung in/out nachgeführt); vorher überblendete reveal.js den Hintergrund immer, während die Folie schob. Hintergrund-Ebene im Folienkasten mit overflow hidden.

### Added
- Medien › Übersicht › «Aufräumen»: zweiter Schritt «Videos aus der Medienverwaltung verkleinern» mit vorher/nachher MB und Paketgrösse (api.php shrink_mf_videos, Hub-Log medien.verkleinert).
- Übersicht: Videos ohne Herkunft aus der Medienverwaltung als «Original (x MB)», über 20 MB mit Hinweis «gross – in die Medienverwaltung legen, dann kleine Fassung».

## [4.20.4] - 2026-11-30
### Fixed
- Speichern nach FileForge: statt pauschal «FileForge ist nicht erreichbar» die genaue Ursache (Zeitgrenze, Verbindung ohne Antwort, HTTP 413 zu gross, unvollständig angekommen, Fehler N von FileForge, Hub-Verbindung fehlt, Packen misslungen) mit Dateigrösse und Dauer; Antwort ohne JSON (502/504) mit Status.
- Hub-Log `speichern.fehler` (Aktion, Präsentation, Fehler, HTTP-Status, Byte, ms) bei jedem misslungenen Speichern.

### Changed
- Effekte › Text: «Richtung» der Text-Animation als Symbol-Schaltflächen (Pfeile hoch/runter/links/rechts) wie «Animieren» und «Schreibstil» statt Dropdown (Urs 30.11.).

## [4.20.2] - 2026-11-30
### Fixed
- **Hintergrund (Video/Bild/Farbe) ragte über die Folie hinaus** (Urs 30.11., Presenter «Live»): reveal.js legt `.backgrounds` über die ganze Fläche, die Folie steht skaliert darin. Neu `SlideRenderer::hgRahmenJs()` setzt `.backgrounds` auf den Folienkasten (Breite × Höhe × Skalierung, zentriert) in Presenter, Zuschauer-/Geräte-Ansicht, Vorschau, Export und Render-Haken.
- **«Medien nicht vollständig geladen (0/1)» trotz laufendem Hintergrund-Video**: gezählt wurde der Hintergrund der vorigen Folie (`.slide-background.present` ist bei `slidechanged` noch nicht nachgeführt). Jetzt `section.slideBackgroundElement`; `playing` zählt als bereit; Start-Folie über `Reveal.getCurrentSlide()`.

## [4.20.1] - 2026-11-30
### Fixed
- **Hintergrund-Video mit In/Out schwarz, «Medien werden geladen … (0/1)» hängt** (Urs 30.11., zweiter Anlauf): `asset.php` hielt die Sitzungssperre (`session_start()` in `config.php`) während der ganzen Auslieferung; die Bereichs-Anfrage für den Sprung auf In wartete dahinter. Jetzt `session_write_close()` nach der Rechteprüfung.
- Präsentation/Vorschau: Warten auf Medien endet nach 20 s mit Hinweis («nicht vollständig geladen»); Video ohne Bild (Codec fehlt, `MEDIA_ERR_SRC_NOT_SUPPORTED` oder `videoWidth` 0) wird gemeldet.
- Bühne: Hintergrund-Video ohne Bild/nicht lesbar → Standbild als Fläche und Meldung `vid_no_picture` statt Schwarz.

## [4.20.0] - 2026-11-30
### Added
- **Spiegeln** (Urs 30.11.: «Ja bau das noch ein bei Bilder und bei Video und auch bei den Hintergründen»): Befehle «Waagrecht spiegeln» (`spiegeln_h`, Vorgabe Ctrl+Alt+H) und «Senkrecht spiegeln» (`spiegeln_v`, Ctrl+Alt+V) als Umschalter (aria-pressed) im Menüband Einfügen › Spiegeln (neue Gruppe nach «Video», Kürzel im Dialog «Ribbon anpassen» einstellbar) und als Knöpfe in Medien › Bild (markiertes Bild/Video, bei Mehrfachmarkierung alle Bilder/Videos) und Medien › Hintergrund (Hintergrundbild und -video, bei mehreren gewählten Folien auf alle). Ohne Markierung wirkt das Menüband auf den Hintergrund.
  - Felder `spiegelH`/`spiegelV` (nur `true`) am Bild-/Video-Objekt und am Hintergrund; Speichern, Kopieren/Einfügen von Objekten, ein Rückgängig-Schritt; `apply_background_slides` nimmt sie als `felder`.
  - Darstellung: Bühne (Bild als gespiegelte Kopie vor Filter/Stil, Video-Standbild in `vidBildSzene`, Hintergrund per CSS über `ausschnittAufElement`), Vorschaubilder, Präsentation/Player/Geräte (`SlideRenderer`: SVG-transform am `<image>`, CSS-transform am Video/Standbild und an `.slide-background-content`; gespiegelt wird das sichtbare Medium nach Ausschnitt/Zoom, nie Rahmen, Überlagerung, Leiste oder Text). Gespiegelte Videos bekommen die eigene Bedienleiste statt der nativen.
  - PPTX: Export `flipH`/`flipV` am `a:xfrm` von Bildern, Import liest sie an Bildern (p:pic und Form mit Bildfüllung).
### Fixed
- Menüband: kleine Einträge (S, einzeilige Zellen, auch im Zeilenstapel) waren ohne Beschriftung gleich gross wie M/L (Regel 86 % traf auch einzeilige Zellen); einzeilige Zellen haben jetzt ein Symbol von 0,42 × Zellhöhe.

## [4.19.1] - 2026-11-30
### Fixed
- **Hintergrund-Video mit In/Out/Tempo blieb schwarz** (Urs 30.11., Biel, Folie 3): `asset.php` meldete `Accept-Ranges: bytes`, lieferte aber jede Anfrage als ganze Datei mit 200. Chrome hält das Video dann für nicht springbar; seit 4.18.1 springen Bühne (Standbild bei In), Präsentation/Abspielen (`videoJs`) und die Schleife Out → In ins Video, das blieb schwarz hängen. Jetzt liefert `asset.php` Byte-Bereiche (206, `Content-Range`, 416 bei ungültigem Bereich, ein Bereich je Anfrage).
- `videoJs`: In wird auf die Videolänge begrenzt (Länge − 0,05 s), Out ab Videoende entfällt — sonst Endlos-Springen zwischen Ende und In.
- **Medien › Bild begann bei «Schnellfilter»** (Zielzeile, Vorschau, «Ersetzen …»/«Ähnliche suchen …» nicht sichtbar): der Unterreiter scrollt selbst und behielt beim Neuzeichnen die Bildlauf-Stelle des vorher bearbeiteten Ziels. Bei anderem Ziel jetzt wieder oben.
### Changed
- **Ähnliche suchen …** bietet Bilder und Videos an (Urs 30.11.: «Wie suche ich nun ein Video, das ähnlich wie dieses Bild ist?»). Ein gewähltes Video ersetzt das Bildobjekt durch ein Video-Objekt an gleicher Stelle und Grösse (Drehung, Deckkraft, Ebene, Effekte bleiben; ein Rückgängig-Schritt); beim Hintergrundbild wird der Hintergrund zum Hintergrund-Video (Weg wie «Ersetzen» im Hintergrund).

## [4.19.0] - 2026-11-30
### Added
- **Ähnliche suchen …** (Urs 30.11.: zu einem Bild auf der Folie ähnliche Bilder finden und es damit ersetzen): Befehl `bild_aehnlich` im Menüband (Einfügen › Medien online, neben «Medien-Bibliothek», Kürzel im Dialog «Ribbon anpassen» einstellbar, ohne Vorgabe), Knopf in Medien › Bild (neben neuem «Ersetzen …»), in Medien › Hintergrund (Hintergrundbild, nicht Video) und in den Eigenschaften des Bilds. Aktiv bei genau einem markierten Bild bzw. ohne Markierung bei einem Hintergrundbild.
  - Öffnet die Medien-Bibliothek (`HubMedia.choose`, Hub ab 2.45.0) mit `aehnlich`: `mf:<id>` bei Bildern aus MediaForge, sonst das Bild selbst als Datei (über 15 MB oder ohne Bildtyp: per Canvas auf höchstens 2000 px Kante als JPEG). Ältere Hubs zeigen den gewohnten Wähler.
  - Der gewählte Treffer ersetzt das Bild über denselben Weg wie «Ersetzen» (Rahmen, Rückgängig), beim Hintergrund wie «Ersetzen» im Hintergrund (bei mehreren gewählten Folien auf alle).
  - Neuer Menüband-Befehl erscheint auch in angepassten Menübändern an seiner Standardstelle (Nachtrag-Regel von 4.18.1, `known`).

## [4.18.1] - 2026-11-29
### Added
- **Hintergrund-Video bearbeiten** (Urs 29.11., iPad, Folie «Programm - Erwachsene»: «Da kann ich aber nichts einstellen …» – «Das Video ist ein Hintergrund»): Medien › Hintergrund erkennt Hintergrund-Videos — Vorschau (Standbild bzw. Video), Name, «Ersetzen …», «Entfernen», Ausschnitt/Zoom (bestehender Hintergrund-Ausschnitt `background.ausschnitt`), Bildfilter (`background.bildFilter`), Zeitleiste In/Out mit «In hier»/«Out hier»/«Zurücksetzen» und Tempo (`background.vIn`/`vOut`/`vTempo`, dieselben Bausteine wie 4.18.0), Schleife (`background.loop`, false = einmal; fehlt = Schleife wie bisher).
  - Bühne: Hintergrund-Video steht als Standbild bei In (angehalten) mit Ausschnitt, Filter und Überlagerung; Standbild `poster` = Bild bei In.
  - Präsentation/Presenter/Zuschauer, Export-HTML, Render-Haken (SignForge): Filter/Ausschnitt über die Hintergrund-Regel (reveal.js), In/Out/Tempo über `videoJs` (Zeitfelder als `data-sf-hg-v-*` an der Folie, aufs reveal-Video übertragen), ohne Bedienleiste; Vorschaubilder und CFS-Vorschau mit Standbild, Ausschnitt und Filter.
  - Menüband «Ausschnitt bearbeiten», «In hier», «Out hier» wirken aufs Hintergrund-Video, wenn nichts markiert ist.
  - «Auf alle ausgewählten Folien anwenden»/Filter einfügen auf mehrere Folien gilt auch für Video-Hintergründe.
### Fixed
- **Neue Menüband-Befehle erschienen bei angepassten Menübändern nicht** (Gruppe «Video» im Reiter Einfügen fehlte): der Server trug den ganzen Katalog schon vor der Auslieferung in «known» ein, HubRibbon hielt neue Befehle darum für bekannt. Jetzt setzt der Server neue Katalog-Befehle an ihre Standardstelle (gleiche Regel wie Hub 2.43.3) und vermerkt sie erst danach; die Befehle von 4.18.0 werden einmalig nachgetragen (Layout-Feld `stand` = 3). Gilt auch für das Präsentieren-Menüband. Nichts wird zurückgesetzt.

## [4.18.0] - 2026-11-29
### Added
- **Video bearbeiten** (Urs 29.11.: «Zoomen und verschieben wie bei den Bildern. In- & Out-Marker setzen. Geschwindigkeit anpassen.» und «Kann man da auch Farbfilter darauf schmeissen, wie bei den Bildern?») — ohne Neuberechnung des Videos, wirkt auf der Bühne (Standbild), in Präsentation/Presenter/Zuschauer, Export-HTML und im Render-Haken (SignForge):
  - **Ausschnitt/Zoom/Verschieben** wie beim Hintergrund-Ausschnitt: Feld `ausschnitt {x, y, zoom}` am Video-Objekt, Rahmen in der Vorschau unter Medien › Bild, Zoom-Schieber, «Mitte», «Auf der Folie verschieben» (Ziehen, Mausrad, Pfeile, Esc/Enter).
  - **Farbfilter**: dieselben Bildfilter (`bildFilter`: Schnellfilter, Helligkeit, Kontrast, Sättigung, Unschärfe, Überlagerung) mit denselben Reglern, Filter kopieren/einfügen und «Format übertragen».
  - **In/Out**: Felder `vIn`/`vOut` (Sekunden), Zeitleiste mit Vorschau-Video in den Video-Eigenschaften (Reiter Format), Anzeige und Eingabe mm:ss,f, «In hier»/«Out hier»/«Zurücksetzen». Wiedergabe startet bei In, hält bei Out an bzw. springt mit «Wiederholen» zurück zu In. Standbild = Bild bei In.
  - **Tempo** `vTempo` 0,25–2 (Stufen 0,25/0,5/0,75/1/1,25/1,5/2 und frei), über playbackRate; der Ton bleibt an (Tonhöhe vom Browser korrigiert).
  - **Menüband**: Einfügen › Video mit «Ausschnitt bearbeiten», «In hier», «Out hier» (aktiv bei markiertem Video, Kürzel im Dialog «Ribbon anpassen» einstellbar, ohne Vorgabe).
### Fixed (Nachtrag nach Controller-Prüfung)
- **Bedienleiste bei Ausschnitt/Filter** (B1): Das Video liegt in einem eigenen Rahmen, Zoom und Filter wirken nur auf das Bild. Mit Ausschnitt oder Filter gibt es statt der Browser-Leiste (sie wurde mitgezoomt, mitgefiltert und aus dem Rahmen geschoben) eine eigene kleine Leiste (Abspielen/Anhalten, Zeit ab In) über dem Rahmen; Klick aufs Video schaltet Abspielen/Anhalten. Ohne Bedienleiste-Option und in Signage (SignForge) keine Leiste.
- **Standbild fehlgeschlagen** (B2): Statt «Standbild wird erstellt …» erscheint eine Fehlermeldung (Statuszeile, Medien › Bild mit Mouseover); Vorschau und Ausschnitt-Rahmen nehmen dann das Video selbst, «Ausschnitt bearbeiten» öffnet trotzdem (Masse aus den Video-Metadaten).

## [4.17.3] - 2026-11-29
### Fixed
- **Rahmen und Bilder mit breitem Rand greifen und skalieren** (Urs 29.11., Folie 2 nach PPTX-Import: Rechteck über die ganze Folie, Fläche «Keine», Kontur 30 px): Beim Ziehen an einem Griff setzte das Einrasten bei jedem Mausschritt die Aussenkante der Kontur als neue Objektkante — das Objekt wuchs je Schritt um die Konturbreite und wanderte nach links/oben, das Seitenverhältnis verbog sich. Jetzt rechnen Einrasten und Transformer mit der Objektkante ohne Kontur (`ignoreStroke`), die Griffe sitzen auf der Kante, die Kontur behält beim Ziehen ihre Breite (Grösse wird laufend eingebacken, auch gedreht und bei Mehrfachauswahl). Rastet eine Kante am Eckgriff ein, folgt die andere im Seitenverhältnis.
- **Formen ohne Füllung greifen** (Rechteck, Ellipse, Formen): Die Kontur ist immer greifbar, mit mindestens 10 Bildpunkten Trefferstreifen am Bildschirm (auch dünne Linien). Ein Klick ins Innere geht zum Objekt darunter (Bild im Rahmen bleibt wählbar); liegt darunter nichts, wird die Form gewählt; ist sie markiert, lässt sie sich auch im Inneren ziehen. Aufziehen eines Auswahlrechtecks beginnt im Inneren wie auf leerer Fläche.
- **Videos in Miniaturen** (Urs 29.11.: «Film wird nicht dargestellt, wenigstens ein Symbolbild hinein»): Filmstreifen, Folien-Wähler und Vorschaubilder zeigen Video-Objekte und Hintergrund-Videos als Standbild, sonst als graue Fläche mit Video-Symbol (vorher schwarz). Das Standbild erzeugt der Editor einmal aus dem Video (Bild nach 1 s) und legt es in die Präsentation (`poster`); die Präsentation nimmt es als `poster` des Videos.

## [4.17.2] - 2026-11-29
### Fixed
- **Bildrahmen auf der Bühne** (Urs 29.11., «Programm - Erwachsene.pptx» Folie 2: grüner Rahmen nur in der Miniatur): Konva.Image zeichnete den Rahmen vor dem Bild, das Bild deckte die innere Hälfte zu, die äussere lag ausserhalb der Folie. Neu zeichnet die Bühne das Bild zuerst und den Rahmen darüber, mittig auf der Kante (wie SlideRenderer und PowerPoint); der Rahmen wächst mit dem Zoom wie in Miniatur, Präsentation und Render-Haken.
- **Namen in Ebenen-Liste, Effekt-Reihenfolge und Start-Auswahl**: Textobjekte heissen nach ihrem reinen Text (Auszeichnung wie `[size=…]`, `[color=…]`, `**`, `++`, `~~` weg, Zeilen als Leerzeichen; Dynamisches Textfeld mit den Werten wie auf der Bühne). Bilder aus dem Import (`pptx_img2_966512` u. ä.) heissen «Bild» bzw. «Bild n» statt «2 966512».

## [4.17.1] - 2026-11-29
### Fixed
- **PPTX-Import Linien/Rahmen** (Urs 29.11., «Programm - Erwachsene.pptx» Folie 2: grüner Rahmen fehlte): `a:ln` an Bildern (`p:pic`, Formen mit Bildfüllung), Formen und Verbindungen wird übernommen — auch über `p:style/a:lnRef` aus den Linienstilen des Themes (phClr = Farbe des lnRef). Breite EMU → Folienpixel (mit Gruppenmassstab, vorher bei Verbindungen in Punkten), Farbe srgbClr/schemeClr über clrMap/Theme, Deckkraft als `#RRGGBBAA`, `noFill` = keine Linie. Formen ohne Füllung, aber mit Linie, fallen nicht mehr weg; Textrahmen mit Linie bekommen eine Fläche ohne Füllung mit Rahmen. Strichart (prstDash), Linienenden und abgerundete Ecken kennt SF nicht: Linie durchgezogen, eckig.
- PPTX-Import Absatzabstände `spcBef`/`spcAft` (Punkte oder Prozent) als leere Zeile passender Grösse zwischen Absätzen (nicht vor dem ersten, unter 4 px weggelassen).
- PPTX-/ODP-Export: Farben `#RRGGBBAA` werden ohne Deckkraft geschrieben statt als Ersatzblau.

## [4.17.0] - 2026-11-29
### Added
- **Dynamisches Textfeld** (Einfügen › Einbinden, Befehl `tool:dyntext`, Kürzel im Dialog «Ribbon anpassen»; Urs 29.11.): normales Textobjekt (`type: 'text'`, `dyn: true`, `dynTakt` Minuten) mit gleichem Editor und gleicher Formatierung, in dessen Text Marken stehen. Gespeichert als reiner Text im Feld `text`.
- Marken (Versatz N in Tagen): `{heute}` `{heute-1}` `{heute+1}` (TT.MM.JJJJ), `{datum[:lang|kurz|mittel][±N]}`, `{wochentag[:kurz][±N]}`, `{wann:±N}` (Heute/Morgen/Übermorgen, 3–6 Tage Wochentag, sonst «Do 4.12.»), `{zeit}`, `{jahr[±N]}`, `{kw[±N]}` (ISO), `{termin.wann|zeit|ende|titel|ort|datum}` (Termin des SignForge-Eintrags über den bestehenden Vertrag `SF_DATENFELD_URL?objekt=<id>` → `{termin}`; ohne Gastgeber leer). Wörter aus Einstellungen › Allgemein (`datenfeld_woerter`).
- Reiter Format: Knöpfe fügen Marken an der Schreibmarke ein (sonst ans Ende), Feld «Versatz (Tage)», Mouseover mit Beispielwert, Feld «Termin neu laden alle … Minuten». Beim Bearbeiten Marken als Chips (`contenteditable=false`), auf der Bühne der Wert (jede Minute neu; Termin = Beispieltermin).
- Präsentation/Zuschauer/Signage: `<span class="sf-dyn" data-sf-dyn>` mit Stand beim Darstellen, `DynText::runtimeJs` rechnet jede Sekunde nach (Zone des Servers, Mitternacht ohne Neuladen) und holt Termine im Takt. Text im Bogen und Text-Animation mit Teilen: Stand beim Darstellen. PPTX/ODP: Marken als Text (Stand beim Export, Termin leer).
- **Datenfeld-Quelle «Countdown»** (Urs 29.11.): Ziel «Täglich um HH:MM» (Wochentage wählbar, leer = jeden Tag; nach Ablauf `halten` Minuten das Ende, dann nächster Tag), «Fester Zeitpunkt» (Datum über `HubDatePicker.bindField`, Uhrzeit nach Lab-Kurzform `800` → 08:00, Ungültiges rot) oder «Beginn des Termins» (SignForge-Termin-Vertrag wie Quelle `termin`). Format hh:mm:ss, mm:ss, «T Tage hh:mm», «noch 5 Min.» oder eigene Vorlage mit `{t} {h} {m} {s} {hh} {mm} {ss} {gesamtmin}`. Bei 0: «00:00 stehen lassen», «Text anzeigen» oder «Feld ausblenden». Läuft sekundengenau im Gerät (`SfZeitwort.countdown`, Zone des Servers), in SignForge, SF-Präsentation und Editor-Vorschau. Feld `df.countdown {ziel, datum, zeit, tage, halten, format, vorlage, ende, endeText}`.
- Marke `{countdown:HH:MM[|mm:ss|hh:mm:ss|tage|min]}` und `{countdown:termin[|…]}` im Dynamischen Textfeld, Knöpfe «Bis HH:MM»/«Bis Termin» mit Uhrzeit und Format im Reiter Format.
### Changed
- Erklärtexte im Panel des Dynamischen Textfelds und im Datenfeld «Termin» nur noch im Mouseover (Urs «UI beachten!», Controller U1). Marken-Knopf ohne laufende Bearbeitung wechselt in die Bearbeitung und fügt am Textende ein (U2). Fehlt `sf-zeitwort.js`, meldet der Server `datenfeld.zeitwort_fehlt` im Hub-Log und das Gerät einen Konsolenfehler (U3).
- Gemeinsame Zeit-/Wort-Rechnung `public/assets/js/sf-zeitwort.js` (`SfZeitwort`) für Datenfeld-Laufzeit, Datenfeld im Editor und Dynamisches Textfeld (vorher zwei Kopien in `Datenfeld::runtimeJs` und `sf-datenfeld.js`). `SfMarkup.toHtml/linesToHtml(…, opts)` mit `opts.marken`; `SfRichEdit` setzt die Schreibmarke nie in einen Chip.

## [4.16.1] - 2026-11-29
### Fixed
### Security
- **PPTX/ODP-Import: XXE geschlossen** (Controller X1, besteht seit 1.0.0): XML-Teile wurden mit `LIBXML_NOENT` ohne `LIBXML_NONET` geladen; eine präparierte Datei konnte Serverdateien als Folientext auslesen oder Netzabrufe auslösen. Jetzt `LIBXML_NONET`, keine Entitäten, Teile mit `<!DOCTYPE`/`<!ENTITY` werden nicht geladen (PptxImporter, OdpImporter).
- **PPTX-Import: Textformat je Lauf** (Urs 29.11. «Importfehler», Canva «Programm - Erwachsene»: ganzer Text in der Schrift des ersten Laufs, Fliesstext 69 px fett grün, lief aus dem Kasten). Grösse, Farbe, fett/kursiv/unterstrichen/durchgestrichen je Lauf als Auszeichnung (`[size]`, `[color]`, `__`, `*`, `++`, `~~`); Grundformat des Textobjekts = Lauf mit den meisten Zeichen. Vererbung aus lstStyle, Layout-/Master-Platzhalter (auch Lage), Master `txStyles` bzw. `defaultTextStyle`; `normAutofit` fontScale/lnSpcReduction; Ausrichtung und Zeilenabstand vom Hauptabsatz (vorher galt das `algn` des letzten Absatzes, `just` wurde links); Prozent-Zeilenabstand × 1.2; leere Absätze behalten ihre Höhe; Innenabstände (lIns/tIns/rIns/bIns); Schriftnamen «… Italics»/«… Regular»; Theme-Farben und -Schriften aus clrMap/Theme; Aufzählung → «- ».
- **PPTX-Import: Formen ohne Füllung** wurden blaue Flächen (#3A6C8D), z. B. leere Canva-Textrahmen über Kästen: jetzt keine Füllung (bzw. Formvorlage `fillRef`), ohne Text weggelassen. Verläufe mit allen Farbpunkten, Deckkraft und Winkel; Text in gefüllten Formen geht nicht mehr verloren.

## [4.16.0] - 2026-11-29
### Added
- **Datenfeld-Quelle «Termin dieses Eintrags»** (`df.quelle = 'termin'`, SignForge-Plan 0.3.6, Urs 29.11.: «Morgen BibleStudy», «Heute Mitgliederversammlung»). Einstellung **Vorlage** (`df.termin.vorlage`, Vorgabe `{wann} {zeit} · {titel}`, höchstens 300 Zeichen, mehrzeilig), Platzhalter `{wann} {zeit} {ende} {titel} {ort} {datum}`. SlideForge holt keine Daten: den Termin liefert der Gastgeber (SignForge) über `window.SF_DATENFELD_URL?objekt=<id>` als `{termin:{titel, beginn, ende, ort, ganztag}|null, fehler}`; `termin:null` → Feld leer, bei Fehler bleibt der alte Stand. Abruf im Takt (Vorgabe 5 Min.).
- `{wann}` im Gerät gerechnet (Zone des Servers, wie Uhr/Datum), jede Sekunde neu, wechselt ohne Abruf: läuft gerade → «Jetzt», gleicher Tag → «Heute», +1 «Morgen», +2 «Übermorgen», +3…+6 Wochentag, sonst Kurzdatum «Do 4.12.»; ganztägig nie «Jetzt», sondern «Heute» bis und mit letztem Tag. `{zeit}`/`{ende}` HH:MM (ganztägig leer), `{datum}` Kurzdatum. Doppelte Leerzeichen und leere Zeilen fallen weg.
- **Wörter pflegbar** in Einstellungen › Allgemein, Abschnitt «Datenfeld: Wörter für Termine» (Config `datenfeld_woerter`: Jetzt/Heute/Morgen/Übermorgen, Wochentage lang und kurz, Vorgabe Deutsch, leer → Vorgabe). Am Platzhalter `data-sf-df-vorlage`, `data-sf-df-woerter` (JSON), `data-sf-df-tz`; im Editor über `SF_BOOTSTRAP.dfWoerter`.
- Editor: Vorschau mit Beispieltermin (morgen 19:30–21:00 «BibleStudy»), Hinweis «Text kommt vom Termin des Ablauf-Eintrags in SignForge», Knöpfe zum Einfügen der Platzhalter (Erklärung im Mouseover). `hooks/datenfeld.php` gibt für `termin` immer `zeilen:[]`.

## [4.15.0] - 2026-11-29
### Added
- **Datenfeld** (`datenfeld`, Einfügen › Gruppe «Einbinden» › «Datenfeld», Befehl `tool:datenfeld`, Kürzel im Dialog «Ribbon anpassen»; SignForge-Plan G5 «Lebende Inhalte», `_berichte/signage/plan-durchbau-2026-11-29.md`). Ein Textfeld, dessen Zeilen aus einer Quelle kommen: **Termine** (OfficeForge-Kalender, Zeitraum heute/diese Woche/nächste N Tage, Anzahl, Liste «Mi 19:30 Titel» oder nächster Termin), **Geburtstage** (Adressbücher in OfficeForge, heute/diese Woche, «Vorname Name» oder nur Vorname; Hinweis in der Oberfläche, dass sie öffentlich gezeigt werden), **Uhr** (24 h, mit/ohne Sekunden), **Datum** (lang, kurz TT.MM.JJJJ, mit Wochentag), **Wetter** (Open-Meteo ohne Schlüssel, Ort per Ortssuche → Koordinaten, heute/morgen, Symbol, Ort zeigen). Format wie Text: Schrift (SfFontSelect), Grösse, Farbe (HubColorPicker), fett/kursiv, Ausrichtung, vertikal, Zeilenabstand. Felder `df`, `dfFormat`; Normalisierung gleich in `src/Datenfeld.php` und `public/assets/js/sf-datenfeld.js`.
- **Rechte**: Termine und Geburtstage holt der Server per AppCall an OfficeForge (`hooks/calendar-app.php`, `hooks/contacts-app.php`) **mit einer Person**; OfficeForge entscheidet. Editor-Vorschau: angemeldete Person, Einstellungen aus der Anfrage (Bearbeiten + CSRF). Kein Stempel, keine Person am Objekt (Controller D1/D2, Entscheid Entwickler mit General-Go Urs).
- **Haken für andere Apps** `public/hooks/datenfeld.php` (nur signierter AppCall): POST `{"df": {…}}`, Person im signierten Pfad (`_ap`) → `{ok, zeilen[], fehler, fehlerText}`.
- **Wiedergabe**: Platzhalter `div.sf-df` mit `data-sf-df` (Quelle), `data-sf-df-id` (Objekt-ID), Uhr/Datum `data-sf-df-tz`/`-sek`/`-fmt`, sonst `data-sf-df-takt` (Minuten). Laufzeit `Datenfeld::runtimeJs` (im `runtimeJs` des Render-Hakens, ohne Inline-Handler): Uhr/Datum jede Sekunde im Gerät; Daten nur, wenn die Gastgeber-Seite `window.SF_DATENFELD_URL` setzt (GET `<URL>?objekt=<id>` → `{zeilen, fehler}`), beim Erscheinen und im Takt; Ersetzen nur bei geändertem Text.
- api.php: `datenfeld_daten` (Vorschau, Bearbeiten + CSRF), `datenfeld_kalender`, `datenfeld_buecher`, `datenfeld_orte`. Zwischenspeicher Termine 5 min, Geburtstage 60 min (nur Name und Tag/Monat), Wetter 30 min (`KalenderQuelle::mitSpeicher` jetzt öffentlich mit wählbarer Haltedauer).
- PPTX/ODP lassen das Datenfeld weg (wie den Kalender).

## [4.14.2] - 2026-11-29
### Added
- Sprung an eine Folie beim Öffnen: `index.php?open=<ref>&folie=<Kennung>` öffnet die Präsentation an der Folie mit dieser `id` (sonst `i<Position>`). Für SignForge «Folie bearbeiten». Rechte prüft das Öffnen wie bisher (FileForge). Urs 29.11.

## [4.14.1] - 2026-11-29
### Added
- Medien › Hintergrund › Ausschnitt: «Position kopieren» / «Position einfügen» (x/y/Zoom). Einfügen auf die aktuelle Folie oder, bei mehreren markierten Folien, auf alle (ein Rückgängig-Schritt). Urs 29.11.

## [4.14.0] - 2026-11-29
### Added
- **Kalender-Objekt** (`kalender`, Einfügen › Gruppe «Einbinden» › «Kalender», Befehl `tool:kalender`, Kürzel einstellbar; Plan `_berichte/slideforge/plan-import-plugins-kalender-webseite-2026-11-29.md`, Häppchen 1 und 2). Felder `quelle {art ical|of, url, kalender[]}`, `darstellung` tabelle|liste|monat, `spalten [{feld, titel}]` (datum, zeit, ende, titel, ort, beschreibung, kategorie, kalender, `f:<OF-Feld>`; höchstens 8), `zeitraum {art heute|woche|tage|monat|naechster_monat, tage}`, `maxEintraege`, `filter {kategorie, stichwort}`, `kalFormat` (Datums-/Zeitformat, Schrift, Kopfzeile, Zeilen abwechselnd/Linien, Heute, Wochenende, Kategorie-Farben, Rahmen, Leertext), `takt` (Minuten, Vorgabe 5, mindestens 1). Normalisierung gleich in `KalenderRenderer::normalize` und `sf-kalender.js`.
- **iCal**: `src/KalenderQuelle.php` holt über `AussenAbruf::laden` (10 s, 5 MB, ≤ 3 Weiterleitungen) nur `text/calendar`/`text/plain` mit `BEGIN:VCALENDAR`; eigener Parser (Zeilenfaltung, Parameter, TZID/UTC/DATE, Windows-Zonennamen, DURATION, RRULE DAILY/WEEKLY/MONTHLY/YEARLY mit INTERVAL/COUNT/UNTIL/BYDAY inkl. Ordnungszahl/BYMONTHDAY/BYMONTH, EXDATE, RECURRENCE-ID, abgesagte Termine weg). Zwischenspeicher je Quelle 5 min in `data/cache/kalender`, bei Fehler gilt der letzte Stand.
- **OfficeForge-Kalender** (Entscheid Urs 29.11.: über den Systembenutzer): AppCall im App-Kontext an OF `/hooks/calendar-events.php` (`action=calendars` und Termine mit `fields`); Mehrfachwahl der geteilten Kalender, Feldzuordnung je Spalte aus Kernfeldern und `fieldSchema`, Kalenderfarbe als Kategorie-Farbe. Gleicher Zwischenspeicher.
- **Darstellung** serverseitig als SVG (`src/KalenderRenderer.php`): Tabelle, Agenda (Datumsköpfe) und Monatsansicht (Mo–So, «+n weitere»). Editor zeigt dasselbe SVG als Bild (api.php `kalender_daten`, Leserecht), Knopf «Aktualisieren», Hinweis «Stand HH:MM»; `kalender_of_liste` für die OF-Kalender.
- **Wiedergabe** (Präsentation, Zuschauer-Ansicht/Abspielen, Vorschau): SVG inline, Nachladen im Takt per `public/kalender.php` (Rechte wie asset.php); bei Fehler bleibt der alte Stand. Vorschaubilder nur aus dem Zwischenspeicher.
- Format übertragen nimmt `kalFormat` mit. PPTX/ODP: Kalender wird weggelassen.

### Security
- **Controller B1 (Kalender aus OfficeForge):** `kalender_of_liste` und `kalender_daten` mit frei gesendetem `objekt` (Vorschau ungespeicherter Einstellungen) nur mit Recht Bearbeiten + CSRF; mit Leserecht nur das gespeicherte Objekt (`objektId`). Der Editor sendet `objekt` nur mit Bearbeiten-Recht. OfficeForge 2.90.2 liefert dem App-Aufrufer nur Kalender, die Menschen dem Systembenutzer freigegeben haben.

## [4.13.2] - 2026-11-29
### Security
- **Controller Befund 1 (4.13.0 Webseite):** Host der Adresse streng geprüft (keine Zugangsdaten, kein «\\»/«%», nur a–z 0–9 . -), damit PHP und Browser denselben Host lesen; das Laufzeit-Skript vergleicht mit allen eigenen Hosts und dem serverseitig gelesenen Host und nimmt allow-same-origin sonst weg; die Editor-Vorschau bekommt nie allow-same-origin.

## [4.13.1] - 2026-11-29
### Changed
- Reiter Text: «Animieren» (Beide/Anfang/Ende) und «Schreibstil» (Zeichen/Wort/Zeile) als Kacheln mit Symbol und Namen statt Auswahllisten (Urs 29.11.).

## [4.13.0] - 2026-11-29
### Added
- **Webseiten-Objekt** (`webseite`, Einfügen › neue Gruppe «Einbinden» › «Webseite», Befehl `tool:webseite`, Kürzel einstellbar): Adresse eingeben, die Seite läuft in Präsentation, Zuschauer-Ansicht, Abspielen und Signage live als iframe. Felder `url` (Hub-Baustein HubUrl, nur http/https), `zoom` 25–200 %, `ausschnitt {x,y}` (Verschiebung in px der Seite), `takt` (Neu laden in Minuten, 0 = nie), `interaktiv` (Signage immer aus), `sandbox {formulare, popups}` (Vorgabe aus). Normalisierung gleich in `src/Webseite.php::normalize` und editor.js `normWebseite`.
- Wiedergabe: `<iframe sandbox="allow-scripts allow-same-origin …" referrerpolicy="no-referrer">`; liegt die Seite auf dem Host von SlideForge/Hub, ohne `allow-same-origin` (Server und nochmals im Browser). Zoom per `transform:scale` mit vergrössertem iframe, Ausschnitt per Verschiebung im Rahmen mit `overflow:hidden`, nicht bedienbar = `pointer-events:none`. Das Laufzeit-Skript (`Webseite::runtimeJs`, auch im `runtimeJs` des Render-Hakens) setzt `src`: aktuelle Folie sofort, übrige `loading=lazy`; Neu laden im Takt. Vorschaubilder und Geister-Folie zeigen ein ruhiges Feld statt iframe.
- Prüfung «einbettbar?»: api.php `webseite_pruefen` (Bearbeiten + CSRF) holt die Kopfzeilen und wertet `X-Frame-Options` und CSP `frame-ancestors` aus (CSP geht vor; http-Seite in https = blockiert) → `{einbettbar ja|nein|unbekannt, grund, endUrl}`. Editor prüft beim Eingeben der Adresse und auf Knopfdruck; die Bühne zeigt ein Feld mit Globus, Host, Adresse und Zustand, der Reiter Format eine kleine, nicht bedienbare Live-Vorschau.
- **`src/AussenAbruf.php`**: gemeinsame Stelle für Abrufe nach aussen mit harten Grenzen (nur http/https, keine Zugangsdaten in der Adresse, DNS A/AAAA und Sperre Loopback/privat/link-local/Metadaten/CGNAT 100.64/10/fc00::/7/fe80::/10 u. a., Verbindung nur zur geprüften IP per CURLOPT_RESOLVE, Weiterleitungen selbst und je neu geprüft, höchstens 3, Gesamtzeit 5 s, Grössengrenze). Für den iCal-Abruf des Kalenders vorgesehen.
- PPTX-Export: Webseite als Rahmen mit der Adresse als Hyperlink.
### Changed
- «Von URL» (UrlMediaImporter) holt über `AussenAbruf` (weiter nur https:443); bisher zweiter DNS-Aufruf beim Laden und relative Weiterleitungen ohne Pfad.

## [4.12.2] - 2026-11-29
### Changed
- Reiter Text: Die zwei Start-Felder heissen «Einblenden – Start» und «Ausblenden – Start»; «Ohne Platz» heisst «Automatisch (nach Anzeigedauer bzw. vor dem Folienwechsel)» (Urs 29.11.: «Hä?»).

## [4.12.1] - 2026-11-29
### Removed
- **Menüband-Knöpfe «Icons» und «Cliparts»** (Einfügen › Online-Medien, Befehle `media:iconify`/`media:openclipart`): Sie öffneten seit 4.3.0 nur die Medien-Bibliothek mit Vorauswahl Stock Iconify bzw. OpenClipart; dasselbe geht über «Medien-Bibliothek» › Stock. Handler, Symbole und Sprachschlüssel sind weg. Gespeicherte Menübänder, «known»-Listen und Tastenkürzel verlieren die beiden Kennungen still (`RibbonLayout::REMOVED_IDS`). Die Gruppe «Online-Medien» behält «Medien-Bibliothek» und «Von URL». Bestehende Iconify-Objekte bleiben einfärbbar («Iconfarbe»).
### Changed
- **Icons aus «Medien-Bibliothek» › Stock Iconify** sind beim Einfügen einfärbbar wie früher über «Icons» (`iconId`/`iconColor`, Startfarbe erste Markenfarbe, 128 px): MediaForge meldet die Herkunft (`herkunft.quelle` iconify im Info-Haken), `MfMedium::read` reicht sie als `quelle` weiter, upload.php antwortet bei SVG mit `iconify`. «Als Hintergrund» unverändert.

## [4.12.0] - 2026-11-29
### Fixed
- **Auto-Weiter zählte ab Folienstart statt ab Ende der Effekte:** Bei Folien ohne Klick-Schritte (nur Texte «Mit/Nach vorherigem») wechselte die Folie nach der Auto-Zeit ab Folienstart, und das Ende eines «Beide»-Textes startete «zum Wechsel», oft mitten im eigenen Anfang (Urs: 3 s gingen nicht, 5 s schon). Jetzt wechselt die Folie die Auto-Zeit nach dem Ende aller Einblendungen ohne Klick (samt Verzögerungen und Ausblenden ohne Klick); auch der erste Klick-Schritt wartet auf die Texte ab Folienstart. Ein Ende «zum Wechsel» beginnt nie vor dem Ende des eigenen Anfangs.
### Added
- **Ausblenden als eigener Eintrag in der Reihenfolge:** Jedes Objekt mit Ausblenden (auch das Ende einer Text-Animation) hat im Reiter Effekte › Reihenfolge einen Eintrag «<Name> – Ausblenden», ziehbar wie die übrigen, eigener Löschen-Knopf. Start «Beim Klicken | Mit vorherigem | Nach vorherigem» und Verzögerung im Reiter Ausblenden bzw. im Reiter Text («Ende»). Ohne Klick läuft das Ausblenden an seinem Platz; ohne Platz (Text-Ende «Ohne Platz») bleibt es bei Anzeigedauer bzw. Folienwechsel.
- **Start mit Bezug:** Das Start-Feld bietet zusätzlich «Mit «X»», «Nach «X»» und «Nach «X» ausgeblendet» für jedes animierte Objekt der Folie. Der Eintrag rückt hinter seinen Bezug; zieht man ihn davor, gilt wieder «vorheriger». Kreise werden abgelehnt, ein gelöschter Bezug gilt als «vorheriger».

## [4.11.6] - 2026-11-29
### Fixed
- **Text-Animation «Zeile» lief wortweise:** Jedes Wort war ein eigener Teil, das Skript gab ihm nur die Zeilennummer. Bei Wischen, Skalieren, Drehen, Aufploppen, Stampfen und Rollen (Teile als inline-block) lief der Effekt darum je Wort. Jetzt ist eine sichtbare Zeile ein Teil: der Server liefert einen Teil je Absatz bzw. Zeilenumbruch (Rückfall ohne Skript), das Skript teilt ihn nach dem Umbruch in Zeilen, misst erst, wenn der Text sichtbar ist, und nach dem Laden der Schriften neu. Einzeilige Texte sind ein Teil. «Wort» und «Zeichen» unverändert.

## [4.11.5] - 2026-11-29
### Fixed
- **Objekt nach Effekt-Vorschau unsichtbar:** Lief die Vorschau eines Effekts auf der Bühne (z. B. «Beim Wählen abspielen», Einblenden startet bei Deckkraft 0), konnte das automatische Speichern den Zwischenstand sichern; das Objekt war danach dauerhaft unsichtbar. Gespeichert wird jetzt immer der Stand vor der Vorschau.

## [4.11.4] - 2026-11-29
### Fixed
- **Controller A2:** Führt die Fernbedienung, schaltet die Referenten-Ansicht Auto-Weiter nicht mehr bei jeder Abfrage ab.

## [4.11.3] - 2026-11-29
### Fixed
- **Controller A1:** Auto-Weiter folgt der Führung: Verliert eine Referenten-Ansicht die Führung, blättert sie nicht mehr selbst (`sf-present-disable-auto`); die Freigabe beim Start erst nach bestätigtem Claim.

## [4.11.2] - 2026-11-29
### Fixed
- **Referenten-Ansicht ohne Hintergrund** (Urs 29.11. «Wo sind die Bilder geblieben?»): Mit der Geister-Folie (Vorgabe an) war `.slide-background` im Live-Rahmen ganz ausgeblendet (`present_frame.php`); den Hintergrund zeigte nur die Geister-Folie, und die nur auf Folien mit mindestens zwei Schritten samt Klick, gedimmt. Folien wie Folie 1 (ein Schritt) waren schwarz. Jetzt zeichnet reveal.js den Hintergrund immer (auch Bildfilter/Ausschnitt), die Geister-Folie nur noch die Objekte.
- **Automatik in der Präsentation** (Urs 29.11. «automatische Animation … geht im Präsentationsmodus nicht»): Die Referenten-Ansicht gab Auto-Weiter erst nach dem ersten Klick frei; «Automatisch starten nach» des ersten Schritts und Auto-Weiter der ersten Folie liefen darum nie. Jetzt frei, sobald der Start fertig ist (nur wenn diese Ansicht führt).
### Changed
- **Auto-Weiter mit Effekten wie PowerPoint** (`reveal-autoslide.js`): Hat eine Folie Auto-Weiter, laufen ihre Effekt-Schritte ohne Klick nacheinander (eigene Zeit «Automatisch starten nach», sonst sobald der vorherige Schritt fertig ist, Dauer aus den CSS-Zeiten der Fragmente und ihrer Teile), und die Folie wechselt Auto-Weiter-Sekunden **nach dem Ende** des letzten Schritts. Vorher wechselten Folien mit Klick-Schritten nie von selbst. Klick/Pfeil plant neu, Pause hält an; der angekündigte Wechsel (`sf-folienwechsel`) kennt den neuen Zeitpunkt.

## [4.11.1] - 2026-11-29
### Changed
- **Ebenen:** Die ganze Zeile lässt sich zum Sortieren ziehen, nicht nur der Griff (Urs 29.11.); Klick wählt weiter aus, Enter/Leertaste ebenso.

## [4.11.0] - 2026-11-29
### Added
- **Ausschnitt des Hintergrundbilds** (Urs 29.11., Hochformat-Foto als 16:9-Hintergrund: «Können wir das im Hintergrund nun so machen, dass ich das schieben kann?»): Feld `background.ausschnitt {x, y, zoom}` (Fokuspunkt in % wie `background-position`, Zoom 100–400 % über «cover» hinaus; 50/50/100 = bisher, Feld entfällt). Medien › Hintergrund: Rahmen in Folienform über der Vorschau (Maus/Touch/Pfeiltasten), Schieber «Zoom», «Mitte», «Auf der Folie verschieben». Bühne: Doppelklick auf eine leere Stelle startet das Verschieben (Ziehen, Mausrad zoomt, Pfeile 1 %, Umschalt 10 %, Esc/Enter/«Fertig»). Gleich in Präsentation, Zuschauer, Abspielen, Signage (reveal.js-Regel an `.slide-background`), Vorschaubildern, Geister-Folie, FileForge-Vorschaubild (CfsThumb) und «Neu speichern» (nimmt den Ausschnitt in Folienform). Video-Hintergründe: `object-position` + Zoom (nur über die Bühne einstellbar). Formel in `SlideRenderer::ausschnittOf`.
- **Hintergrund auf mehrere Folien** (Urs 29.11. «Mehrfachzuweisung ermöglichen»): Sind in Raster oder Folienleiste mehrere Folien ausgewählt, wirken «Als Hintergrund» (Medien › Übersicht, Hintergrund-Dialog, Wähler-Aktion), «Filter einfügen» und «Zurücksetzen» im Reiter Hintergrund auf alle; neu «Auf alle ausgewählten Folien anwenden» (Filter + Ausschnitt der aktuellen Folie). Ein Rückgängig-Schritt, Meldung «Hintergrund auf N Folien gesetzt». API `apply_background_slides` (Bearbeiten + CSRF).
### Changed
- Unschärfe des Bildfilters am Hintergrund bleibt bei Zoom in Folienpixeln (`blur(unschaerfe · 100/zoom)` vor der Skalierung).

## [4.10.0] - 2026-11-29
### Added
- **Format übertragen (Pinsel)** (Urs 29.11.: «nicht einfach nur "Format", sondern auch alle Effekte und Einstellungen»): Start › Bearbeiten, Befehl `format_painter`. Klick nimmt das Format des markierten Objekts auf, der nächste Klick auf ein Objekt (auch auf einer anderen Folie) überträgt es; Doppelklick = Dauer-Modus bis Esc oder erneuter Klick. Kürzel (einstellbar): Ctrl+Shift+C Format kopieren, Ctrl+Shift+V Format einfügen (auf alle markierten Objekte), Esc beendet den Pinsel.
- Übertragen wird alles ausser Inhalt, Position/Grösse, Drehung, Kennung, Bildquelle, Ebene und Platz in der Reihenfolge: Text (Schrift, Grösse, Farbe, fett/kursiv/unterstrichen/durchgestrichen, GROSS/Kapitälchen, Ausrichtung, Zeilen-/Zeichenabstand, Schrift-Stil, Text im Bogen, Text-Animation), Formen (Füllung/Verlauf, Kontur), Bilder (Bildfilter, Bild-Stil, Rahmen), bei allen Deckkraft, Ein-/Ausblenden, Dauer, Automatisch. Zwischen verschiedenen Arten nur die gemeinsamen Felder. Inline-Auszeichnungen im Ziel bleiben. Ein Rückgängig-Schritt je Übertragung.
### Changed
- «Animation kopieren» liest die Felder aus derselben Liste (`FORMAT_FELDER`).

## [4.9.4] - 2026-11-29
### Fixed
- **Transparente Bilder mit Bildfilter ohne Farbkasten** (Urs 29.11., Logo-PNG): Die Überlagerung lag ohne Bild-Stil als Fläche über dem ganzen Rahmen (Bühne `fillRect` ohne `source-atop`, HTML/Vorschaubilder als `rect`), nur die Panel-Vorschau maskierte sie. Jetzt überall nur auf den Bildpixeln (Bühne `source-atop`, HTML CSS `mask` mit demselben Bild); «Neu speichern» ebenso.
- **«Neu speichern» füllt keine Transparenz**: JPEG nur noch, wenn die Quelle JPEG ist; PNG/WebP/GIF/SVG bleiben PNG (vorher genügte, dass die verkleinerte Probe keinen durchsichtigen Pixel traf).
- **Seitenleiste Medien scrollt** (Unterreiter Bild/Hintergrund): Die Unterreiter waren Blöcke im Körper mit `overflow: hidden`; jetzt Teil der Flex-Kette, Bild/Hintergrund scrollen selbst, die Übersicht gibt die Höhe an die Liste weiter.
- **Format: zuletzt gewählter Unterreiter bleibt** (Urs 29.11. «Springt immer auf Format … speichere immer den letzten Zustand»): Beim Neuaufbau (Form/Bild/nichts markiert, nur «Format» verfügbar) wurde die Wahl `editor_ui.formatSubtab` mit `format` überschrieben und beim nächsten Speichern der Oberfläche gemerkt. Jetzt ändert nur ein Klick die Wahl. Effekte (`fxSubtab`) und Medien (`mediaSubtab`) behielten die Wahl schon.
### Changed
- Format: Unterreiter-Reihenfolge «Format» | «Effekte» | «Vorlagen» (Format links, Urs 29.11.).
- Format bei markiertem Text: Fläche/Kontur (für Text nicht anwendbar) in der Seitenleiste ausgeblendet, stattdessen Hinweis auf «Effekte» (Hintergrund, Kontur); Sprachschlüssel `props.format_text_hint` (de/en/fr/it/rm).
- Vorschau im Unterreiter Bild/Hintergrund höchstens 110 px hoch (vorher 180), Schnellfilter-/Stil-Kacheln kompakter (Vorschaubildchen 40 px).


## [4.9.3] - 2026-11-29
### Added
- **Medien: Unterreiter «Bild» | «Hintergrund» | «Übersicht»** (Urs 29.11.). «Bild» wirkt nur aufs markierte Bild, «Hintergrund» immer aufs Hintergrundbild der aktuellen Folie (gleiche Filter, Überlagerung, Zurücksetzen, Filter kopieren/einfügen; ohne Hintergrundbild Hinweis + Knopf zum Hintergrund-Dialog). Gemerkt in `editor_ui.mediaSubtab` (bild|hintergrund|overview, alt `edit` → bild; noch nie gewählt → Bild bei markiertem Bild, sonst Hintergrund).
- **Vorschau** des bearbeiteten Bildes oben im Panel (contain auf Karo, höchstens 180 px, Dateiname und Masse), Filter/Überlagerung/Bild-Stil live.
- **Schnellfilter als Kacheln** (4 je Zeile, kleine Vorschau des Bildes mit dem Filter, Optionsgruppe mit Pfeiltasten) statt Auswahlliste.
- **Bild-Stil** `bildStil {art: schatten|kontur|leuchten, …}` an Bild-Objekten (Kacheln mit Form-Symbol): wirkt entlang der Form (SVG, PNG mit Transparenz; JPG ums Rechteck). Bühne und HTML mit derselben CSS-Kette aus drop-shadow (Kontur = gestapelte drop-shadow, Formel in SlideRenderer::bildStilCss). Stil kopieren/einfügen (eigene Ablage). PPTX: Schatten → a:outerShdw, Leuchten → a:glow, Kontur entfällt.
- **«Neu speichern»**: rechnet das Bild mit allen Einstellungen im Browser (Originalgrösse, SVG gerastert ≥ 2×, ≤ 4096 px) und legt es über upload.php als neue Datei «<alt>-bearbeitet.png|jpg» in die Präsentation; danach «Auf der Folie verwenden» (Quelle ersetzen, Filter/Stil zurück). Fremde Bilder (tainted) → Meldung.
### Changed
- Überlagerung des Bildfilters liegt bei gesetztem Bild-Stil nur auf den Bildpixeln (nicht über Kontur/Schatten).

## [4.9.2] - 2026-11-29
### Fixed
- **Controller S1:** «Zuletzt geöffnet» entfernt einen Eintrag nicht mehr beim ersten «weg» von FileForge (stat canRead=false kommt auch bei einer Zugangsstörung). Er wird mit `wegSeit` vorgemerkt, in der Liste ausgegraut mit «nicht erreichbar» gezeigt und erst entfernt, wenn eine Prüfung frühestens 10 min später wieder «weg» meldet; «ok» dazwischen hebt die Marke auf. Gilt auch für `open` → gone (Meldung bleibt, Eintrag nur vorgemerkt). Ungültige Verweise fallen sofort; die Regel «drei und mehr alle weg → nichts tun» bleibt.
- Häkchen aus 4.6–4.8 («Text im Bogen», «Wie die Schriftfarbe», «Beim Ausblenden umkehren», «Beim Wählen abspielen», «Jede Zeile einzeln animieren») als Hub-Schalter (`hub-toggle`, Beschriftung links, Schalter rechts); `hub-toggle`-Regeln aus Hub admin.css in sf-ff.css (auch der Schalter im Geräte-Bereich war ohne Stil).
- Schrift-Stil-Kacheln wieder im Raster (4 je Zeile); die Spaltenregel des Text-Panels zog sie untereinander.
### Added
- Format › Effekte: «Stil kopieren / Stil einfügen» (Schrift-Stil und Bogen, auf alle markierten Textobjekte). Medien › Bearbeiten: «Filter kopieren / Filter einfügen» (auf markierte Bilder, ohne Markierung aufs Hintergrundbild). Rückgängig über den normalen Verlauf.
### Notes
- **Controller U1:** Die Farbfelder (Schrift-Stile `p_ts_*`, Bildfilter `bf_farbe`, `fieldColor`) laufen schon über HubColorPicker: `sf-color.js` (header.php) hüllt jedes `<input type="color">` per MutationObserver in Farbfeld + «Marken ▾». Nur Hinweis im Code ergänzt.

## [4.9.1] - 2026-11-29
### Security
- **Controller V1:** SVG-Dateien aus dem PPTX-Import werden wie beim Hochladen bereinigt (SvgHelper::sanitize), sonst weggelassen; `asset.php` liefert SVG mit einschränkender CSP (sandbox) und alle Dateien mit `nosniff` aus, damit auch ältere Dateien direkt geöffnet nichts ausführen.

## [4.9.0] - 2026-11-29
### Added
- **Bildfilter, nicht-destruktiv** (Urs 29.11.: «Hier einen Tab für die Medienbearbeitung?»): Reiter «Medien» mit Unterreitern «Übersicht» (bisherige Medienliste) und «Bearbeiten». «Bearbeiten» wirkt auf das markierte Bild, ohne Markierung auf das Hintergrundbild der Folie, sonst Hinweis. Schnellfilter (Schwarzweiss, Sepia, Warm, Kalt, Verblasst), Helligkeit, Kontrast, Sättigung (je −100…100), Unschärfe (0–20 px), Überlagerung (Farbe mit Markenfarben, Deckkraft), «Zurücksetzen». Live auf der Bühne, Rückgängig über die normale Speicherkette; der Unterreiter wird je Person gemerkt (`editor_ui.mediaSubtab`).
- Feld `bildFilter` am Bild-Objekt bzw. `background.bildFilter`; das Original in assets/ bleibt unverändert. Gleiche Formel in Editor und HTML (CSS-Filterkette, beschrieben in SlideRenderer::bildFilterOf): Präsentation, Zuschauer, Abspielen, Signage-Render, Vorschaubilder. PPTX/ODP-Export lassen den Filter weg. Videos: kein Filter (weder Editor noch HTML).

## [4.8.0] - 2026-11-29
### Added
- **Schrift-Stile wie Canva** (Urs 29.11.): neuer Unterreiter «Effekte» unter Format (nur bei Textobjekten), Kacheln mit «Ag»-Vorschau, ein Stil zur Zeit: Keiner, Schatten (Farbe, Abstand, Richtung, Unschärfe, Deckkraft), Anheben (Stärke), Hohl (Stärke), Kontur (Farbe, Stärke), Spleissen (Farbe, Stärke, Abstand, Richtung), Echo (Farbe oder Schriftfarbe, Abstand, Richtung), Glitch (zwei Farben, Vorgabe Cyan/Magenta, Abstand, Richtung), Neon (Farbe oder Schriftfarbe, Intensität), Hintergrund (Farbe, Rundung, Innenabstand, Deckkraft). Dazu unabhängig «Text im Bogen» mit Krümmung −100…100. Felder `textStil {art, …}` und `textForm {art:'kurve', kruemmung}`; Farben über die Farbwahl mit Markenfarben.
- Gleiche Darstellung auf der Bühne (SfRichText) und in Präsentation, Zuschauer, Abspielen, Signage und Vorschaubildern (SlideRenderer: text-shadow, -webkit-text-stroke/paint-order, Fläche am Textcontainer, Bogen als SVG mit textPath). Text-Animationen erben den Stil; im Bogen läuft die Text-Animation fürs ganze Objekt, «Jede Zeile einzeln» entfällt.
- PPTX-Export: Schatten/Anheben (a:outerShdw), Kontur/Hohl (a:ln), Neon (a:glow), Hintergrund (Füllung des Textfelds); Spleissen, Echo, Glitch und Bogen werden weggelassen.
### Removed
- **Unterreiter «Text»** unter Format (Rohtext-Feld mit Markdown, Knöpfe «Markierten Text formatieren», Hilfen): Text wird auf der Folie bearbeitet, formatiert im Menüband. Gespeicherte Wahl «Text» fällt auf «Effekte» zurück.

## [4.7.2] - 2026-11-29
### Added
- **Knöpfe im Medien-Wähler** (Urs 29.11.; braucht Hub 2.42.0 und MediaForge 1.4.0): Menüband «Medien-Bibliothek» zeigt im Wähler «Einfügen» (hervorgehoben) und «Als Hintergrund»; «Als Hintergrund» setzt Bild oder Video als Folienhintergrund auf dem gleichen Weg wie der Hintergrund-Dialog (Verweis `mediaRef`, Verwendung beim Speichern). Icons und Cliparts zeigen nur «Einfügen». Der Hintergrund-Dialog (Bild/Video aus der Bibliothek) zeigt nur «Als Hintergrund». Ältere Hub/MediaForge: wie bisher ein Knopf «Wählen» = Einfügen.
## [4.7.1] - 2026-11-29
### Added
- **Effekt gleich abspielen beim Wählen** (Urs 29.11.: «Kannst du das so machen, dass wenn ich einen Effekt anwähle, der gleich mal abspielt?»): Einblenden und Ausblenden führen den gewählten Effekt (auch nach Änderung der Dauer) sofort einmal auf der Bühne vor, wie ▶. Schnelle Wahl nacheinander: nur die letzte (250 ms), eine laufende Vorführung bricht ab.
- **Vorschau im Reiter «Text»**: kleine Vorschau oben im Reiter (Seitenverhältnis der Folie, `preview.php?ta=<Objekt>`): nur diese Folie, ruhig, nur die Text-Animation dieses Objekts — Anfang, rund 1,5 s stehen (Betonung läuft), dann Ende bei Beide/Ende; Startart, Verzögerung und Anzeigedauer zählen dort nicht. Spielt beim Wählen von Effekt, Betonung, Animieren, Schreibstil, Richtung, Geschwindigkeit und «umkehren»; ▶ spielt erneut. Vor dem Laden wird gespeichert (wie beim Abspielen), darum zeigt sie den aktuellen Stand. Rechte wie Abspielen.
- **Häkchen «Beim Wählen abspielen»** in der Kopfzeile der Reiter Einblenden/Ausblenden/Text, je Person gemerkt (`editor_ui.fxAutoPlay`); Vorgabe an, bei «Bewegung reduzieren» aus.

## [4.7.0] - 2026-11-29
### Added
- **Text-Animation: neue Effekte** (Urs 29.11.): Unschärfe, Aufploppen, Hüpfen, Stampfen, Rollen, Wischen, Zusammenführen und Flackern, je mit Zeichen/Wort/Zeile, Geschwindigkeit, Animieren (Beide/Anfang/Ende) und Anzeigedauer wie die bestehenden. Richtung nur bei Aufstieg, Verschiebung, Rollen und Wischen.
- **Betonung** (Feld `textAnim.betonung`: Pulsieren, Wackeln, Atmen): Dauerschleife am ganzen Text nach dem Anfang bis zum Ende; Tempo aus der Geschwindigkeit; auch ohne Text-Effekt wählbar (eigene Auswahl im Reiter «Text» unter den Effekten).
- **Abfolge ohne Klick wie Canva** (Felder `textAnim.start` = Beim Klicken | Mit vorherigem | Nach vorherigem, Vorgabe «Mit vorherigem», und `textAnim.verzoegerung` in s): ersetzt das Häkchen «Bei Klicken einblenden»; Texte mit Klick-Schritt aus älteren Präsentationen gelten als «Beim Klicken». Die Liste im Reiter Reihenfolge zeigt die Startart (z. B. «Nach vorherigem +0,5 s») und ordnet auch Texte ohne Klick per Ziehen. Anzeigedauer und Ende vor automatischem Folienwechsel rechnen mit der verschobenen Startzeit.
- **Beim Ausblenden umkehren** (Urs 29.11.: «das "Effekt beim Ausblenden umkehren" ist auch sehr hilfreich!»; Feld `textAnim.umkehren`, Vorgabe ein): Häkchen bei Beide/Ende. Ein: das Ende ist die genaue Umkehrung des Anfangs (letzter Teil zuerst, Bewegung rückwärts, Schreibmaschine löscht von hinten). Aus: gleiche Reihenfolge, die Bewegung geht weiter (Aufstieg steigt nach oben weg, Wischen wischt in gleicher Richtung weg).

## [4.6.0] - 2026-11-29
### Added
- **Text-Animation: Anzeigedauer und Ende ohne Klick** (Urs 29.11.: «Dauer: ich kann eine Dauer der Anzeige einstellen. Wenn ich einen automatischen Slide-Wechsel habe, wird die beendende Animation automatisch davor ausgeführt.»): Im Reiter «Text» neu das Feld «Anzeigedauer» (s, Schritte 0,5, bis 600; 0 = bis zum Folienwechsel bzw. Klick), sichtbar bei «Beide» und «Ende». Mit Anzeigedauer läuft das Ende von selbst, so viele Sekunden nach dem Anfang bzw. nach dem Erscheinen; der Text bleibt danach ausgeblendet. Bei automatischem Folienwechsel startet das Ende von selbst so früh, dass es zum Wechsel fertig ist. Der vom Editor angelegte Ausblende-Schritt entfällt dann; ein vorhandener Ausblende-Schritt und die Dauer lösen das Ende nur einmal aus. Feld `textAnim.dauer`; ältere Präsentationen ohne Dauer unverändert.

## [4.5.4] - 2026-11-29
### Changed
- **Effekte: eigener Reiter «Text»** (Urs 29.11.: «einen 4. Tab "Text" bei den Animationen»): Die Text-Animation (Schreibmaschine, Aufstieg, Verschiebung) steht jetzt im Reiter «Text» neben Einblenden, Ausblenden und Reihenfolge; nur bei Textobjekten wählbar. Im Reiter Einblenden steht ein Hinweis, wenn ein Text eine Text-Animation hat.

## [4.5.3] - 2026-11-29
### Fixed
- **PPTX-Import:** Zeilenabstand (a:lnSpc) wird übernommen; Texte, die im Rahmen unten oder mittig ausgerichtet sind (bodyPr anchor), sitzen an der richtigen Höhe (Canva «WILKOMMEN» sass rund 50 px zu hoch).

## [4.5.2] - 2026-11-29
### Fixed
- **PPTX-Import aus Canva** (an Urs’ «Begrüssung.pptx» von Hand nachgeprüft): Bildrahmen werden nicht mehr zusätzlich als blaue Fläche über das Bild gelegt, unsichtbare Hilfsbilder (Deckkraft 0) fallen weg, Deckkraft von Bildern wird übernommen, fett/kursiv aus «true» und aus Schriftnamen wie «Arimo Bold» erkannt, dieselbe Bilddatei wird nur einmal abgelegt.

## [4.5.1] - 2026-11-29
### Neu
- **«Kopie speichern …»** (Urs 29.11.): Neuer Befehl im Menüband Start › Datei nach «Speichern unter …» (en «Save a copy …», fr «Enregistrer une copie …», it «Salva una copia …»). Er legt den aktuellen Stand als neue Datei in einem frei gewählten Ordner ab (Vorgabename «<Name> (Kopie)»), gearbeitet wird aber in der bisherigen Datei weiter; deren Speicherstand ändert sich nicht. Die Kopie erscheint unter «Zuletzt geöffnet». Ohne Vorgabe-Kürzel, im Anpassen-Dialog einstellbar. Unterschied: «Speichern unter …» wechselt in die neue Datei, «Kopie speichern …» nicht.

## [4.5.0] - 2026-11-29
### Neu
- **Text-Animationen wie in Canva, Häppchen 1** (Urs 29.11.): Bei Textobjekten im Reiter Effekte › Einblenden der Abschnitt «Text-Animation» mit den Effekten «Schreibmaschine» (Teile erscheinen nacheinander), «Aufstieg» (Teile steigen auf bzw. fallen herein und blenden ein) und «Verschiebung» (Teile gleiten seitlich herein). Einstellungen: Animieren «Beide | Anfang | Ende», Schreibstil «Zeichen | Wort | Zeile» (Zeile = sichtbare Zeile nach dem Umbruch), Richtung (Aufstieg nach oben/unten, Verschiebung nach rechts/links), Geschwindigkeit (Regler 1–10) und «Bei Klicken einblenden» (bestehender Klick-Schritt, Reihenfolge und «Automatisch starten» wie bisher; ohne Klick läuft der Anfang beim Zeigen der Folie). «Ende» läuft im Ausblende-Schritt; fehlt er, kommt einer nach dem Einblenden dazu. Formatierung (Läufe, Farben, Grössen, Unterstreichen) und Zeilenumbruch bleiben erhalten. Neues Objektfeld `textAnim {effekt, wann, tempo, einheit, richtung}`; Klick-Schritt als `animType` `text`. Wiedergabe, Zuschauer-Ansicht, Referenten-Ansicht, Abspielen im Editor, HTML-Export und Signage-Render-Haken nutzen dieselbe Ausgabe (SlideRenderer); Druck/PDF, Vorschaubilder und Geist-Vorschau zeigen den Endzustand. Alte Präsentationen bleiben unverändert. Kein PPTX-Export der Text-Animation.

## [4.4.1] - 2026-11-29
### Fixed
- **«Zuletzt geöffnet» ohne gelöschte Dateien** (Urs 29.11.): Die Startseite fragt FileForge gleichzeitig (höchstens 4 auf einmal, zusammen höchstens 3 s), ob die Dateien der Liste noch da sind; was FileForge eindeutig nicht mehr kennt (gelöscht, verschoben, kein Zugriff mehr), verschwindet aus der Liste. Bestätigte Einträge gelten 5 Minuten als vorhanden. Bei Zeitüberschreitung oder Fehler bleibt die Liste, wie sie ist; meldet FileForge bei drei und mehr Einträgen alle als weg, wird nichts entfernt (Zugangsstörung, Eintrag ins Hub-Log). Ein Klick auf einen Eintrag, dessen Datei es nicht mehr gibt, entfernt ihn und meldet «Die Datei gibt es in FileForge nicht mehr …».

### Changed
- **«Speichern unter …»** (Urs 29.11.): Der bisherige Befehl «Als Kopie» (Menüband Start › Datei) heisst jetzt «Speichern unter …» (en «Save as …», fr «Enregistrer sous …», it «Salva con nome …») und hat das Vorgabe-Kürzel Ctrl+Shift+S (im Anpassen-Dialog änderbar). Er speichert die aktuelle Präsentation als neue Datei in einem frei gewählten Ordner; die Arbeitskopie gehört danach zur neuen Datei. Vorgabename ist der bisherige Name; gibt es ihn im Ordner schon, kommt eine verständliche Meldung. Die Hinweise bei «inzwischen geändert»/«nur lesen» verweisen auf «Speichern unter …».

## [4.4.0] - 2026-11-29
### Neu
- **Bild in die Medienverwaltung speichern** (Urs 29.11.): Bei einem Bild der Präsentation (z. B. aus einem PPTX-Import) gibt es «In Medienverwaltung speichern» — in der Medienliste der Präsentation (Seitenleiste Medien › Übersicht) und in den Eigenschaften eines markierten Bildes. Ein kleiner Dialog fragt Sammlung (nur die, in die man nach ACL ablegen darf; letzte Wahl je Person gemerkt) und Namen (vorbelegt mit dem Dateinamen). SlideForge legt das Bild als die Person über den AppCall-Haken von MediaForge ab (`ablegen`, Herkunft = Präsentationstitel und Pfad zum Öffnen) und setzt danach bei allen Bildern und Bild-Hintergründen mit dieser Datei `mediaRef` = `mf:<id>`; die Verwendung meldet das nächste Speichern wie bisher. Bilder, die schon aus der Medienverwaltung stammen, zeigen nur den Hinweis «Liegt schon in der Medienverwaltung.». Braucht MediaForge 1.2.0.

## [4.3.1] - 2026-11-29
### Fixed
- **PPTX-Import: Hintergrundbilder** (Urs 29.11.): Hintergrund aus Layout bzw. Master, wenn die Folie keinen eigenen hat; Formen mit Bildfüllung (z. B. Canva-Bildrahmen) werden als Bild übernommen; Bilder und Formen in `mc:AlternateContent` (Canva) werden gelesen; SVG-, JPE- und JFIF-Bilder werden nicht mehr verworfen.

## [4.3.0] - 2026-11-29
### Geändert
- **Icons und Cliparts aus der Medien-Bibliothek:** Die Knöpfe «Icons» und «Cliparts» (Menüband Einfügen) öffnen den Hub-Dialog «Medium wählen» mit Vorauswahl Iconify bzw. OpenClipart (`HubMedia.choose`, `stock`, braucht Hub 2.41.0 und MediaForge 0.9.3). Übernahme wie bei der Medien-Bibliothek (Kopie in der Präsentation, `mediaRef`, Verwendung beim Speichern). Ein Icon aus Iconify bleibt einfärbbar: Startfarbe ist die erste Markenfarbe, ändern in den Eigenschaften («Iconfarbe»). Gespeicherte Menübänder bleiben gültig (Kennungen `media:iconify`/`media:openclipart` unverändert).
### Entfernt
- Eigene Such-Dialoge für Iconify und Openclipart (`icons.php`, `clipart.php`, `icons.js`, `clipart.js`, `IconifyClient`, `OpenclipartClient`), die Übersetzung der Suchbegriffe (`media_translate.php`, `MediaTranslate`, `media-search-translate.js`), die zugehörigen Stile `stock-*` und Sprachschlüssel sowie der Einstellungsreiter «Medien» (enthielt nur die beiden Schalter). Die alten Abschnitte `iconify`/`openclipart` werden beim ersten Lesen aus data/config.json entfernt.

## [4.2.0] - 2026-11-28
### Neu
- **Medien-Bibliothek (MediaForge):** Der Knopf «Medien-Bibliothek» im Menüband (Einfügen) und «Aus der Medien-Bibliothek …» im Hintergrund-Dialog öffnen den Hub-Dialog «Medium wählen» (`HubMedia.choose`, Zweck «folie»; Bild/Video/Clipart bzw. Bild oder Video für den Hintergrund). SlideForge holt das gewählte Medium als die angemeldete Person über den AppCall-Haken von MediaForge und legt eine Kopie in die Präsentation (gleicher Weg und gleiche Grenzen wie der FileForge-Import, kein Hotlink). Objekt bzw. Hintergrund merkt sich die Herkunft als `mediaRef` (`mf:<id>`).
- **Verwendungsnachweis:** Beim Speichern einer Präsentation in FileForge (Speichern, Als Kopie, Neu, Als Vorlage) meldet SlideForge die verwendeten Medien an MediaForge (`verwendung_setzen`, Schlüssel = FileForge-Verweis der .cfs). Gemeldet wird nach der Antwort, nur bei Änderungen; Fehler gehen ins Hub-Log, das Speichern hält nie an. Ohne MediaForge geschieht nichts.
### Entfernt
- Eigener Pixabay-Dialog samt `pixabay.php`, `pixabay.js`, `PixabayClient`, Einstellungs-Abschnitt «Stock-Medien (Pixabay)» mit Hilfe-Dialog, Sprachschlüsseln und Stilen. Der Konfig-Wert `pixabay` wird nicht mehr gelesen. Gespeicherte Menübänder mit dem alten Knopf bekommen den neuen an derselben Stelle.
### Geändert
- Gemeinsame Stile der Such-Dialoge (Icons, Cliparts) heissen `stock-*` statt `pixabay-*`.

## [4.1.1] - 2026-11-28
### Changed
- Admin der FolienSchmiede ist der Admin des Hubs (`api/acl.php`), nicht mehr eine Gruppe «admins» im Anmelde-Payload. Damit erscheinen Allgemein, Rechtschreibung und Medien (Pixabay) für Hub-Admins.

## [4.1.0] - 2026-11-28

### Neu
- **Render-Haken für SignForge:** `POST hooks/render.php` (signierter App-Aufruf, jede eingetragene App) macht aus `slides.json` die Reveal-Abschnitte wie im Presenter, dazu die Schriften (`fontsCss`, `fontsHead`) und das Medien-Laufzeitskript (`runtimeJs`). Reine Darstellung, kein Datenzugriff; Rumpf höchstens 8 MB.

### Sicherheit
- **Folienwerte abgesichert (Controller-Befund SignForge B1):** Alle Werte aus `slides.json`, die in `style="…"`, SVG- oder andere Attribute gelangen, laufen durch feste Filter: Zahlen gecastet (Drehung, Deckkraft, Strichstärken, Verlaufswinkel, Masse), Farben nur als #hex, rgb()/rgba()/hsl()/hsla() mit Zahlen oder Farbname, sonst Vorgabe; Schriftfamilie, Schriftstärke, Ausrichtung und Animationstyp nach Positivliste; Hintergrund-Verlauf nur als *-gradient() ohne url(); Adressen ohne fremde Schemata, in CSS-url() prozentkodiert; eingebettete Medien nur mit echtem Base64. Gültige Folien sehen gleich aus.
- **Render-Haken ohne Inline-Skript:** Das Übergangs-Skript steckt nicht mehr in `sections`, sondern am Ende von `runtimeJs` (Apps mit CSP-Nonce). Presenter, Export und Vorschau von SlideForge selbst unverändert.

## [4.0.0] - 2026-11-27

### Neu in 4.0
- **Texteditor wie in Office:** Texte an Ort mit sichtbarer Formatierung bearbeiten; Menüband und Format-Spalte wirken auf die Markierung; Ctrl+B/I/U.
- **Zeitstrahl** als neues Objekt mit Ereignisliste und eigenem Aussehen (Blasen, Strahl, Kategorien).
- **Tastentipps und Kürzel:** Alt zeigt Buchstaben an Reitern, Knöpfen, Seitenleiste und Filmstreifen; jeder Befehl hat ein einstellbares Kürzel.
- **Notizen:** formatiert bearbeiten, Menüband wirkt aufs Notizfeld, in der Referentenansicht unten oder links mit Textspalten.
- **Übergänge wie PowerPoint:** Der Übergang gehört zur kommenden Folie.
- **Verläufe mit Farbpunkten:** beliebig viele Farben mit Position und Deckkraft.
- **Menüband aus Einzelbefehlen:** Jeder Knopf und jedes Feld ist einzeln verschieb- und ausblendbar.
- **Ablage über FileForge:** Öffnen, Speichern, Vorlagen und Medien über den FileForge-Dialog; Schriften und Markenfarben aus dem Hub.

### Changed
- **Übrige Menüband-Blöcke aus Einzelbefehlen** (Urs 27.11.: «und dann 2. auch gleich»): Übergänge (Keiner, Überblenden, Schieben, Konvex, Konkav, Zoom) sind je ein Knopf; Hintergrundfarbe, «Automatisch weiter», Titel, Breite, Höhe, Rand, Dauer, Folien-Set und Rechtschreibung vor dem Präsentieren je ein Feld; Zoom besteht aus «−», Zoomstufe, «+» und «Einpassen». Alle einzeln im «Ribbon anpassen» verschiebbar, ausblendbar und mit Kürzelfeld; die bisherigen Zoom-Kürzel sind dieselben Befehle.
- Gespeicherte Menübänder bekommen die Einzelbefehle beim Laden an derselben Stelle; Breite/Höhe stehen wie früher untereinander, Rand und Dauer daneben.
- Bleiben Blöcke: Folienvorlagen-Galerie, Vorlage-Elemente und die Vorschau des Folienhintergrunds (reine Anzeige mit «×» zum Entfernen).

## [3.12.55] - 2026-11-27

### Changed
- **Start-Menüband aus Einzelbefehlen** (Urs 27.11.: «Ok, umsetzen»): Die festen Blöcke «Zeichen», «Absatz» und «Schriftfarbe» sind zerlegt. Schriftart, Schriftgrösse, Fett, Kursiv, Unterstrichen, Durchgestrichen, GROSS, Kapitälchen, Aufzählung, Nummerierung, Zeilen- und Zeichenabstand, Ausrichtung links/Mitte/rechts, Schriftfarbe (Anwenden + Farbfeld), Markerfarbe (Anwenden + Farbfeld), «Kein Marker» und Deckkraft sind je ein eigener Befehl: im «Ribbon anpassen» einzeln verschiebbar, ausblendbar, in Gruppen und Zeilen anordenbar, je mit Kürzelfeld. Die bisherigen Kürzel-Einträge Fett/Kursiv/Unterstrichen/Marker sind dieselben Befehle (Kürzel der Personen bleiben).
- Gespeicherte Menübänder mit den alten Blöcken bekommen beim Laden an derselben Stelle die Einzelbefehle; die Vorgabe sieht aus wie bisher (je zwei Zeilen).

## [3.12.54] - 2026-11-27

### Fixed
- **Menüband «Schriftfarbe» breiter:** Die Gruppe hatte nur Platz für 4 Felder; mit den Anwenden-Knöpfen sind es 7 – Markerfeld und «Kein Marker» waren zusammengedrückt (Urs 27.11., Bildschirmfoto).

## [3.12.53] - 2026-11-27

### Fixed
- **Reiter «Zeitstrahl» nur bei markiertem Zeitstrahl** (Urs 27.11.): Er stand immer in der rechten Leiste (CSS überstimmte `hidden`) und führte ohne Zeitstrahl auf die Vorlagen.

## [3.12.52] - 2026-11-27

### Changed
- **Menüband: Farbe mit einem Klick** (Urs 27.11.: «Wie wähle ich eine bereits bestehende Farbe?»): Vor Schriftfarbe und Markerfarbe steht je ein Anwenden-Knopf («A» bzw. «ab» mit Farbbalken), der die zuletzt gewählte Farbe auf die Markierung (Bühne, Notizen) bzw. das gewählte Textobjekt legt; das Farbfeld daneben öffnet die Farbwahl.

## [3.12.51] - 2026-11-27

### Changed
- **Notizen über das Menüband formatieren** (Urs 27.11.: Leiste «etwas zu klotzig», «über die Schaltflächen im Ribbon lösen»): Die kleine Formatleiste über dem Notizfeld entfällt. Solange das Notizfeld den Fokus hat (auch beim Klick ins Menüband), wirken «Start» › Zeichen (Fett, Kursiv, Unterstrichen, Durchgestrichen, Grossbuchstaben, Kapitälchen) und Schriftfarbe auf die Markierung der Notizen und zeigen den Zustand an der Schreibmarke; Schriftart/Grösse/Absatz bleiben grau. Klick auf die Bühne o. ä. gibt das Menüband wieder dem gewählten Objekt.

### Added
- **Markerfarbe im Menüband** (Gruppe «Schriftfarbe»): Farbfeld mit HubColorPicker neben der Schriftfarbe und Knopf «Kein Marker». Wirkt im Notizfeld und beim Bearbeiten an Ort auf die Markierung, bei gewähltem Textobjekt auf den ganzen Text ([mark=#hex]). Kürzel «Markerfarbe anwenden»/«Kein Marker» (ohne Vorgabe) im Anpassen-Dialog.

## [3.12.50] - 2026-11-27

### Added
- **Zeitstrahl (Schritt 2), Abschnitt «Aussehen» im Reiter «Zeitstrahl»** (Urs 27.11.: «Ich kann die Form und Farben und Linien der Sprechblasen bestimmen.»): Kategorien mit Name und Farbe (Farbfeld mit Markenfarben des Hubs; neue Kategorie nimmt die nächste Markenfarbe), Legende unten ein/aus; Blasenform Rechteck/abgerundet/Pille/Sprechblase mit Spitze zum Strahl; Randdicke, Eckenradius, Strichart, Füll-Deckkraft (Regler mit Zahlenfeld); Strahl Farbe/Dicke/Punktgrösse/Pfeil; Schriftgrössen Bezeichnung/Titel/Text, Farben Bezeichnung und Text. Beispiel-Kategorien nehmen die ersten Markenfarben.

## [3.12.49] - 2026-11-27

### Added
- **Zeitstrahl (Schritt 1):** Einfügen › Zeitstrahl legt ein neues Objekt (type `timeline`) mit drei Beispiel-Ereignissen an (Urs 27.11.: «Bei Einfügen Zeitstrahl und dann gebe ich die Bezeichnung auf dem Zeitstrahl und dann den Text der Sprechblase ein. Dann wird das auf die Folienlinie verteilt.»). Reiter «Zeitstrahl» rechts, nur sichtbar, solange ein Zeitstrahl markiert ist; Doppelklick öffnet ihn. Ereignisliste mit Bezeichnung, Zusatz, Titel, Text, Kategorie, Seite; Zeilen anfügen, löschen, mit ↑/↓ oder Ziehen verschieben. Gleiche Abstände, abwechselnd oben/unten, Verbindungslinie, Punkt, Pfeil, Bezeichnung auf der anderen Seite des Strahls. Bühne (`sf-timeline.js`) und Präsentation/Vorschau (`src/TimelineRenderer.php`, SVG) rechnen gleich. Datenmodell sieht Aussehen und Animation (`anim`, `event.order`) schon vor.

## [3.12.48] - 2026-11-27

### Changed
- **Logos-Predigt mit dem FileForge-Picker** (Urs 27.11.: «Das Öffnen auch mit dem FF-Picker»): Der Knopf auf der Startseite öffnet den Picker (HTML), danach die Import-Seite mit der gewählten Datei und gleich den Import-Dialog (Vorschau/Optionen).

## [3.12.47] - 2026-11-27

### Changed
- **Einstellungen als Reiter:** Die Reiterleiste (Folienvorlagen, Textvorlagen, Vorlageelemente, Schriftarten, Farben, Allgemein,
  Rechtschreibung, Medien) steht jetzt auch im Hub-Rahmen oben auf jeder Einstellungsseite, mit denselben Symbolen wie die
  Hub-Seitenleiste; Seitenwechsel weich (alter Inhalt unscharf bis die neue Seite da ist). Urs 27.11.: «Mach die auch in Tabs, wie
  auch in den anderen Einstellungen der anderen Apps, damit man gleich in die verschiedenen Einstellungen springen kann.»
## [3.12.46] - 2026-11-27

### Added
- **Startseite: Knopf «Logos-Predigt …»** im Menüband (Gruppe Datei) öffnet die Import-Seite für Logos-HTML-Exporte (Urs 27.11.); nur sichtbar, wenn der Logos-Importer für die Person freigeschaltet ist.

## [3.12.45] - 2026-11-27

### Changed
- **Referentenansicht, Notizen links:** Griff-Strich im Streifen entfernt (Urs 27.11.: «Diesen Strich braucht es nicht»).

## [3.12.44] - 2026-11-27

### Changed
- **Referentenansicht, Notizen links:** Der ganze senkrechte Streifen ist tippbar und klappt die Notizen auf/zu (Urs 27.11.: «mach den ganzen Streifen tippbar»).

## [3.12.43] - 2026-11-27

### Changed
- **Notizen: Farbe mit einem Klick** (Urs 27.11.): «A» und «ab» in der Notiz-Leiste sind Knöpfe und wenden die zuletzt gewählte Schrift- bzw. Markerfarbe direkt auf die Markierung an (wie Office); das Farbfeld daneben öffnet die Farbwahl. Die Farbfelder übernehmen nicht mehr die Farbe an der Schreibmarke.

## [3.12.42] - 2026-11-27

### Added
- **Referenten-Notizen anordnen** (Urs 27.11.): Im Notiz-Dialog der Referentenansicht neu «Position» (Unten | Seite links), «Darstellung» (Über der Folie wie bisher, ein-/ausblendbar | Eigene Spalte: die Folie wird kleiner statt überdeckt, Grösse mit Ziehgriff am Rand oder Pfeiltasten verstellbar) und — nur bei «Unten» — «Textspalten» (Automatisch ≈ 30em je Spalte oder 1–4). Spalte 1 füllt sich oben→unten, dann Spalte 2; der Umbruch fällt nach Möglichkeit vor eine Überschrift (Abschnitte bleiben zusammen, solange sie in eine Spalte passen); zu langer Text rollt seitwärts. Links immer einspaltig. Alles pro Person gespeichert und sofort wirksam.
## [3.12.41] - 2026-11-27

### Added
- **Notizen formatiert bearbeiten** (Urs 27.11.): Das Notizfeld im Editor zeigt Fett, Kursiv, Unterstrichen, Farben und Marker so, wie sie in der Präsentation erscheinen. Kleine Leiste über dem Feld (Fett, Kursiv, Unterstrichen, Schriftfarbe, Marker, Formatierung entfernen) wirkt auf die Markierung; Ctrl+B/I/U ebenso (Kürzel aus dem Katalog). Gespeichert wird wie bisher die Auszeichnung; Einfügen nur als reiner Text.

## [3.12.40] - 2026-11-27

### Changed
- **Folienübergang wie PowerPoint** (Urs 27.11.): Der Übergang gehört zur kommenden Folie und gilt für beide Seiten des Wechsels (vorher spielte die abtretende Folie ihren eigenen Übergang, die kommende ihren – ein Gemisch). Rückwärts gilt der Übergang der Folie, von der man kommt. Ausgeblendete Folien zählen nicht. Bestehende Präsentationen mit gemischten Übergängen wirken dadurch teilweise anders.

## [3.12.39] - 2026-11-27

### Fixed
- **Ebenen-Kürzel greifen** (Urs 27.11.): Ctrl+↑/↓ (und mit Umschalt) verschoben das Objekt, wenn der Fokus noch in der Seitenleiste stand; jetzt wechseln sie die Ebene, sobald Objekte markiert sind.

## [3.12.38] - 2026-11-27

### Added
- **Tastentipps für Seitenleiste und Filmstreifen** (Urs 27.11.: «Alt anschliessend Ctrl bringt die Tabs der rechten Werkzeugliste und dann weiter…», «erneutes Ctrl geht auf den Filmstreifen»): Nach Alt schaltet Ctrl reihum Menüband → rechte Seitenleiste → Filmstreifen (bzw. Raster) → Menüband. In der Seitenleiste: Buchstabe öffnet den Reiter, dann die Unter-Reiter (Position, Format, Effekte), dann Knöpfe und Felder; Esc eine Stufe zurück. Im Filmstreifen tippt man die Foliennummer, auch mehrstellig (15); eindeutige Nummern springen sofort, sonst Enter oder kurze Pause; auch zu weggerollten Folien. Alt lange halten zeigt auch die Foliennummern und die Kürzel der Ebenen-Knöpfe und von «Neue Folie». Braucht Hub 2.37.4.
## [3.12.37] - 2026-11-27

### Changed
- **Menüband und Format-Spalte formatieren die markierte Textstelle** (Urs 27.11., Texteditor Häppchen T4): Beim Bearbeiten an Ort wirken Fett, Kursiv, Unterstrichen, Durchgestrichen, Gross, Kapitälchen, Schriftgrösse und Textfarbe im Menüband sowie die Knöpfe, Marker und Textfarbe der Format-Spalte nur auf die markierte Stelle; nochmals klicken nimmt die Formatierung wieder weg. Ohne Markierung oder ohne Bearbeiten wirken sie wie bisher aufs ganze Textobjekt. Die Knöpfe zeigen beim Bearbeiten den Zustand an der Schreibmarke. Klicks ins Menüband beenden die Bearbeitung nicht mehr.
- **Tastenkürzel Ctrl+B / Ctrl+I / Ctrl+U** für Fett, Kursiv und Unterstrichen (im Dialog «Ribbon anpassen» › Weitere Befehle › Text änderbar): beim Bearbeiten auf die Markierung, auf der Folienfläche aufs gewählte Textobjekt.

## [3.12.36] - 2026-11-27

### Changed
- **Texte an Ort mit sichtbarer Formatierung bearbeiten** (Urs 27.11., Texteditor Häppchen T3): Doppelklick auf ein Textobjekt öffnet jetzt ein Bearbeitungsfeld, das den Text so zeigt wie die Folie — fett, kursiv, Farben, Marker, Grössen, Überschriften und Aufzählungspunkte — statt des Rohtexts mit den Zeichen. Schrift, Grösse, Farbe, Ausrichtung, Zeilenhöhe, Zeichenabstand, Gross/Kapitälchen und Drehung kommen vom Objekt; das Feld wächst in der Höhe mit. Esc verwirft, Klick daneben speichert. Eingefügt wird nur reiner Text (Zeilenumbrüche bleiben). Enter in einem Aufzählungspunkt beginnt einen neuen Punkt, Enter auf einem leeren Punkt beendet die Aufzählung (wie Word). Gespeichert wird weiter die Auszeichnung; unveränderte Texte werden nicht angetastet. Rechtschreibprüfung wie bisher.

## [3.12.35] - 2026-11-27

### Added
- **Präsentation am Ende ausblenden** (Urs 27.11.: «Wenn man in der letzten Folie ist … dann blenden wir die Präsentation einfach aus»): Steht der Präsentationsmodus auf der letzten Folie und sind alle Schritte gezeigt, blendet «weiter» (Tasten, Knopf, Beamer-Fenster, Fernsteuerung, Auto-Weiter) sanft zu Schwarz aus; «zurück» blendet wieder ein, nochmals «weiter» tut nichts. Beamer-Fenster und Anzeige-Geräte folgen über das neue Feld `blank` im Live-Kanal; ältere Folgende ohne das Feld zeigen die Folie weiter.

## [3.12.34] - 2026-11-27

### Fixed
- **Verlauf auf der Bühne wie in der Präsentation** (Urs 27.11.: Miniatur und Bühne sahen verschieden aus): Die Bühne zog den Verlauf über die Diagonale des Objekts, Präsentation und Miniaturen über Höhe/Breite (CSS). Jetzt rechnet die Bühne gleich.

## [3.12.33] - 2026-11-27

### Changed
- **Textobjekte zeigen im Editor die Formatierung** (Urs 27.11., Texteditor Häppchen T2): Auf der Folie im Editor steht der Text jetzt so, wie ihn die Präsentation zeigt — fett, kursiv, unterstrichen, durchgestrichen, Teilfarben, Marker, Teilgrösse, Gross, Kapitälchen, Code, Links, Überschriften und Aufzählungspunkte — statt des Rohtexts mit den Zeichen. Auch «Gross» fürs ganze Objekt ist auf der Bühne sichtbar. Wie in der Präsentation geben Leerzeilen keinen zusätzlichen Abstand, und sehr lange Wörter werden nicht mehr mitten im Wort umbrochen. Bearbeitet wird vorläufig weiter im Rohtext (Doppelklick); Bearbeiten mit sichtbarer Formatierung folgt.

## [3.12.32] - 2026-11-27

### Added
- **Text-Auszeichnung auch im Editor lesbar** (Urs 27.11., Texteditor Häppchen T1): Neue Datei `sf-markup.js` liest die Auszeichnung der Textobjekte (**fett**, *kursiv*, ++unter++, ~~durch~~, Farbe, Marker, Gross, Kapitälchen, `code`, Links, Listen, Überschriften) nach genau den Regeln der Präsentation in formatierte Abschnitte und schreibt sie aus einer Bearbeitung wieder zurück. Noch ohne sichtbare Wirkung; die Bühne nutzt es ab dem nächsten Schritt.
- **Teilgrösse im Text** `[size=NN]…[/size]` (NN in Pixel, 6–400): Präsentation, Vorschau und Exporte über HTML zeigen den Textteil in dieser Grösse.

## [3.12.31] - 2026-11-27

### Added
- **Kürzel für die Ebenen** (Urs 27.11.): Ctrl+↑ / Ctrl+↓ eine Ebene nach vorne/hinten, Ctrl+Umschalt+↑ / Ctrl+Umschalt+↓ ganz nach vorne/hinten, für alle markierten Objekte auf der Folienfläche (wie Google Slides). Änderbar unter Weitere Befehle; im Filmstreifen bleibt Ctrl+Umschalt+↑/↓ «Folie verschieben».

## [3.12.30] - 2026-11-27

### Fixed
- **Farbwähler im Verlauf bleibt auf dem Bildschirm** (Urs 27.11., zwei Monitore): Das Farbfeld jedes Verlaufspunkts steht links neben dem Namen statt am rechten Rand der Seitenspalte; der Farbwähler des Browsers öffnet so weiter innen.

## [3.12.29] - 2026-11-27

### Added
- **Verlauf mit beliebig vielen Farben** (Urs 27.11.: «ab wann die neue Farbe beginnt», «weitere Farben dazu fügen»): Der Verlauf ist eine Liste von Farbpunkten, je mit Farbe, Deckkraft und Position (0 % = Anfang, 100 % = Ende). «+ Farbe» setzt einen Punkt in die grösste Lücke, der Papierkorb entfernt einen (mindestens zwei bleiben, höchstens zwölf). Editor, Vorschau und Präsentation gleich; bestehende Verläufe bleiben wie sie sind.

## [3.12.28] - 2026-11-27

### Changed
- **Übersetzungen nachgeführt** (Urs 27.11.): fehlende Texte in Englisch (138), Französisch (204), Italienisch (211) und Rätoromanisch (211) ergänzt; keine Oberfläche fällt mehr auf Deutsch zurück. Rätoromanisch braucht eine Durchsicht durch jemanden, der Rumantsch Grischun spricht.

## [3.12.27] - 2026-11-27

### Added
- **Folienauswahl mit Umschalt+Pfeil erweitern** (Urs 27.11.): Im Filmstreifen und im Raster erweitert Umschalt+↑/↓/←/→ die Auswahl ab der angeklickten Folie (im Raster ↑/↓ je eine Zeile). Befehle «Folienauswahl … erweitern» unter Weitere Befehle. Auf der Folienfläche bleibt Umschalt+Pfeil das Verschieben um 10 px.

## [3.12.26] - 2026-11-27

### Fixed
- **Ziehpunkte am Rahmen greifen wieder** (Urs 27.11.): Der Auswahlrahmen kommt bei jeder Auswahl ganz nach oben. Vorher konnte ein Objekt (z. B. nach Ebenen-Änderungen) über dem Rahmen liegen; ein Griff an den Ziehpunkt verschob dann das Objekt statt es zu vergrössern.

## [3.12.25] - 2026-11-27

### Fixed
- **Tiefer gewähltes Objekt lässt sich fassen** (Urs 27.11.): Nach Ctrl+Klick nehmen die Objekte darüber keine Maus mehr an, bis du etwas anderes wählst oder auf eine leere Stelle klickst. So lassen sich Rahmen, Ecken und das Objekt selbst ziehen, ohne das obere zu verschieben.

## [3.12.24] - 2026-11-27

### Added
- **Ctrl+Klick wählt tiefer** (Urs 27.11.): Liegt ein Objekt über einem anderen, wählt Ctrl+Klick (Mac: Cmd+Klick) das Objekt eine Ebene darunter, jeder weitere Ctrl+Klick noch eine tiefer, nach dem untersten wieder das oberste. Umschalt+Klick bleibt Mehrfachauswahl.

## [3.12.23] - 2026-11-27

### Added
- **Verlauf mit Deckkraft je Farbe** (Urs 27.11.: «Alpha Kanal wählen», harter Schnitt): Unter Farbe 1 und Farbe 2 je ein Regler «Deckkraft» mit Zahl (0–100 %). Mit Farbe 2 auf 0 % läuft der Verlauf weich ins Durchsichtige aus. Editor, Vorschau und Präsentation gleich; bestehende Verläufe bleiben deckend (100 %).

## [3.12.22] - 2026-11-27

### Changed
- **Raster und Filmstreifen gleich** (Urs 27.11.): Ein Klick im Raster macht die Folie auch im Filmstreifen zur offenen Folie. Einfügen (Zwischenablage, neue Folie, Präsentation einfügen) setzt nach der gewählten Folie ein, bei mehreren nach der letzten.
- Miniatur-Grösse im Raster: Zahl mit «px» vom Hub-Baustein, doppelte Anzeige entfernt.

## [3.12.21] - 2026-11-27

### Changed
- **Abspiel-Anzeige in der Notizen-Leiste** (Urs 27.11.): «Abspielen · Folie x · Schritt y/z ✕» steht beim Abspielen mittig in der Notizen-Leiste an Stelle des Knopfs, nicht mehr über der Folie.

## [3.12.20] - 2026-11-27

### Added
- **Alle Objekte der Folie wählen** (Urs 27.11.): Auf der Folienfläche markiert Ctrl+A alle Objekte (Befehl «Folienfläche: alle Objekte wählen», änderbar unter Weitere Befehle). Im Filmstreifen und Raster wählt Ctrl+A weiterhin alle Folien, in Textfeldern den Text.

## [3.12.19] - 2026-11-27

### Added
- **Notizen ein- und ausblenden** (Urs 27.11.): Pfeil-Knopf links in der Notizen-Leiste klappt die Notizen ein wie die Seitenspalten; eingeklappt bleibt die Leiste mit «▶ Abspielen» unten. Gemerkt je Person; Befehl «Notizen ein-/ausblenden» unter Weitere Befehle (ohne Vorgabe-Kürzel).

## [3.12.18] - 2026-11-27

### Changed
- **Abspielen in der Notizen-Leiste** (Urs 27.11.): «▶ Abspielen» sitzt mittig in der Kopfzeile «Notizen zu dieser Folie» statt schwebend über der Folie.

## [3.12.17] - 2026-11-27

### Changed
- **Mehrere Objekte kopieren** (Urs 27.11.): Kopieren, Ausschneiden, Duplizieren und Einfügen nehmen alle gewählten Objekte (Ebenen-Reihenfolge bleibt); nach dem Einfügen sind alle gewählt. Auf einer anderen Folie landen sie an derselben Stelle, auf derselben Folie versetzt.

## [3.12.16] - 2026-11-27

### Added
- **Befehl «Alle Folien wählen»** (Urs 27.11.): im Filmstreifen und in der Rasteransicht, Vorgabe Ctrl+A, änderbar unter Ribbon anpassen › Weitere Befehle. In Feldern und auf der Folienfläche bleibt Ctrl+A wie gewohnt. Der Knopf «Alle» im Raster nimmt denselben Befehl.

## [3.12.15] - 2026-11-27

### Fixed
- **Markierung in der Effektliste** nimmt die Hub-Akzentfarbe statt einer festen Farbe (hell/dunkel).

## [3.12.14] - 2026-11-27

### Changed
- **Zahlenfelder und Schieber nach Hub-Standard** (Urs 27.11., Hub 2.37 HubNumberStep): Grosse Zahlenfelder (Kontur, Schritt, Tabelle, Medien-Verzögerung) als ‹ Zahl › mit grossen Knöpfen; kleine Felder (Menüband, Position/Grösse, Zacken) bleiben ohne Knöpfe (Urs 27.11.); alle Schieber (Deckkraft, Verlaufswinkel, Pfeil Spitze/Schaft, Laser, Rastergrösse) mit Zahlenfeld daneben. Eigenbau aus 3.12.11/3.12.13 entfernt.

## [3.12.13] - 2026-11-27

### Changed
- **Pfeil-Regler in einer Zeile mit Wert** (Urs 27.11.): «Spitze» und «Schaft» stehen nebeneinander über die volle Breite, je mit Zahlenfeld (%), das man kopieren und eintippen kann; Regler und Zahl bleiben gleich.

## [3.12.12] - 2026-11-27

### Changed
- **Abspielen im Editor wie Vorführen** (Urs 27.11.): Auf der Folienfläche gelten dieselben Vorgaben wie beim Vorführen: weiter mit Leertaste, Eingabe, →, ↓, Bild↓, zurück mit ←, ↑, Bild↑ (je Person änderbar unter Weitere Befehle).
- **Zeitsteuerung läuft beim Abspielen**: «Automatisch starten nach» und «Folie automatisch weiter» laufen jetzt auch im Abspielen-Modus des Editors.

## [3.12.11] - 2026-11-27

### Changed
- **Schritt (Klick-Nr.) mit grossen Knöpfen** (Urs 27.11.): Unter Einblenden und Ausblenden steht der Schritt als ‹ Nummer › in einer Zeile; die Knöpfe zählen eins hinunter/hinauf (mindestens 1), die Zahl bleibt von Hand eintippbar.

## [3.12.10] - 2026-11-27

### Added
- **Pfeil: Spitze und Schaft einstellbar** (Urs 27.11.): Format › Formen zeigt beim Pfeil die Regler «Spitze» (Länge der Spitze) und «Schaft» (Dicke). Editor und Präsentation rechnen gleich; bestehende Pfeile behalten ihre Form (Vorgaben 40 % / 30 %).

## [3.12.9] - 2026-11-27

### Changed
- **Effektliste: ein Klick wählt das Objekt** (Urs 27.11.): Klick auf eine Zeile unter Effekte › Reihenfolge wählt das Objekt auf der Folie, die Liste bleibt offen und markiert es. Doppelklick (oder Eingabe) öffnet wie bisher Einblenden zum Bearbeiten.

## [3.12.8] - 2026-11-27

### Added
- **Kürzel für «Abspielen»** (Urs 27.11.): Befehl «Abspielen (Knopf über der Folie)» im Katalog (Ribbon anpassen › Weitere Befehle), Vorgabe Ctrl+Enter, je Person änderbar; das Kürzel steht im Mouseover des Knopfs.

## [3.12.7] - 2026-11-27

### Changed
- **Abspielen über der Folie** (Urs 27.11.): Der Knopf «▶ Abspielen» steht oben in der Mitte der Bühne und ist in jedem Reiter sichtbar (vorher nur im Effekte-Bereich). Beim Abspielen steht an derselben Stelle der Hinweis mit Schritt und ✕.

## [3.12.6] - 2026-11-27

### Changed
- **Effekte › Reihenfolge markiert die Auswahl** (Urs 27.11.): Objekte, die auf der Folie gewählt sind (auch Teile einer gewählten Gruppe), sind in der Effektliste hervorgehoben und werden in den sichtbaren Bereich gerollt.

## [3.12.5] - 2026-11-27

### Changed
- Effekte-Reiter mit drei Untertabs wie bei Position: Einblenden, Ausblenden, Reihenfolge (je mit Symbol). Reihenfolge = Liste aller Effekte der Folie; ohne gewähltes Objekt nur sie, Einblenden/Ausblenden gesperrt mit Hinweis «Objekt wählen». Mit Objekt gilt der zuletzt benutzte Tab (je Person gemerkt), Vorgabe Einblenden; Doppelklick in der Liste springt auf Einblenden.

### Removed
- Klapp-Abschnitte Einblenden/Ausblenden (3.10.2) samt gemerkter Schlüssel fx_in_/fx_out_ und CSS.

## [3.12.4] - 2026-11-27

### Added
- Effektliste: Doppelklick wählt das Objekt und öffnet seine Effekte.

## [3.12.3] - 2026-11-27

### Added
- Editor: →/Leertaste/Bild↓ auf der Folienfläche (ohne markiertes Objekt) spielen die aktuelle Folie ab und gehen Schritt für Schritt weiter; nach dem letzten Effekt mit dem eingestellten Folienübergang zur nächsten Folie. ←/Bild↑ geht zurück, am Folienanfang auf die vorige Folie im Endzustand. Neue «Weitere Befehle» «Folienfläche: abspielen, weiter/zurück» (änderbar).

### Changed
- Abspielen ist kein Fenster mehr: das Bild liegt genau über der Folie, oben ein kleiner Hinweis «Abspielen · Folie x · Schritt y/z». Jeder Klick (auf der Bühne wird wie sonst ausgewählt) und jede andere Taste beenden es sofort und wirken gleich; Esc beendet ebenfalls. Der Editor folgt der abgespielten Folie (Filmstreifen, Mitlaufen mit Schritt).

### Fixed
- ↑/↓/←/→ nach Klick oder Ziehen im Filmstreifen wechseln die Folie wieder, statt den Filmstreifen zu scrollen: die Pfeiltasten wirken im zuletzt angeklickten Bereich (Filmstreifen, Folienfläche, Raster), auch wenn der Fokus verloren ging.

## [3.12.2] - 2026-11-27

### Changed
- Effekte › Einblenden/Ausblenden: «Animation kopieren/einfügen», «Mit vorherigem/Nach vorherigem» (bzw. «Mit nächstem/Beim nächsten Klick») und «Dauer»/«Automatisch starten» je in einer Zeile mit zwei gleich breiten Spalten, Knöpfe und Beschriftungen mit Hub-Symbolen; bei sehr schmaler Seitenleiste untereinander.
- Effektliste: Schritt-Abzeichen als Pillen («5 → 6», Ausblenden umrandet), auch zweistellig lesbar; Plakette auf der Bühne misst die Textbreite.
## [3.12.1] - 2026-11-27

### Changed
- «Ribbon anpassen» › «Weitere Befehle» (braucht Hub 2.36.3, Urs 27.11.): alle bisher fest abgefragten Tasten stehen mit ihrer Vorgabe im Katalog und sind umstellbar — Folien im Filmstreifen (vorige/nächste/erste/letzte), Präsentieren ab aktueller Folie (Umschalt+F5, Strg+P), Zoom +/−/einpassen und Notizen (Vorgabe leer), markierte Objekte löschen, Rasteransicht (Pfeile, Esc), Abspielen (weiter/zurück/schliessen), Zweitkürzel für Wiederholen, Folien löschen und Folien verschieben. Fest bleiben die Pfeiltasten zum Verschieben von Objekten auf der Folie.

## [3.12.0] - 2026-11-27

### Changed
- Menüband und «Ribbon anpassen» (Editor und Präsentation) laufen über die Hub-Bausteine (HubRibbon, braucht Hub 2.36.1): gleiche Optik, eigener Dialog entfällt.
- Tastenkürzel je Befehl und je Reiter im Anpassen-Dialog einstellbar, mit Prüfung auf doppelte und Browser-Kürzel; Alt antippen zeigt Tastentipps; Strg+F1 klappt das Menüband ein.
- Neue Befehle erscheinen in angepassten Menübändern an ihrer Standardstelle, entfernte bleiben weg (Feld `known` statt Nachrüst-Stand).

### Added
- Befehle «Folie nach oben/unten» (Strg+Umschalt+↑/↓).

## [3.9.8] - 2026-11-27

### Added
- Klick aufs Mausrad setzt den Zoom auf «Einpassen» bzw. die Rasteransicht auf Standardgrösse zurück.

## [3.9.7] - 2026-11-27

### Fixed
- Anzeige-Gerät/Mitlaufen: Hinweis «Zum Starten tippen» verschwindet nach dem Tippen.

## [3.9.6] - 2026-11-27

### Added
- Ctrl/Cmd + Mausrad zoomt die Folie im Editor bzw. die Miniaturen der Rasteransicht.

## [3.9.5] - 2026-11-27

- **«Neue Folie» ohne «Bitte warten»** (Urs 27.11.): Der Menüband-Knopf löste «Neue Folie» doppelt aus (ribbon.js-Trigger und Editor-Dispatcher), die zweite Auslösung lief in die Sperre. Doppelung entfernt; Folien-Schritte laufen jetzt nacheinander in einer Warteschlange: gleiche Aktion während sie läuft wird still verworfen, andere warten und laufen danach. Rückgängig/Wiederholen reihen sich ein, kein Schritt fehlt mehr im Verlauf. ASSET 732.

## [3.9.4] - 2026-11-27

- **Folienleiste und Seitenleiste ein- und ausklappbar wie im PD** (Urs 27.11.: «Mach die Seitenlisten noch ein und ausklapbar wie im PD»): Griff mittig am Rand der Spalte (`.hub-split__grip`, Pfeil zeigt die Richtung, Knopf mit Enter/Leertaste, Beschriftung «… ausblenden/einblenden»), Logik in `HubSplit` (Hub 2.34.2, Kopie `public/assets/js/hub-split.js` als Rückfall). Die Spalte bleibt mit Breite 0 im Raster, die Bühne wird breiter. Stand je Person serverseitig in `editor_ui.collapsed` und schon im ersten Bild gesetzt. Braucht Hub 2.34.2 (sonst bleibt der Griff verborgen). ASSET 731.

## [3.9.2] - 2026-11-27

- **Farbwahl nach Hub-Standard** (Regel Urs 09.11. «Markenfarben und Emojis: ein Standard»): Jedes Farbfeld der FolienSchmiede (Editor: Hintergrund, Textfarbe, Füllung, Verlauf, Kontur, Eigenschaften, Markieren/Textfarbe in der Auswahl, Iconify; Textvorlagen; Traktanden- und Logos-Import; Präsentieren: Zeitleiste, Laserpointer) ist jetzt `HubColorPicker`: Farbfeld, daneben «▾» mit den Markenfarben des Hubs als Punkte. `sf-color.js` hüllt jedes `<input type="color">` in den Baustein (Feld, id und Zuhörer bleiben; auch später eingefügte Felder). Pop-up im Menüband fest am Bildschirm, damit die Gruppenkante es nicht abschneidet.
- **Eine Quelle:** Markenfarben kommen nur noch aus der Palette des Hubs (`SfPalette`, signierter App-Aufruf `GET api/palette.php`, 10 Min. Zwischenspeicher in `data/cache/hub-palette.json`, als `<script id="hub-palette">` in jeder Seite).
- **Weg (Altes raus):** eigene Markenfarben-Liste (`brand_colors` in config.json, Vorgaben in config.php, Bearbeiten im Reiter Farben, Nachholen in `--settings`), alle eigenen Farb-Schnellwahlen (Menüband-«Marken ▾», Swatch-Reihen, Import-Farbmenü, Präsentieren-Farbmenü) samt CSS und Sprachschlüsseln. Reiter Farben zeigt die Hub-Palette nur noch an, Admins mit Knopf «Im Hub bearbeiten» (Hub › Einstellungen › Branding).
## [3.9.1] - 2026-11-27

- **Editor-Spalten verstellbar wie im Hub** (Urs: «Die Spalten kann ich auch nicht vergrössern und verkleinern. Mach die so wie im Hub Vorgegeben.»): Folienleiste links und Seitenleiste rechts haben den Hub-Trenner (`HubSplit`, `.hub-split__resize--end`/`--start`, Lab › Layout): ziehen oder Pfeiltasten. Breite je Person serverseitig (`editor_ui.splits` über `user_api.php set_editor_ui`), Grenzen links 160 px bis 40 % und rechts 260 px bis 50 % der Fensterbreite. Miniaturen und Bühne passen sich über ihre ResizeObserver an. `hub-split.js` kommt vom Hub (`sf_hub_asset`), eigene Kopie nur als Rückfall.
- **Filmstreifen bleibt stehen** (Urs: «Wenn ich da was lösche, dann spult der Filmstreifen immer von anfang bis zu dem Punkt …»): Beim Neuaufbau (Löschen, Verschieben, Einfügen, Duplizieren, Rückgängig) bleibt die Bildlaufposition; die aktive Folie wird nur ohne Animation knapp in den Blick geholt, wenn sie ausserhalb liegt. Gleich in der Rasteransicht und beim Folienwechsel. Nach dem Speichern wird wie bisher nur die eine Miniatur ersetzt.
- Notizbereich: Höhen-Trenner jetzt auch mit Pfeiltasten (auf/ab je 24 px), Zeigerereignisse (Touch/Stift) und Fokus sichtbar.

## [3.9.0] - 2026-11-27

- **Schriften aus dem Hub** (Urs 27.11.: Ordner mit dem FF-Picker im Hub, «für die verschiedenen Programme»): Editor, Presenter, Vorschau, Zuschauer/Player laden `<Hub>/api/fonts.php?css=1`; jede Schriftwahl bietet die Hub-Schriften zuoberst an. Eigene Schriften-Upload-Verwaltung entfernt, Reiter «Schriftarten» verweist auf Hub › Palette › Schriften. Übergang: früher hochgeladene Schriften laufen weiter (auch als Alias ohne Schnitt-Wort). `scripts/schriften-in-hub.php` kopiert sie in den Hub-Ordner. Braucht Hub 2.34.0. Assets 727.

## [3.8.3] - 2026-11-27

- **Einstellungen wieder vollständig** (Urs: «Bei den Einstellungen müsste ich nun aber auch die Einstellungen machen können, die ich zuvor gemacht habe» / «Also Vorlagen definieren. Schriftvorlagen, Dann Schriftarten etc.»): Hub › FolienSchmiede › Modul-Einstellungen und neu der Knopf «Einstellungen» auf der Startseite führen zu einer Reiterleiste (Hub-Stil `hub-list-tabs`): Folienvorlagen (mit Vorlagen-Ordner, jetzt für alle), Textvorlagen, Vorlageelemente, Schriftarten, Farben; für Admins dazu Allgemein (Seitentitel, Logo), Rechtschreibung (LanguageTool), Medien (Pixabay, Iconify, Openclipart). Vorher zeigte Modul-Einstellungen nur admin_settings.php (Vorlagen-Ordner + Admin-Abschnitte), die Vorlagen-Seite war von nirgends verlinkt.
- Felder im Lab-Stil (`hub-admin-field`/`hub-admin-check`), automatisches Speichern mit «speichert …/gespeichert» statt Speichern-Knöpfen (Allgemein, Rechtschreibung, Medien, Textvorlagen, Vorlageelemente, Farben); Logo lädt nach der Wahl im FileForge-Dialog sofort hoch. LanguageTool-Adresse mit HubUrl (Browser `hub-url.js`, Server `src/HubUrl.php`, Kopie aus dem Hub).
- Weg (Altes raus): SMTP-Abschnitt, Testmail (`admin_api.php`), `SmtpMailer`, SMTP-/Registrierungs-Vorgaben in Config/Demo, Rollen-Nachtrag «erster Benutzer wird Admin» in config.php. Die FolienSchmiede verschickt keine Mails mehr.
- Übernahme: `php scripts/migrate-to-ff.php --source=<alt> --settings [--run]` holt Seitentitel, Logo, LanguageTool, Pixabay, Iconify, Openclipart, Markenfarben, Textvorlagen, Vorlageelemente und Logos-Importvorlagen aus der alten Installation, nur wo neu leer oder ab Werk; Sicherung `*.vor-settings-*`; Ausgabe nur Schlüsselnamen.

## [3.8.2] - 2026-11-27

- **Folienschrift im Editor** (Urs: «Schrift stimmt irgend wie auch noch nicht»): Die Übernahme aus der alten FolienSchmiede brachte die hochgeladenen Schriften nicht mit (`custom_fonts` in config.json und Dateien in `public_html/uploads/fonts`; Biel: «Myriad Pro»). Die Editor-Bühne (Canvas) fiel deshalb auf die Serif-Vorgabe des Browsers, Miniaturen/Präsentation (HTML, `font-family:X,sans-serif`) auf eine serifenlose Ersatzschrift. `Migration` holt die Schriften jetzt nach (nur fehlende, Datei nie ersetzt, im Protokoll gezählt); ein erneuter `migrate-to-ff.php … --run` holt nur das Fehlende.
- Editor-Bühne fällt bei fehlender Schrift wie die Präsentation auf `sans-serif` (Konva-Text), der gespeicherte Familienname bleibt.

## [3.8.1] - 2026-11-27

- **Kein Sand-Flackern beim Neuladen** (Urs: «Wenn ich das neu lade, kommt immer zuerst die sandfarbene Oberfläche»): SlideForge merkt sich den vom Hub gemeldeten Fenster-Stil und Akzent (Hell und Dunkel, von cf-theme.js geprüft) je Person (`users.json` `hub_look`) und setzt ihn beim nächsten Laden schon serverseitig ins erste Bild (`<html>`-Attribute und `window.__cfDialogChromePrefs`), wie OfficeForge seit 16.10. Vorher galt bis zur Nachricht des Hubs nur der eine Wert der Rahmenadresse (bei «System» der Dunkel-Wert, ohne Akzent gar keiner) oder die Sitzung. ASSET 724.

## [3.8.0] - 2026-11-27

- **Vorschau auf Gerät (Mitlaufen)** (Urs: «einen Player, der mir immer anzeigt, was ich gerade formatiere»): Ansicht › Vorschau hat neben «Vorschau» nur noch **«Auf Gerät»**; «Fenster» und «Lokal» sind weg. Der Knopf öffnet das Geräte-Raster im Modus Mitlaufen: Das gewählte Anzeige-Gerät zeigt laufend die Folie, die im Editor bearbeitet wird, und übernimmt jede gespeicherte Änderung, ohne die Seite neu zu laden (nur geänderte Folien werden ausgetauscht; Vollbild, Ton und Tipp-Freigabe bleiben). Die Kachel «Web» öffnet dieselbe Mitlauf-Ansicht in einem eigenen Fenster dieses Browsers. Leeren oder eine Präsentation senden beendet das Mitlaufen.
- Weg: Der Editor meldet Folie und Speicherstand in den Live-Zustand (`live.php`, Kanal «editor», Recht Bearbeiten); Gerät/Fenster fragen im bestehenden 400-ms-Rhythmus ab. Kein neuer Takt. Gerät senden prüft wie bisher canView, Bespielen prüft der Hub.
- Angepasste Menübänder: «Fenster»/«Lokal» werden zu «Auf Gerät»; «Folien löschen» (3.7.0) wird einmalig nachgerüstet (Layout-Stand, später Entferntes bleibt weg).

## [3.7.0] - 2026-11-27

- **Rückgängig/Wiederholen für Folien-Aktionen** (Urs: «Ja und kann ich auch mehrere Folien gleichzeitig löschen?»): Präsentation einfügen, Einfügen aus der Zwischenablage, Löschen, Ausschneiden, Duplizieren, Neue Folie und Verschieben legen den Folienstand in den Verlauf (30 Schritte). Strg+Z/Strg+Y und die Menüband-Knöpfe nehmen zuerst die Inhaltsschritte der offenen Folie, dann die Folien-Aktionen. Neuer Schreibweg `restore_slides` (Recht Bearbeiten + CSRF wie die übrigen); Folien, die es noch gibt, behalten ihren heutigen Inhalt. Medien in assets/ bleiben liegen.
- **Mehrere Folien löschen:** Mehrfachauswahl auch in der Folienleiste (Strg/Cmd-Klick einzeln, Umschalt-Klick Bereich, markiert, `aria-selected`). Entf/Rücktaste, ✕ und neuer Menüband-Knopf Einfügen › «Folien löschen» löschen alle markierten nach Rückfrage («3 Folien löschen?»); die letzte Folie bleibt. Ausschneiden, Kopieren und Duplizieren nehmen dieselbe Auswahl.

## [3.6.4] - 2026-11-27

- **FileForge-Dialog statt «Lokale Medien öffnen»** (Urs: «Das öffnet aber immer noch das Lokale Medien öffnen ding und nicht der FF Piker»): Menüband Einfügen › «Präsentation einfügen» wählt die Datei mit HubFiles.choose (pptx/odp/xlsx/chs/zip/html/cfs); api.php holt sie als die Person über AppCall (`FfFile::fetchTemp`) und gibt sie dem bestehenden Einfügen. Ebenso Import (import.php, inkl. Logos-Erkennung über den Dateianfang vom Server), Traktanden-Import und Zusatz-PowerPoint (agenda.php), Folien-Set importieren (templates.php) und Logo (Administration; SVG wird jetzt entschärft). Medien-Seitenleiste: Knopf «Aus Dateien einfügen». Hochladen vom Rechner bietet der Dialog selbst.

## [3.6.3] - 2026-11-27

- **Ctrl+R im Hub bleibt in der Folie** (Urs: «Wenn ich ctrl+r klicke lande ich auf dem Dashboard statt in der Folie»): Startseite, Editor und Presenter melden dem Hub-Rahmen ihren Pfad (`hub-app-ort`, Hub ≥ 2.33.9; Editor/Presenter mit `slide=` und FileForge-Verweis `ref=`). Ist die Arbeitskopie beim Neuladen schon aufgeräumt, öffnet die Startseite die Datei neu aus FileForge (mit Hinweis) statt «kein Zugriff».

## [3.6.2] - 2026-11-27

- **Medien-Seitenleiste füllt die Höhe** (Urs: «Halbwegs repariert»): Die Liste reicht bis unten, Bildlauf nur in der Liste; vorher fester Kasten von ~240 px.

## [3.6.1] - 2026-11-27

- **Farben aus der Hub-Einstellung** (Urs 27.11.: «Farb Design vom SlideForge stimmt übrigens immer noch nicht»): `sf_hub_asset()` nimmt grundsätzlich die Datei des Hubs, die Kopie in `public/assets/` nur als Rückfall. Die veraltete eigene `cf-theme.js` hatte die Akzent-Nachricht des Hubs ignoriert, die Oberfläche blieb Sand. Feste Beigewerte (Schachbrett um die Folie, Scrim, Overlay, Schatten) auf Hub-Töne.
- **Medienliste im Editor** (Urs: «Darstellung stimmt auch noch nicht»): Einträge werden nicht mehr zusammengedrückt, Vorschau 3:2, Name mit Auslassungspunkten, Aktionen in eigener Zeile, Knöpfe im Hub-Stil.

## [3.5.0] - 2026-11-27

- **Medien über den FileForge-Dialog** (Urs 27.11.: «FF Piker verwenden, bei Bilder, Audio Video auch»): Einfügen › Bild/Audio/Video, Ersetzen in den Eigenschaften und Folienhintergrund Bild/Video wählen die Datei mit `HubFiles.choose` (Hochladen vom Rechner im Dialog). `upload.php` holt sie als die Person über AppCall (`FfFile::read`) und legt eine Kopie in `assets/` (steckt in der .cfs). Eigene Datei-Inputs und der direkte Upload-Weg entfernt; Grenzen Grösse/Dateityp bleiben.

## [3.2.0] - 2026-11-27

- **Übernahme des Altbestands** (H6, Entscheid Urs: in «Meine Ablage», ohne Freigaben): `php scripts/migrate-to-ff.php --source=<alt> [--run]`, Probelauf ohne `--run`, Protokoll in `data/migration/`, sichtbar im Task Manager des Hubs.
- **Öffnen aus FileForge ohne Zeitfenster**: der Haken prüft nur das Recht, geladen wird im Browser (`index.php?open=`).
- **Neu aus Vorlage** zeigt die Vorlagen aus dem eingestellten Ordner (FileForge ≥ 1.18.1, Aktion `list`).
- **Vorschaubild** `thumb.png` in jeder .cfs (erste Folie, schematisch).
- **Präsentationen ausserhalb von FileForge** (Logos-/Agenda-Import) speichert «Speichern unter …» als .cfs in FileForge.
- **Entfernt:** WebDAV-Laufwerke, Freigaben in der FolienSchmiede, öffentlicher Zuschauer-Link (`view.php`), Teilen-Dialog. Freigeben geht über FileForge.

## [3.0.0] - 2026-11-27

- **Läuft im Hub** (Urs 27.11.: «slide Forge ganz in den Hub integrieren»): Ordner `public_html/` heisst `public/`; SlideForge liegt im Web-Share des Hubs und ist unter `<Hub>/slideforge/` erreichbar (NPM bildet `/slideforge/` auf `/slideforge/public/` ab). Basispfad über `sf_base()`.
- **Anmeldung nur über den Hub**: `Auth::bootstrapHub()` übernimmt die Sitzung aus `SharedAuth::bootstrapModule`, Benutzer-ID = Personenschlüssel des Hubs (`ct:<id>`/`u:<name>`), Administrator = Gruppe `admins` im Hub. Eigene Sitzung `SFSESSID` mit Pfad `/slideforge/`.
- **Entfernt**: Login, Registrierung, E-Mail-Bestätigung, Einladungen, Abmelden, Passwort und Konto im Profil, Benutzerverwaltung, Theme-/Sprachumschalter, PWA (Manifest, Service Worker), App-Leiste (HubDock, Launcher), eigene Kopien von SharedAuth und HubPersonKey, `demo-reset.php`, Auslieferungsskripte `.deploy/` und `docker/` des eigenen Containers.

## [2.1.33] - 2026-11-14

### Changed

- Präsentationsmodus: Vollbild-Knopf oben links entfernt (Ribbon-Icon und Taste F/F5 bleiben).

## [2.1.32] - 2026-11-14

### Added

- Taste F5 startet das Vollbild (Konsole und Beamer-Fenster, wie in PowerPoint).
- Fernsteuerung am Tablet: Presenter-Stick/Pfeiltasten schalten die Folien.

## [2.1.31] - 2026-11-14

### Fixed

- Präsentation: Pfeiltasten/Presenter schalten auch, wenn das Beamer-Fenster den Fokus hat (Tasten gehen an die Konsole).

## [2.1.30] - 2026-11-14

### Fixed

- Präsentationsmodus: Navigationstasten werden sofort beim Laden gebunden, nicht erst wenn der Folien-Frame bereit ist.

## [2.1.29] - 2026-11-14

### Fixed

- Präsentationsmodus: Navigationstasten (Presenter) im Capture-Durchgang, Seite holt sich beim Start den Fokus.

## [2.1.28] - 2026-11-14

### Fixed

- Präsentationsmodus: Presenter-Tasten (Bild auf/ab, Pfeile) schalten auch, wenn nach einem Klick ein Knopf den Fokus hat; Pfeil auf/ab blättert.

## [2.1.27] - 2026-11-14

### Added

- Präsentationsmodus: Vollbild als Ribbon-Befehl (Icon hinter «Notizen»).

## [2.1.26] - 2026-11-14

### Changed

- Editor und Präsentationsmodus ohne Kopfleiste (mehr Platz auf dem Tablet); Titel steht neben «← Dashboard».
- Präsentationsmodus: Vollbild-Knopf und Taste F.

## [2.1.25] - 2026-11-06

### Fixed

- Hängende Anfragen (504 im Hub-Embed): `Storage` sperrt eine Datei, die der Request schon exklusiv hält, nicht ein zweites Mal (Selbst-Deadlock); Dateisperren warten höchstens 15 Sekunden und melden dann einen Fehler.


## [2.1.24] - 2026-11-05

### Changed

- Hub-Leiste: Personen-Kennung `ct:<Personennummer>` / `u:<name>` über `HubPersonKey` (shared), statt blosser Zahl; keine Datenmigration


## [2.1.23] - 2026-11-05

### Changed

- Stand der Auslieferung 04.11. (ASSET_VERSION 690: Agenda-Import, Präsentation einfügen, Excel-Import); VERSION für den Hub-Installer nachgezogen


## [2.1.22] - 2026-08-09

### Changed

- merge: Morgen-WIP aus Stash wiederherstellen
- fix: Presenter stumm, Ton nur auf Zuschauer-Ansicht
- WIP on main: e55370b chore(release): v2.1.18
- index on main: e55370b chore(release): v2.1.18
- untracked files on main: e55370b chore(release): v2.1.18


## [2.1.21] - 2026-08-09

### Changed

- fix: Ton bei Medien-Steuerung auf der Presenter-Konsole hörbar


## [2.1.19] - 2026-08-09

### Changed

- feat: Media-Leave-Confirm und Seek im Präsentationsmodus


## [2.1.18] - 2026-08-02

### Changed

- fix: User-Menü im Hub-Embed nicht doppelt anzeigen


## [2.1.17] - 2026-08-02

### Changed

- fix: Dashboard-Crash durch \$shared in user_menu behoben


## [2.1.16] - 2026-08-02

### Changed

- fix: Hub-Dock trotz sticky auth_via=local wieder anzeigen


## [2.1.15] - 2026-08-02

### Fixed

- Launcher: Hub-Login zeigt wieder den vollen Programm-Dock (shouldUseHubLogin)
- Embed-Erkennung nur noch via hub_theme (kein generisches iframe-Hide)

## [2.1.14] - 2026-08-02

### Fixed

- Launcher: Hub-Session erkennen; lokales Logo ohne Dock-Label
- Dialog-Bridge: lazy Upgrade, kein Host-Umhängen

## [2.1.13] - 2026-08-02

### Added

- HubFloatDialog (globale Klassen): schwebende Dialoge mit Min/Max, 8-Resize, fitContent
- Launcher: voller Dock bei Hub-Login, ein CF-Logo bei lokalem Login

### Changed

- FolienSchmiede im Hub wie SendeSchmiede (`external` + `hubAuth`); Embed blendet SF-Dock aus

## [2.1.12] - 2026-08-02

### Fixed

- Present-Notizen: Kontrast zur Folienfarbe (helles UI-Theme lesbar)

## [2.1.11] - 2026-08-02

### Added

- Present: Notizen-Einstellungen im Ribbon (offen / geschlossen / übernehmen)

## [2.1.10] - 2026-08-02

### Changed

- Topbar: HubUserMenu-Standard (Anzeigename-Chip; Sprache/Darstellung im Menü)

## [2.1.9] - 2026-08-02

### Changed

- Notizen-Overlay nach unten einklappen (Register bleibt); Deploy-Regel im Repo


## [2.1.8] - 2026-08-02

### Changed

- chore: Regel — nach Umsetzung sofort Release/Deploy
- fix: Notizen-Overlay nach unten einklappen


## [2.1.7] - 2026-08-02

### Changed

- **Notizen-Overlay:** Ausblenden nach unten; horizontales Register bleibt zum Einblenden

## [2.1.6] - 2026-08-02

### Added

- **Notizen-Overlay einklappbar** — Tippen auf die Fläche schiebt Notizen zur Seite; Register rechts blendet sie wieder ein (touch-tauglich)

## [2.1.5] - 2026-07-29

### Changed

- chore: snapshot current module state


## [2.1.4] - 2026-07-28

### Added

- **Present-Ribbon** — konfigurierbar wie im Editor (Anpassen, Tabs/Gruppen, `present_ribbon_layout`)
- Tab **Ansicht:** Steuerungsleiste (Panel-Toggles), Timer/Zeitleiste/Uhr/Laser als Dialoge
- Fortschritt & Navigation als eigene Ribbon-Toggle-Befehle (Editor + Present)

### Changed

- Editor-Anzeige: nur Fortschritt/Navigation; Link und Bildschirm nur noch im Präsentationsmodus
- Present-Tab «Einstellungen» → **Ansicht**; dezente Spalten-Trenner; Abstände in Zuschauer-/Steuerungs-Gruppen

## [2.1.3] - 2026-07-27

### Added

- **Konfigurierbares Ribbon** — Tabs/Gruppen/Befehle anpassen, Peek, Standard-Layout inkl. Ansicht→Vorschau/Fenster/Lokal
- **Theme** Tag / Nacht / System (Prefs + `cf_theme`-Cookie)
- Dashboard Phase 1; einheitliche Dialoge (`.sf-dialog-*`); Zoom-Stepper; Einstellungen als Ribbon-Widgets

### Fixed

- Hub→SlideForge: fehlende Shared-Helpers im Docker-Container (500 nach Login)
- Diverse Ribbon-/Editor-/Raster-Fixes (siehe AENDERUNGEN C)

## [2.1.2] - 2026-07-08

### Changed

- **Raster-Ansicht:** Meta-Zeile pro Kachel — Folien-ID, Übergangs-Icon, Zeit links; Effektname (z. B. „Schieben“) rechtsbündig

## [2.1.1] - 2026-07-08

### Added

- **Raster-Ansicht:** Folien per Drag & Drop sortieren (wie Filmstreifen)
- **Raster-Ansicht:** Steuerung pro Kachel — Präsentieren ein/aus, Duplizieren, Löschen
- **Raster-Ansicht:** Miniatur-Grösse per Schieberegler (Statusleiste), gespeichert pro Benutzer
- **Dokumentation:** `docs/AENDERUNGEN.md` (Bugs & Features A→B→C), `docs/BACKLOG.md`

### Fixed

- Vorlageelemente: Speichern schliesst den Dialog nach erfolgreichem Speichern
- Editor-Ebenen: keine „Ghost-Ebenen“ mehr beim Sortieren (Layer-Reorder korrigiert)
- Editor: leere Zustände im Objekte-/Elemente-Bereich zentriert dargestellt

## [2.1.0] - 2026-07-07

### Added

- **Folien-Sets (Layout-Sets):** Mehrere Layout-Folien pro Set, Set-Editor, Element-Zonen, Platzhalter-Rollen
- **Logos-Import:** HTML-Export aus Logos Sermon Builder → Folien mit Layouts + Sprechernotizen
- **Logos-Zuordnung** pro Set (Folien vs. Notizen vs. nicht verwendet)
- **Vorlageelemente:** Modal zur Textvorlagen-Verknüpfung; Standard-Fallback-Textvorlage
- **Set-Import/Export** als `.chs` (ZIP-Archiv)
- **Standard-Set „Schlicht“** in `seed/layout-sets/schlicht/` für Neuinstallationen
- **Vorlage anwenden** in Präsentationen mit verknüpftem Folien-Set
- **Editor:** Vorlagen-Accordion (Ebenen → Objekte → Vorlagen), Raster-Ansicht im Hauptfenster (Toggle)
- **Editor:** Raster-Ansicht und Masterfolie in linker Menüleiste
- i18n für Set-/Logos-Funktionen in DE, EN, FR, IT, RM

### Changed

- Editor: Folien-Raster ersetzt separates Modal — Ansicht wechselt im Hauptbereich
- Editor: Rechte Sidebar mit einheitlichem Scroll-Verhalten

### Fixed

- Layout-Folien ohne `layoutKey` erscheinen in der Vorlagen-Auswahl (eindeutige `slide.id`)
- Editor: Doppelte Scrollbalken in der rechten Sidebar behoben

## [2.0.3] - 2026-07-06

### Changed

- feat: Plan B — Folien-Raster, Live-Sync, Release-Deploy-Hooks
- chore: Abschluss v2.0.x — Docs sync, Patch-Skript entfernt
- docs: README Mobile-Abschnitt und Release v2.0.2

## [2.0.2] - 2026-07-04

### Added

- **PWA (Progressive Web App):** `manifest.php`, Service Worker (`sw.php`), App-Icons — installierbar auf Android/iOS („Zum Home-Bildschirm“ / „App installieren“), `display: standalone`, Start auf dem Dashboard

## [2.0.1] - 2026-07-04

### Added

- **Feature-Tour (Demo):** Folien „Mobile Fernsteuerung“ mit Screenshot in DE / EN / FR / IT / RM
- Screenshot-Asset `ui-remote.png` und erweitertes Capture-Skript (`capture_feature_tour_screenshots.py`)

### Fixed

- **QR-Code** im Present-Menü: PHP-Warnungen aus phpqrcode zerstörten die PNG-Ausgabe — Konstanten-Guards und sauberer Output-Buffer in `RemoteQr.php`

## [2.0.0] - 2026-07-04

### Added

- **Mobile Fernsteuerung:** Smartphone-Dashboard (Listenansicht), `present_remote.php` für Foliensteuerung über Internet (HTTPS + `live.php`)
- **Remote-Oberfläche:** Tabs Folie, Vorschau, Uhr (analog mit Zahlen), Timer (Studiouhr), Laser; Fortschrittsbalken rechts am Handy (Timer-Sync)
- **QR-Code** im Präsentationsmodus (Menü „Präsentieren“) für schnellen Remote-Zugang — serverseitig via `qr.php` / phpqrcode
- **Laser vom Handy:** Touch-Fläche auf der Remote-Oberfläche steuert den Laserpointer am Desktop-Present
- Mobile Erkennung (`Mobile.php`, `mobile-detect.js`, max-width 767px; `?mobile=1` / `?desktop=1` zum Testen)
- Editor auf Smartphones gesperrt mit klarer Meldung; iPad/Tablet ≥768px = Desktop-UI
- Anzeige „Handy verbunden“ im Präsentationsmodus; Remote-Link kopieren
- `remote_slide.php` für Folien-Vorschau auf der Remote-Oberfläche

### Changed

- `live.php` erweitert: Remote-Schritte, Laser-Sync, Session-Heartbeats, Present-Config-Sync; View-Recht für Remote-Aktionen
- Present-Modus: schnellerer Laser-/Remote-Poll, Menüs schliessen bei Klick ausserhalb

### Fixed

- Mobile-Remote: Panel-Sichtbarkeit (`hidden`-Attribut vs. CSS), Laser-Bewegung (Throttle statt Debounce)
- QR-Code: zuverlässige serverseitige PNG-Generierung (kein fehleranfälliger Client-Generator)

## [1.0.4] - 2026-07-04

### Added

- **WebDAV integration:** per-user cloud/NAS drives in profile (up to 10, encrypted credentials); browse folders in the editor media tab and import images, SVG, audio, and video
- WebDAV lightbox preview for images, SVG, audio, and video before import
- Admin settings split into tabs: General, SMTP, Spellcheck, Media, Users

### Changed

- Media import buttons: **On slide** (primary) before **As background** (Pixabay, WebDAV)
- SVG images preserve aspect ratio when inserted on the canvas
- Demo showcase and feature tour updated for WebDAV

### Fixed

- WebDAV import JSON errors for large media files (size validation and error handling)

## [1.0.3] - 2026-07-04

### Added

- **Openclipart integration:** search and import free SVG cliparts in the editor (no API key)
- **Remove background** on image objects (light backgrounds for SVG and raster images)
- Meaningful layer names for imported media (icons, cliparts, Pixabay)
- Compact SVG/icon preview in the properties panel

### Changed

- Media tab buttons for Pixabay, Iconify, and Openclipart now show icons
- Demo showcase and feature tour updated for new media features

## [1.0.2] - 2026-07-04

### Added

- **Iconify integration:** search SVG icons from 150+ sets in the editor (no API key)
- Icon color picker in the search dialog and on the slide (brand palette supported)
- Server-side SVG tinting for preview, presentation, and export

## [1.0.1] - 2026-07-04

### Added

- Optional spellcheck before entering presentation mode (user setting in editor)
- Feature tour v2: navigation slide, UI screenshots, multilingual tours (DE/EN/FR/IT/RM)
- Improved LanguageTool integration: loading UI, re-check button, markdown list handling, name-variant hints
- Invite management moved to admin user-management tab with optional email delivery

### Changed

- README restructured: feature overview by area, installation guide, AI disclaimer
- Animation and transition pickers use icon grids instead of dropdowns
- Public view links can show navigation controls when enabled on the presentation

## [1.0.0] - 2026-07-03

### Added

- Self-hosted, file-based multi-user editor for [reveal.js](https://revealjs.com) presentations
- Canvas editor (Konva.js): shapes, text, images, video, animations, templates
- Presentation mode with live sync, offline HTML/ZIP export, PDF, PPTX, and ODP export
- PPTX import, user roles, SMTP mail, invite links, DE/EN/FR UI
- Seven default slide templates seeded on first admin registration

[1.0.3]: https://github.com/uwunderli/slideforge/releases/tag/v1.0.3
[1.0.2]: https://github.com/uwunderli/slideforge/releases/tag/v1.0.2
[1.0.1]: https://github.com/uwunderli/slideforge/releases/tag/v1.0.1
[1.0.0]: https://github.com/uwunderli/slideforge/releases/tag/v1.0.0
