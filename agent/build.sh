#!/usr/bin/env bash
# Cross-Compile: ein statisches Binary je Plattform. Kein Runtime auf dem Zielrechner nötig.
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p dist

builds=(
  "windows amd64 dist/sovra-agent-windows-amd64.exe"
  "windows arm64 dist/sovra-agent-windows-arm64.exe"
  "darwin  amd64 dist/sovra-agent-macos-intel"
  "darwin  arm64 dist/sovra-agent-macos-apple"
  "linux   amd64 dist/sovra-agent-linux-amd64"
)

for b in "${builds[@]}"; do
  read -r goos goarch out <<< "$b"
  echo "→ $out"
  CGO_ENABLED=0 GOOS="$goos" GOARCH="$goarch" go build -trimpath -ldflags "-s -w" -o "$out" .
done

# Starter (--launcher) für Windows: GUI-Subsystem → kein Konsolenfenster bei der Anmeldung.
for arch in amd64 arm64; do
  out="dist/sovra-launcher-windows-$arch.exe"
  echo "→ $out"
  CGO_ENABLED=0 GOOS=windows GOARCH="$arch" go build -trimpath -ldflags "-s -w -H=windowsgui" -o "$out" .
done

# Windows-Bundle: Skripte + Binaries in einem Ordner (config.json kommt vor Ort dazu).
bundle="dist/sovra-agent-windows"
rm -rf "$bundle" && mkdir -p "$bundle"
cp windows/* "$bundle/"
cp dist/sovra-agent-windows-amd64.exe dist/sovra-launcher-windows-amd64.exe "$bundle/"
echo "→ $bundle/ (config.example.json → config.json kopieren, Tokens eintragen)"

echo "Fertig:"
ls -lh dist/
