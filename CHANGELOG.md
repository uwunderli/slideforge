# Changelog

All notable changes to this project are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).








## [4.39.5] - 2026-12-05

### Changed
- Import: importierte Text-Objekte tragen die Rolle des Layouts (Überschrift → Titelrolle des Layouts, Fliesstext/Liste → Inhaltsrolle bzw. Untertitel beim Layout «Titel»); `LayoutSet::applyLayoutToSlide` verteilt damit nach Rollen, nur Objekte ohne Rolle nach Lesereihenfolge (dort Aufzählungen zuletzt, nie als Titel). Aufbauende Liste ohne `layout`: Layout «Überschrift und Inhalt»; die Schrift der Liste wird nach dem Anwenden an die Fläche angepasst (56…32 px bei 1920 Breite), `[color]`-Absatzformat bleibt.

