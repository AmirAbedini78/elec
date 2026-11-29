#!/usr/bin/env bash
# Fetch optional portable kicad-cli into tools/eda-bin/bin (NOT committed — often huge).
# Safe to run on Docker/local/WSL. On cPanel only if SSH + exec allowed.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="$ROOT/tools/eda-bin/bin"
mkdir -p "$DEST"

echo "==> MohandesYar EDA CLI fetch"
echo "    Target: $DEST"

# Prefer system kicad-cli if already installed (Docker optional apt)
if command -v kicad-cli >/dev/null 2>&1; then
  BIN="$(command -v kicad-cli)"
  echo "    Found system kicad-cli: $BIN"
  ln -sfn "$BIN" "$DEST/kicad-cli" 2>/dev/null || cp -f "$BIN" "$DEST/kicad-cli" || true
  "$DEST/kicad-cli" --version > "$DEST/VERSION.txt" 2>&1 || true
  echo "    OK — linked/copied system binary"
  exit 0
fi

# Optional: user-provided URL (portable extract)
# Example: MYAR_KICAD_CLI_URL=https://example.com/kicad-cli-linux-x64.tar.gz
URL="${MYAR_KICAD_CLI_URL:-}"
if [[ -z "$URL" ]]; then
  cat <<EOF
    No system kicad-cli and MYAR_KICAD_CLI_URL unset.
    Options:
      1) Install KiCad on the machine (apt install kicad) then re-run
      2) export MYAR_KICAD_CLI_URL=<portable tarball/AppImage URL> and re-run
      3) Stay on browser/WASM (default) — no CLI needed for cPanel
    See tools/eda-bin/README.md
EOF
  echo "browser-wasm" > "$DEST/MODE.txt"
  exit 0
fi

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
echo "    Downloading $URL"
curl -fsSL "$URL" -o "$TMP/pack.bin"
# Try tar, zip, or raw binary
if tar -tf "$TMP/pack.bin" >/dev/null 2>&1; then
  tar -xf "$TMP/pack.bin" -C "$TMP"
elif unzip -t "$TMP/pack.bin" >/dev/null 2>&1; then
  unzip -q "$TMP/pack.bin" -d "$TMP"
else
  cp "$TMP/pack.bin" "$DEST/kicad-cli"
  chmod +x "$DEST/kicad-cli"
fi
FOUND="$(find "$TMP" -type f -name 'kicad-cli' | head -n1 || true)"
if [[ -n "$FOUND" ]]; then
  cp -f "$FOUND" "$DEST/kicad-cli"
  chmod +x "$DEST/kicad-cli"
fi
if [[ -x "$DEST/kicad-cli" ]]; then
  "$DEST/kicad-cli" --version > "$DEST/VERSION.txt" 2>&1 || true
  echo "cli-in-source" > "$DEST/MODE.txt"
  echo "    OK"
else
  echo "    Failed to locate kicad-cli in archive" >&2
  exit 1
fi
