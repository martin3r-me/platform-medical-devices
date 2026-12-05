package main

// Manche Geräte (z.B. Oculus Binoptometer 4P) legen zur GDT-Datei einen PDF-Bericht ab und
// verweisen in Feld 6305 darauf (file:///C:/…/0000000x.pdf). Der Bericht enthält Patientendaten
// und soll nicht liegen bleiben: nach erfolgreichem Upload löschen (delete_pdf).
//
// Sicherheit: nur *.pdf und nur innerhalb von pdf_dir (Default: der beobachtete Ordner) —
// sonst könnte eine präparierte Datei den Agent beliebige Dateien löschen lassen.

import (
	"bytes"
	"log"
	"net/url"
	"os"
	"path/filepath"
	"strings"
)

// referencedPDFs liest alle 6305-Verweise (GDT-Zeile: LLL + 6305 + Inhalt).
func referencedPDFs(data []byte) []string {
	var out []string
	for _, line := range bytes.Split(data, []byte("\n")) {
		line = bytes.TrimRight(line, "\r")
		if len(line) < 8 || string(line[3:7]) != "6305" {
			continue
		}
		if p := pdfPath(strings.TrimSpace(string(line[7:]))); p != "" {
			out = append(out, p)
		}
	}
	return out
}

// pdfPath macht aus "file:///C:/x/y.pdf" bzw. "C:\x\y.pdf" einen lokalen Pfad.
func pdfPath(ref string) string {
	if strings.HasPrefix(strings.ToLower(ref), "file:") {
		u, err := url.Parse(ref)
		if err != nil {
			return ""
		}
		p := u.Path
		if u.Host != "" && u.Host != "localhost" {
			p = "//" + u.Host + p // UNC: file://server/share/…
		}
		// file:///C:/… → Path "/C:/…" → "C:/…"
		if len(p) >= 3 && p[0] == '/' && p[2] == ':' {
			p = p[1:]
		}
		ref = p
	}
	return filepath.Clean(filepath.FromSlash(ref))
}

// within prüft, ob path in root liegt (Groß/Klein egal — Windows).
func within(path, root string) bool {
	rel, err := filepath.Rel(strings.ToLower(filepath.Clean(root)), strings.ToLower(filepath.Clean(path)))
	return err == nil && rel != ".." && !strings.HasPrefix(rel, ".."+string(filepath.Separator)) && !filepath.IsAbs(rel)
}

func deleteReferencedPDFs(w Watch, data []byte, name string) {
	if !w.DeletePDF {
		return
	}
	root := w.PDFDir
	if root == "" {
		root = w.Folder
	}
	for _, p := range referencedPDFs(data) {
		if !strings.EqualFold(filepath.Ext(p), ".pdf") || !within(p, root) {
			log.Printf("[%s] PDF-Verweis ignoriert (nicht *.pdf oder außerhalb %s): %s", name, root, p)
			continue
		}
		if err := os.Remove(p); err != nil && !os.IsNotExist(err) {
			log.Printf("[%s] PDF nicht löschbar: %v", name, err)
			continue
		}
		log.Printf("[%s] PDF gelöscht: %s", name, filepath.Base(p))
	}
}
