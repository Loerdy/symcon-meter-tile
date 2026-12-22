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

| Spalte | Bedeutung |
|---|---|
| Name | Anzeigename, zum Beispiel „Innen“ |
| Typ | Wasser, Strom, Einspeisung, Gas, Wärme oder Sonstiges; bestimmt Symbol, Farbe und Standardeinheit |
| Variable | die vorhandene Variable mit dem Zählerstand |
| Zählernummer, Standort | freier Text, erscheint unter dem Namen |
| Einheit | leer lassen für m³ (Wasser, Gas), kWh (Strom) oder MWh (Wärme) |
| Nachkommastellen | Zahl der roten Rollen im Zählwerk |
| Geeicht bis | Jahr; im Ablaufjahr und danach erscheint ein Hinweis. 0 schaltet ihn aus |

Ein Stromzähler mit Bezug und Einspeisung bekommt zwei Zeilen mit derselben Zählernummer. Mehrere Zähler lassen sich in der Kachel umschalten; für getrennte Kacheln mehrere Instanzen anlegen.

## Kachel

- Unter dem Zählwerk stehen Verbrauch heute, in diesem Monat und in diesem Jahr, jeweils mit dem gesamten vorherigen Zeitraum.
- Mit den Pfeilen lässt sich das Diagramm zu früheren Tagen, Monaten und Jahren blättern.
- Mengen unter 1 m³ Wasser erscheinen in Litern, unter 1 MWh in kWh.
- Der Zählerstand folgt der Variable nach etwa zwei Sekunden, die Verbrauchswerte alle fünf Minuten.
