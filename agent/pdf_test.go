package main

import (
	"path/filepath"
	"runtime"
	"testing"
)

func TestReferencedPDFs(t *testing.T) {
	data := []byte("01380006310\r\n0123000TEST\r\n0466305file:///C:/Oculus/Export/00000001.pdf\r\n0136302x\r\n")
	got := referencedPDFs(data)
	if len(got) != 1 {
		t.Fatalf("erwartet 1 Verweis, war %v", got)
	}
	if runtime.GOOS == "windows" && got[0] != `C:\Oculus\Export\00000001.pdf` {
		t.Fatalf("Pfad falsch: %q", got[0])
	}
	if runtime.GOOS != "windows" && got[0] != "C:/Oculus/Export/00000001.pdf" {
		t.Fatalf("Pfad falsch: %q", got[0])
	}
}

func TestWithin(t *testing.T) {
	root := filepath.FromSlash("/data/oculus")
	cases := map[string]bool{
		"/data/oculus/a.pdf":         true,
		"/data/oculus/sub/a.pdf":     true,
		"/DATA/Oculus/a.pdf":         true,
		"/data/oculus/../secret.pdf": false,
		"/data/oculus-evil/a.pdf":    false,
		"/etc/passwd":                false,
	}
	for p, want := range cases {
		if got := within(filepath.FromSlash(p), root); got != want {
			t.Errorf("within(%q) = %v, erwartet %v", p, got, want)
		}
	}
}
