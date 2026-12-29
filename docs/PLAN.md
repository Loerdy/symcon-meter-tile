# Zähler-Kachel – Umsetzungsplan

Stand: 29.12.2026. Der Code für Version 0.1.0 liegt im Repository. Er ist mit den Symcon-Stubs und simulierten Archivdaten geprüft, aber noch nicht in IP-Symcon.

## 1. Entscheidungen

| Thema | Entscheidung | Grund |
|---|---|---|
| Repository | eigenes, getrennt von BWTPerla | Zähler haben mit der Enthärtungsanlage nichts zu tun; beide lassen sich einzeln installieren |
| Aufbau | eine Instanz mit einer Liste von Zählern | eine Kachel für alle oder mehrere Instanzen für einzelne Kacheln |
| Daten | Verweis auf die Originalvariable, Verbrauch aus dem Archiv | keine doppelte Datenhaltung |
| Statusvariablen | keine | Lizenzlimit |
| Verbrauch seit Ablesung | ein Datum je Zähler, Zählerstand freiwillig | Zähler werden zu verschiedenen Terminen abgelesen; mit Stand passt der Wert genau zur Abrechnung |
| Normale Kachel | Jahr oder seit Ablesung, je Instanz | einheitlich für alle Zähler der Kachel |
| Darstellung | Rollenzählwerk mit roten Nachkommastellen | sieht aus wie der echte Zähler |

## 2. Datenfluss

```text
Variable ── VM_UPDATE (2 s gesammelt) ──→ Zählerstand ─┐
Archiv ──── alle 5 min: Stunde/Tag/Monat ─→ Verbrauch ─┼→ Kachel
Kachel ──── LoadSeries (Blättern) ──→ Archiv ──────────┘
```

## 3. Schritte

- [x] Zwei GUIDs eintragen (`library.json`, `MeterTile/module.json`).
- [ ] Leeres GitHub-Repository `symcon-meter-tile` anlegen, Commit, Push.
- [ ] Aggregationstyp der Zählervariablen im Archiv prüfen: „Zähler“.
- [ ] Instanz mit den Wasserzählern Innen und Außen anlegen, Tageswert mit dem Symcon-Diagramm vergleichen.
- [ ] Strom (Bezug, Einspeisung) und Fernwärme ergänzen.
- [ ] Blättern zu gestern, Vormonat und Vorjahr testen, auch mit zwei offenen Kacheln.
- [ ] Zeilendialog der Zählerliste testen: Datum und Zählerstand speichern, bestehende Zeilen bearbeiten.
- [ ] Verbrauch seit Ablesung mit und ohne Zählerstand prüfen.
- [ ] Kachel klein, groß und maximiert ansehen, in Browser und App.
- [ ] IP-Symcon neu starten.
- [ ] Release 0.1.0 mit Changelog-Eintrag und Tag.

## 4. Mögliche Erweiterungen

- Preis je Einheit und Kosten im Zeitraum.
- Mehrere Ablesungen je Zähler, um ganze Abrechnungszeiträume zu vergleichen.
- Zählerwechsel mit altem Endstand und neuem Anfangsstand.
- Hinweis bei nächtlichem Dauerverbrauch.
