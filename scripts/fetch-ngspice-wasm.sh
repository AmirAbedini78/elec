#!/usr/bin/env bash
# Mirror ngspice WASM into engineer-ai/public/vendor/eda/ngspice/
# Does NOT commit large blobs by default — run locally/CI artifact.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="$ROOT/engineer-ai/public/vendor/eda/ngspice"
mkdir -p "$DEST"

echo "==> Fetch ngspice WASM → $DEST"

# Prefer jsDelivr mirror of @o.z/ngspice-wasm (BSD-3 build wrapper; ngspice itself mixed BSD/LGPL)
BASE="${MYAR_NGSPICE_CDN:-https://cdn.jsdelivr.net/npm/@o.z/ngspice-wasm@latest}"

download() {
  local file="$1"
  echo "    GET $BASE/$file"
  if curl -fsSL "$BASE/$file" -o "$DEST/$file"; then
    ls -lh "$DEST/$file"
    return 0
  fi
  return 1
}

ok=0
download "ngspice.js" && ok=1 || true
download "ngspice.wasm" && ok=1 || true

# Alternate: copy from local build dir
if [[ "$ok" -eq 0 && -n "${MYAR_NGSPICE_LOCAL:-}" ]]; then
  cp -f "$MYAR_NGSPICE_LOCAL"/ngspice.js "$DEST/" 2>/dev/null || true
  cp -f "$MYAR_NGSPICE_LOCAL"/ngspice.wasm "$DEST/" 2>/dev/null || true
fi

cat > "$DEST/LICENSE-NOTES.txt" <<'EOF'
ngspice WASM vendored for MohandesYar in-browser simulation.
Upstream ngspice: mixed BSD / LGPL components — see https://ngspice.sourceforge.io/
Build wrappers may be BSD-3 or MIT (wokwi/ngspice-wasm, @o.z/ngspice-wasm).
If files are missing, MohandesYar Spice-Lite (assets/js/eda/spice-solver.js) is used.
EOF

if [[ -f "$DEST/ngspice.wasm" || -f "$DEST/ngspice.js" ]]; then
  echo "    OK — ngspice WASM present"
else
  echo "    WARN — download failed. Spice-Lite remains the default."
  echo "    Manual: build https://github.com/wokwi/ngspice-wasm and copy build/ngspice.wasm here"
  exit 0
fi
