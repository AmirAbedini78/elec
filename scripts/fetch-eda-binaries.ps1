# Fetch optional portable kicad-cli into tools/eda-bin/bin (NOT committed).
$ErrorActionPreference = 'Stop'
$Root = Split-Path -Parent $PSScriptRoot
if (-not $Root) { $Root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path }
$Dest = Join-Path $Root 'tools\eda-bin\bin'
New-Item -ItemType Directory -Force -Path $Dest | Out-Null

Write-Host '==> MohandesYar EDA CLI fetch'
Write-Host "    Target: $Dest"

$sys = Get-Command kicad-cli -ErrorAction SilentlyContinue
if ($sys) {
  Copy-Item -Force $sys.Source (Join-Path $Dest 'kicad-cli.exe')
  try { & $sys.Source --version | Out-File (Join-Path $Dest 'VERSION.txt') } catch {}
  'cli-in-source' | Out-File (Join-Path $Dest 'MODE.txt')
  Write-Host '    OK — copied system kicad-cli'
  exit 0
}

$url = $env:MYAR_KICAD_CLI_URL
if (-not $url) {
  @'
    No system kicad-cli and MYAR_KICAD_CLI_URL unset.
    Options:
      1) Install KiCad, then re-run
      2) $env:MYAR_KICAD_CLI_URL = '<portable zip URL>'; .\scripts\fetch-eda-binaries.ps1
      3) Stay on browser/WASM (default for cPanel) — no CLI needed
    See tools/eda-bin/README.md
'@ | Write-Host
  'browser-wasm' | Out-File (Join-Path $Dest 'MODE.txt')
  exit 0
}

$tmp = Join-Path $env:TEMP ("myar-eda-" + [guid]::NewGuid().ToString())
New-Item -ItemType Directory -Force -Path $tmp | Out-Null
try {
  $pack = Join-Path $tmp 'pack.bin'
  Write-Host "    Downloading $url"
  Invoke-WebRequest -Uri $url -OutFile $pack
  try {
    Expand-Archive -Path $pack -DestinationPath $tmp -Force
  } catch {
    Copy-Item $pack (Join-Path $Dest 'kicad-cli.exe')
  }
  $found = Get-ChildItem -Path $tmp -Recurse -Filter 'kicad-cli*' -File | Select-Object -First 1
  if ($found) {
    Copy-Item -Force $found.FullName (Join-Path $Dest $found.Name)
  }
  $bin = Get-ChildItem $Dest -Filter 'kicad-cli*' | Select-Object -First 1
  if ($bin) {
    'cli-in-source' | Out-File (Join-Path $Dest 'MODE.txt')
    Write-Host '    OK'
  } else {
    throw 'kicad-cli not found in archive'
  }
} finally {
  Remove-Item -Recurse -Force $tmp -ErrorAction SilentlyContinue
}
