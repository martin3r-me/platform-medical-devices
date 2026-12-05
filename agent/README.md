# sovra medical-devices agent

Plattformübergreifender (Windows · macOS · Linux) GDT-Agent für medizinische Messgeräte.
Er verbindet die Geräte-Software auf dem Praxis-PC mit nodera, in beide Richtungen:

- **Hinweg (Gerät → nodera):** beobachtet je Geräte-Ordner neue GDT-Dateien und postet die
  **rohe Datei** an den nodera-Ingress. Parsen, Matchen und Strippen macht **nodera**, der
  Agent bleibt bewusst dumm.
- **Rückweg (nodera → Gerät):** holt aus der Warteliste des Geräts den aktuellen Auftrag
  („Test am Gerät starten“, GDT 6302) und legt ihn als Eingabedatei für die Geräte-Software ab.
  Immer nur **einen**: der nächste kommt erst, wenn das Ergebnis des vorigen zurück ist.
- **Starter (optional):** öffnet die Geräte-Software, sobald ein Auftrag bereitliegt (für
  Programme, die die Eingabedatei nur beim Start lesen).

Eigenschaften:

- **Ein statisches Binary, kein Runtime** auf dem Zielrechner. Nur Go-Standardbibliothek.
- **Polling** statt Datei-Events → robust auf Netzlaufwerken/SMB.
- **Stabilitäts-Check** (Datei erst senden, wenn N Sekunden unverändert; gesperrt → später erneut).
- Erfolg → `archiv/`, dauerhafte Ablehnung (4xx) → `failed/`, Netz-/Serverfehler → liegen lassen (Retry).
- **Dedupe** per SHA-256; der Server dedupliziert zusätzlich.
- **Nur HTTPS** (Patientendaten): `base_url` und Redirects müssen `https://` sein, sonst startet
  der Agent nicht. Ausnahme `http://localhost` / `127.0.0.1` für die lokale Entwicklung.

## Konfiguration

`config.json` (siehe `config.example.json`, für Windows `windows/config.example.json`):

```json
{
  "base_url": "https://nodera.sovra.health",
  "poll_seconds": 5,
  "stable_seconds": 3,
  "archive_days": 90,
  "watches": [
    {
      "folder": "C:\\GDT\\Audiometer",
      "token": "mdev_…",
      "pattern": "*.gdt",
      "order_file": "C:\\GDT\\Audiometer\\in\\Aud1SW01.gdt",
      "launch": "C:\\Pfad\\zur\\AudioConsole.exe"
    },
    {
      "folder": "C:\\GDT\\Sehtest",
      "token": "mdev_…",
      "pattern": "DV__BIN4.*",
      "delete_pdf": true,
      "order_file": "C:\\GDT\\Sehtest\\in\\sehtest-6302.gdt"
    }
  ]
}
```

