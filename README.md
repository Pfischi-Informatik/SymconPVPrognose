# PV Prognose fuer IP-Symcon

Korrigierte Kopie von [stele99/pvForecast](https://github.com/stele99/pvForecast) 2.2
(DWD MOSMIX oder ICON). Privat, da das Original keine Lizenz hat.

## Korrekturen

| Fehler im Original | Folge | Korrektur |
|---|---|---|
| Vergangene Stunden gehen beim Neuladen der Wetterdaten verloren | "Vorhersage Heute" schrumpft im Lauf des Tages | Heutige Stunden aus dem Cache uebernehmen |
| Stundenwerte auf 0.1 kWh gerundet vor der Tagessumme | Winterprognosen viel zu tief | Erst die Summe runden |
| Tagesindex mit `date("z")` | Falsche Tage ab Jahreswechsel | Mitternachts-Zeitstempel |
| Ist-Ertrag aus "letzter Wert der Stunde minus Vorstunde" | Fehlt die Vorstunde im Archiv, zaehlt die ganze Tagessumme als Stundenertrag | Stundenertrag direkt aus dem Archiv |
| Verlauf nach Tag im Monat | 13.11. und 13.12. vermischt | Verlauf nach Datum, 30 Tage |
| Korrekturfaktor aus einzelnen Werten, Stunden ohne Ertrag ignoriert | Faktoren springen | Ab 3 Werten je Klasse, Nullstunden zaehlen, Grenzen 0.3 bis 3 |
| MOSMIX-Strahlung zusaetzlich mit RRad1 multipliziert (Wolken doppelt) | Truebe Tage 3.6x zu tief, Dezember 2.8-3.4x (Archiv 2024-2026) | `Rad1h x 0.65`, sonnige Tage bleiben wie bisher |
| Timer 150 s statt 15 min | Unnoetige Abfragen | 15 min |

## Installation

Modulverwaltung -> Git-URL dieses Repos. Instanz "PV Prognose" anlegen, Parameter wie bisher.
Die Optimierung braucht einige Tage Verlauf, bis Faktoren wirken.

## Funktionen

`PVP_Update`, `PVP_UpdateForce`, `PVP_getDayForecast(ts)`, `PVP_getHourForecast(ts)`,
`PVP_getForecast()`, `PVP_autotunePrintInfo()`.

## Test

```bash
php .test/live.php          # Logik offline
SYMCON_API=http://<host>:3777/api/ INSTANCE=<id> ARCHIVE=<archiv-id> php .test/live.php live
```
