//go:build !windows

package main

import (
	"os/exec"
	"strings"
)

// processRunning (macOS/Linux, nur für Tests): pgrep auf den Exe-Namen.
func processRunning(exe string) bool {
	out, err := exec.Command("pgrep", "-x", strings.TrimSuffix(exe, ".exe")).Output()
	return err == nil && len(out) > 0
}
