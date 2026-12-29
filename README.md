# Zähler-Kachel für IP-Symcon

Das Modul zeigt Wasser-, Strom-, Gas- und Wärmezähler in einer eigenen Kachel an. Es verwendet vorhandene Variablen und legt selbst keine an.

## Voraussetzungen

- IP-Symcon ab Version 9.1 mit Kachel-Visualisierung
- eine Integer- oder Float-Variable mit dem Zählerstand
- für Verbrauch und Diagramm: Die Variable wird archiviert, Aggregationstyp „Zähler“

## Einrichtung

1. In IP-Symcon in der Instanz „Modules“ die Adresse `https://github.com/Loerdy/symcon-meter-tile` hinzufügen.
2. Eine Instanz „MeterTile“ anlegen.
3. Je Zählerstand eine Zeile in der Liste ergänzen.
4. Unter „Verbrauch in der normalen Kachel“ wählen, ob die nicht maximierte Kachel den Verbrauch dieses Jahres oder den seit der letzten Ablesung zeigt.

| Feld | Bedeutung |
|---|---|
| Name | Anzeigename, zum Beispiel „Innen“ |
| Typ | Wasser, Strom, Einspeisung, Gas, Wärme oder Sonstiges; bestimmt Symbol, Farbe und Standardeinheit |
| Variable | die vorhandene Variable mit dem Zählerstand |
| Zählernummer, Standort | freier Text, erscheint unter dem Namen |
| Einheit | leer lassen für m³ (Wasser, Gas), kWh (Strom) oder MWh (Wärme) |
| Nachkommastellen | Zahl der roten Rollen im Zählwerk |
| Geeicht bis | Jahr; im Ablaufjahr und danach erscheint ein Hinweis. 0 schaltet ihn aus |
| Ablesungen | beliebig viele Ablesetage im Format TT.MM.JJJJ; leer lassen, wenn sie nicht gebraucht werden. Der Zählerstand ist freiwillig, 0 bedeutet unbekannt |
| Ablesedaten übernehmen von | verwendet zusätzlich die Ablesetage eines anderen Zählers derselben Instanz, zum Beispiel für den Außenwasserzähler die des Hauszählers. Zählerstände werden nicht übernommen |

Ein Stromzähler mit Bezug und Einspeisung bekommt zwei Zeilen mit derselben Zählernummer. Mehrere Zähler lassen sich in der Kachel umschalten; für getrennte Kacheln mehrere Instanzen anlegen.

## Verbrauch seit Ablesung

Die neueste Ablesung bestimmt den Verbrauch „Seit Ablesung“. Zwischen je zwei Ablesungen liegt ein früherer Zeitraum. Die maximierte Kachel zeigt im Reiter „Ablesung“ alle Zeiträume mit Verbrauch gesamt und pro Tag; Antippen oder die Pfeile zeigen das Diagramm dazu.

- **Mit Zählerstand:** aktueller Stand minus abgelesener Stand, bei früheren Zeiträumen die Differenz der beiden Ablesungen. Das passt zur Abrechnung und funktioniert auch ohne Archiv.
- **Nur mit Datum:** Summe aus dem Archiv ab 0 Uhr des Ablesetags. Beginnt die Aufzeichnung erst später, erscheint ein Hinweis.
- Die Balken im Reiter „Ablesung“ kommen immer aus dem Archiv. Ihre Summe kann deshalb etwas vom genau berechneten Verbrauch abweichen.
- Nach einem Zählerwechsel Datum und Zählerstand des neuen Zählers als weitere Ablesung eintragen. Ist ein Stand niedriger als der vorherige, wird der Zeitraum davor aus dem Archiv berechnet.
- Hat ein Zähler kein Ablesedatum, zeigt die normale Kachel für ihn den Verbrauch dieses Jahres.
- Bei übernommenen Ablesetagen zählt das Archiv. Wer genau rechnen will, trägt das Datum beim Zähler selbst noch einmal mit dessen Stand ein.

## Kachel

- Unter dem Zählwerk stehen Verbrauch heute, in diesem Monat und in diesem Jahr, jeweils verglichen mit dem vorherigen Zeitraum bis zum gleichen Zeitpunkt. Der Vergleich entfällt, wenn das Archiv nicht so weit zurückreicht.
- Die maximierte Kachel zeigt zusätzlich den Verbrauch seit Ablesung und alle Zähler mit Stand und Verbrauch.
- Im Diagramm stehen hinter den Balken blass die Werte des vorherigen Zeitraums. Antippen zeigt beide Werte.
- Mit den Pfeilen lässt sich das Diagramm zu früheren Tagen, Monaten und Jahren blättern, bis zum Beginn der Aufzeichnung.
- Mengen unter 1 m³ Wasser erscheinen in Litern, unter 1 MWh in kWh.
- Der Zählerstand folgt der Variable nach etwa zwei Sekunden, die Verbrauchswerte aus dem Archiv alle fünf Minuten.
- Meldet ein Zähler gelegentlich 0, wertet das Archiv den Rücksprung als Verbrauch. In diesem Fall im Archiv für die Variable das Ignorieren von Nullen und negativen Werten einschalten.
