# Mirror ngspice WASM into engineer-ai/public/vendor/eda/ngspice/
$ErrorActionPreference = 'Continue'
$Root = Split-Path -Parent $PSScriptRoot
$Dest = Join-Path $Root 'engineer-ai\public\vendor\eda\ngspice'
New-Item -ItemType Directory -Force -Path $Dest | Out-Null

Write-Host "==> Fetch ngspice WASM → $Dest"
$Base = if ($env:MYAR_NGSPICE_CDN) { $env:MYAR_NGSPICE_CDN } else { 'https://cdn.jsdelivr.net/npm/@o.z/ngspice-wasm@latest' }

function Get-File($name) {
  $url = "$Base/$name"
  $out = Join-Path $Dest $name
  Write-Host "    GET $url"
  try {
    Invoke-WebRequest -Uri $url -OutFile $out -UseBasicParsing
    Get-Item $out | Format-Table Name, Length
    return $true
  } catch {
    Write-Host "    failed: $_"
    return $false
  }
}

$ok = (Get-File 'ngspice.js') -or (Get-File 'ngspice.wasm')
@'
ngspice WASM vendored for MohandesYar in-browser simulation.
Upstream ngspice: mixed BSD / LGPL — https://ngspice.sourceforge.io/
If missing, Spice-Lite (assets/js/eda/spice-solver.js) is used.
'@ | Out-File (Join-Path $Dest 'LICENSE-NOTES.txt') -Encoding utf8

if (-not (Test-Path (Join-Path $Dest 'ngspice.wasm')) -and -not (Test-Path (Join-Path $Dest 'ngspice.js'))) {
  Write-Host '    WARN — download failed. Spice-Lite remains the default.'
  Write-Host '    Manual mirror: wokwi/ngspice-wasm or EEcircuit builds'
} else {
  Write-Host '    OK'
}
