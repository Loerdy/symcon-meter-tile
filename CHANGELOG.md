# Changelog

Alle nennenswerten Änderungen an diesem Projekt werden hier dokumentiert.
Das Format orientiert sich an Keep a Changelog, die Versionierung an Semantic Versioning.

## [Unreleased]

## [0.1.0] - 2026-12-29

### Added

- Kachel (HTML-SDK) für einen oder mehrere Zähler mit Rollenzählwerk, Verbrauch für Tag, Monat und Jahr samt Vergleich mit dem vorherigen Zeitraum bis zum gleichen Zeitpunkt und blätterbarem Diagramm.
- Verbrauch seit der letzten Ablesung je Zähler, wahlweise mit abgelesenem Zählerstand, samt Diagramm und Vergleich mit dem Vorjahreszeitraum.
- Mehrere Ablesungen je Zähler: Die maximierte Kachel vergleicht die Zeiträume dazwischen mit Verbrauch gesamt und pro Tag. Ein bereits eingetragenes Ablesedatum wird übernommen.
- Ein Zähler kann die Ablesedaten eines anderen Zählers derselben Instanz übernehmen.
- Einstellung, ob die normale Kachel den Verbrauch dieses Jahres oder seit der letzten Ablesung zeigt.
- Name, Typ, Zählernummer, Standort, Einheit, Nachkommastellen und Eichjahr je Zähler einstellbar.
- Eigene Ansichten für die maximierte Kachel auf Desktop, Tablet und Handy mit Zählerliste, Werteachse und Vorzeitraum im Diagramm. Bis zu drei Zähler stehen nebeneinander über dem Inhalt, mehr in einer Liste daneben.
- Deutsche Übersetzung.

### Fixed

- Antwortet das Archiv nicht, erscheint ein Hinweis statt eines Verbrauchs von 0.
- Nach dem Umsortieren der Zähler zeigt das Diagramm keine Werte eines anderen Zählers mehr.
- Blättern bleibt nicht mehr hängen, wenn die Archivierung abgeschaltet wurde.
- Ausgewählte Balken und der Tastaturfokus bleiben bei einer Aktualisierung erhalten.
- Das Zählwerk rundet nicht mehr auf.
