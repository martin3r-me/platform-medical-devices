package main

// Starter (--launcher): läuft im Benutzerkontext (Aufgabe "bei Anmeldung"), weil der Dienst
// als SYSTEM keine Programme auf dem Desktop öffnen kann.
//
// Liegt eine Eingabedatei (order_file) bereit und läuft das Geräteprogramm (launch) nicht,
// wird es gestartet. Viele GDT-Programme (z.B. Oscilla AudioConsole) lesen die Datei nur
// beim Start und schreiben das Ergebnis beim Schließen.

import (
	"log"
	"os"
	"os/exec"
	"path/filepath"
	"time"
)

func runLauncher(cfg Config) {
	var watches []Watch
	for _, w := range cfg.Watches {
		if w.OrderFile != "" && w.Launch != "" {
			watches = append(watches, w)
		}
	}
	log.Printf("Starter aktiv — %d Gerät(e) mit launch", len(watches))
	if len(watches) == 0 {
		return
	}

	launched := map[string]time.Time{} // order_file -> mtime der Datei, für die wir schon gestartet haben
	for {
		for _, w := range watches {
			info, err := os.Stat(w.OrderFile)
			if err != nil {
				delete(launched, w.OrderFile) // keine Datei → nächstes Mal wieder starten dürfen
				continue
			}
			if t, ok := launched[w.OrderFile]; ok && t.Equal(info.ModTime()) {
				continue // für diese Datei schon gestartet (z.B. Programm ohne Einlesen beendet)
			}
			exe := filepath.Base(w.Launch)
			if processRunning(exe) {
				continue // läuft schon — Datei wird beim nächsten Start gelesen
			}
			cmd := exec.Command(w.Launch)
			cmd.Dir = filepath.Dir(w.Launch)
			if err := cmd.Start(); err != nil {
				log.Printf("[starter] %s nicht startbar: %v", w.Launch, err)
				continue
			}
			launched[w.OrderFile] = info.ModTime()
			log.Printf("[starter] %s gestartet (Auftrag bereit)", exe)
			go cmd.Wait()
		}
		time.Sleep(2 * time.Second)
	}
}