| Feld | Bedeutung |
|---|---|
| `folder` | Export-Ordner der Geräte-Software (hier entstehen die Ergebnis-Dateien). Unterordner werden ignoriert. |
| `token` | Geräte-Token (nodera: *Medizinische Messgeräte → Geräte* oder MCP `medical-devices.devices.POST`). Ein Token je Gerät. |
| `pattern` | optional, Dateimuster (Glob, Groß/Klein beachten), z.B. `*.gdt` oder `DV__BIN4.*`. Leer = alle Dateien. |
| `order_file` | optional, Rückweg: Eingabedatei der Geräte-Software. Muss in einem **Unterordner** liegen (z.B. `in\`), nicht direkt in `folder`, sonst würde der Agent seinen eigenen Auftrag hochladen. |
| `launch` | optional, Starter: Programm, das bei bereitliegendem Auftrag geöffnet wird. |
| `delete_pdf` | optional: PDF-Bericht, auf den die Datei in Feld 6305 verweist (`file:///C:/…/x.pdf`), nach dem Upload löschen. |
| `pdf_dir` | optional: nur PDFs innerhalb dieses Ordners werden gelöscht (Default: `folder`). Schutz davor, dass eine präparierte Datei beliebige Dateien löschen lässt. |

`archive_days`: gesendete Dateien im `archiv/` werden nach so vielen Tagen automatisch
gelöscht (beim Start + stündlich geprüft). `0` = nie löschen (Audit-Spur behalten).
`failed/` wird nie automatisch geleert.

## Rückweg im Detail

Je Gerät mit `order_file` fragt der Agent nach jedem Scan, welcher Auftrag gerade am Gerät
liegen soll, und gleicht die Eingabedatei damit ab. Welche Datei er selbst geschrieben hat,
merkt er sich in `<folder>/.sovra-order` (Auftrags-UUID).

| Server sagt | Eingabedatei | Agent tut |
|---|---|---|
| neuer Auftrag | fehlt oder ist von uns | Datei schreiben (atomar über `.tmp`), Zustellung bestätigen |
| neuer Auftrag | liegt da, ist **nicht** von uns | nichts (fremde Dateien werden nie angefasst) |
| derselbe Auftrag | egal | warten (Gerät hat sie gelesen oder liest sie noch) |
| kein Auftrag | liegt da, ist von uns | Datei entfernen (Auftrag wurde abgebrochen) |

Das Ergebnis (6310) geht über den normalen Hinweg zurück; nodera ordnet es über die
mitgeschickte Patientennummer (Feld 3000) dem Auftrag zu und gibt den nächsten frei.

## API (nodera, Bearer = Geräte-Token)

| Methode | Pfad | Zweck |
|---|---|---|
| `POST` | `/api/medical-devices/ingest` | rohe GDT-Datei hochladen (Body = Dateiinhalt) |
| `GET` | `/api/medical-devices/ping` | Token/Verbindung prüfen |
| `GET` | `/api/medical-devices/orders/current` | aktueller Auftrag: `{"order": {"uuid","status","gdt_b64"} \| null}` |
| `POST` | `/api/medical-devices/orders/{uuid}/delivered` | Zustellung bestätigen |

`gdt_b64` sind die Bytes der Eingabedatei (ISO-8859-1, CRLF), base64-kodiert.

## Starten

```
./sovra-agent-macos-apple --config config.json      # macOS (Apple Silicon)
sovra-agent-windows-amd64.exe --config config.json  # Windows
sovra-agent-windows-amd64.exe --launcher --config config.json --log launcher.log  # Starter
```

| Flag | Bedeutung |
|---|---|
| `--config` | Pfad zur Config (Default `config.json`) |
| `--once` | einmal scannen und beenden (Test; ohne Rückweg) |
| `--launcher` | Starter-Modus statt Watcher |
| `--log` | in Datei loggen statt auf die Konsole |

## Bauen

```
./build.sh          # erzeugt dist/ für Windows/macOS/Linux + dist/sovra-agent-windows/ (Bundle)
go build -o agent . # nur die aktuelle Plattform
go test ./...       # Tests
```

`build.sh` baut den Starter für Windows zusätzlich als `sovra-launcher-windows-*.exe` mit
`-H=windowsgui`: gleicher Code, aber ohne Konsolenfenster bei der Anmeldung.

## Windows-Installation

Vorlagen unter `windows/` (landen per `build.sh` mit den Binaries in `dist/sovra-agent-windows/`):

- `install.cmd` / `install.ps1`: als Administrator. Legt Ordner an (inkl. `in\`, Schreibrechte
  für „Benutzer“), prüft Tokens per Ping, Testlauf, richtet zwei geplante Aufgaben ein:
  - `sovra-agent`: Watcher + Rückweg, als SYSTEM, Start mit Windows, ohne Laufzeitlimit,
    Neustart bei Absturz, Log `agent.log`.
  - `sovra-launcher`: Starter, bei Anmeldung als angemeldeter Benutzer (nur wenn ein Gerät
    `launch` + `order_file` hat), Log `launcher.log`. Getrennt, weil SYSTEM keine Programme
    auf dem Desktop öffnen kann.
- `status.cmd`: Zustand beider Aufgaben + letzte Log-Zeilen.
- `uninstall.cmd`: beide Aufgaben stoppen und entfernen (Dateien bleiben).
- `LIESMICH.txt`: Anleitung für vor Ort (inkl. Geräte-Einstellungen Oscilla/Oculus).

Update: `uninstall.cmd` → Dateien ersetzen → `install.cmd` (die laufende .exe ist sonst gesperrt).

`config.json` enthält Tokens: nie einchecken (`.gitignore`), nicht per Mail/Chat verschicken.

## Bekannte Geräte

| Gerät | Ergebnis (Hinweg) | Auftrag (Rückweg) | Hinweise |
|---|---|---|---|
| Oscilla AudioConsole (Audiometer) | Ausgabedatei, z.B. `SW01Aud1.gdt`, beim **Schließen** des Programms | Eingabedatei `Aud1SW01.gdt`, wird nur beim **Start** gelesen → `launch` | GDT-Rohdaten Format 1, „Entferne Eingabedatei“ an |
| Oculus Binoptometer 4P (Sehtest) | `DV__BIN4.000` … `.999` + PDF-Bericht (6305) | Datei im Eingangsordner `in\` | `delete_pdf` + ggf. `pdf_dir` |

(Code-Signing und Auto-Update sind noch offen.)
