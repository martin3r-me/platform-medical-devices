package main

// Rückweg "Test am Gerät starten": nodera hält je Gerät eine Warteliste (GDT 6302).
// Der Agent fragt, welcher Auftrag gerade am Gerät liegen soll, und gleicht die
// Eingabedatei (order_file) damit ab. Immer nur EINE Datei — das Gerät kennt nur eine.
//
// Welche Datei wir geschrieben haben, steht in <folder>/.sovra-order (Auftrags-uuid).
// Fremde Dateien (z.B. von Hand abgelegt) fassen wir nie an.

import (
	"encoding/base64"
	"encoding/json"
	"fmt"
	"io"
	"log"
	"net/http"
	"os"
	"path/filepath"
	"strings"
)

type orderResponse struct {
	Order *struct {
		UUID   string `json:"uuid"`
		Status string `json:"status"`
		GDTB64 string `json:"gdt_b64"`
	} `json:"order"`
}

// busyLogged: je Ordner der Auftrag, für den "belegt" schon geloggt wurde (kein Log-Spam).
var busyLogged = map[string]string{}

func orderStatePath(w Watch) string { return filepath.Join(w.Folder, ".sovra-order") }

func readOrderState(w Watch) string {
	b, err := os.ReadFile(orderStatePath(w))
	if err != nil {
		return ""
	}
	return strings.TrimSpace(string(b))
}

func writeOrderState(w Watch, uuid string) {
	if uuid == "" {
		_ = os.Remove(orderStatePath(w))
		return
	}
	if err := os.WriteFile(orderStatePath(w), []byte(uuid), 0o644); err != nil {
		log.Printf("[auftrag] Status nicht speicherbar: %v", err)
	}
}

func syncOrder(cfg Config, w Watch) {
	if w.OrderFile == "" {
		return
	}

	resp, err := fetchOrder(cfg.BaseURL, w.Token)
	if err != nil {
		log.Printf("[auftrag] Abruf fehlgeschlagen: %v", err)
		return
	}

	mine := readOrderState(w)
	_, statErr := os.Stat(w.OrderFile)
	fileThere := statErr == nil

	// Kein Auftrag (mehr): liegt noch UNSERE Datei da, war sie abgebrochen → wegräumen.
	if resp.Order == nil {
		if mine != "" {
			if fileThere {
				if err := os.Remove(w.OrderFile); err == nil {
					log.Printf("[auftrag] %s abgebrochen → Eingabedatei entfernt", short(mine))
				}
			}
			writeOrderState(w, "")
		}
		return
	}

	o := resp.Order

	// Derselbe Auftrag: liegt am Gerät bzw. wurde schon eingelesen → auf Ergebnis warten.
	if o.UUID == mine {
		if o.Status == "queued" {
			ackOrder(cfg.BaseURL, w.Token, o.UUID) // Zustellung war noch nicht bestätigt
		}
		return
	}

	// Neuer Auftrag. Eine fremde Datei überschreiben wir nicht.
	if fileThere && mine == "" {
		if busyLogged[w.Folder] == o.UUID {
			return
		}
		busyLogged[w.Folder] = o.UUID
		log.Printf("[auftrag] %s liegt bereit, aber %s ist belegt (nicht von uns) — warte", short(o.UUID), w.OrderFile)
		return
	}

	data, err := base64.StdEncoding.DecodeString(o.GDTB64)
	if err != nil || len(data) == 0 {
		log.Printf("[auftrag] %s: ungültiger Inhalt", short(o.UUID))
		return
	}
	if err := writeAtomic(w.OrderFile, data); err != nil {
		log.Printf("[auftrag] %s: schreiben fehlgeschlagen: %v", short(o.UUID), err)
		return
	}
	writeOrderState(w, o.UUID)
	log.Printf("[auftrag] %s → %s", short(o.UUID), w.OrderFile)
	ackOrder(cfg.BaseURL, w.Token, o.UUID)
}

func fetchOrder(base, token string) (orderResponse, error) {
	var r orderResponse
	req, err := http.NewRequest(http.MethodGet, base+"/api/medical-devices/orders/current", nil)
	if err != nil {
		return r, err
	}
	req.Header.Set("Authorization", "Bearer "+token)
	req.Header.Set("Accept", "application/json")
	resp, err := client.Do(req)
	if err != nil {
		return r, err
	}
	defer resp.Body.Close()
	b, _ := io.ReadAll(io.LimitReader(resp.Body, 1<<20))
	if resp.StatusCode != http.StatusOK {
		return r, fmt.Errorf("HTTP %d %s", resp.StatusCode, oneline(string(b)))
	}
	if err := json.Unmarshal(b, &r); err != nil {
		return r, fmt.Errorf("ungültige Antwort: %w", err)
	}
	return r, nil
}

func ackOrder(base, token, uuid string) {
	req, err := http.NewRequest(http.MethodPost, base+"/api/medical-devices/orders/"+uuid+"/delivered", nil)
	if err != nil {
		return
	}
	req.Header.Set("Authorization", "Bearer "+token)
	req.Header.Set("Accept", "application/json")
	resp, err := client.Do(req)
	if err != nil {
		log.Printf("[auftrag] %s: Zustellung nicht bestätigt (%v), nächster Versuch später", short(uuid), err)
		return
	}
	resp.Body.Close()
}

// writeAtomic schreibt erst eine Temp-Datei und benennt dann um — das Gerät sieht nie eine halbe Datei.
func writeAtomic(path string, data []byte) error {
	if err := os.MkdirAll(filepath.Dir(path), 0o755); err != nil {
		return err
	}
	tmp := path + ".tmp"
	if err := os.WriteFile(tmp, data, 0o644); err != nil {
		return err
	}
	return os.Rename(tmp, path)
}

func short(uuid string) string {
	if len(uuid) > 8 {
		return uuid[len(uuid)-8:]
	}
	return uuid
}
