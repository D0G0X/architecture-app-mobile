$ErrorActionPreference = 'Stop'
$backend = Split-Path -Parent $PSScriptRoot
$root = Split-Path -Parent $backend
$adb = Get-Command adb -ErrorAction SilentlyContinue
$adbPath = if ($adb) { $adb.Source } else { Join-Path $env:LOCALAPPDATA 'Android\Sdk\platform-tools\adb.exe' }
if (-not (Test-Path -LiteralPath $adbPath)) {
    throw 'Instala Android SDK Platform-Tools para conectar el dispositivo por USB.'
}
$devices = @(& $adbPath devices | Where-Object { $_ -match "\tdevice$" })
if ($devices.Count -ne 1) {
    throw 'Conecta un solo dispositivo Android por USB y autoriza la depuracion.'
}

$previousUrl = $env:EXPO_PUBLIC_API_URL
Push-Location -LiteralPath $root
try {
    & "$PSScriptRoot\setup-local.ps1"
    docker compose -p arsiden-local -f backend/docker-compose.yml up -d --build --wait
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo iniciar el servidor local.' }
    $address = docker compose -p arsiden-local -f backend/docker-compose.yml port api 8000
    if ($LASTEXITCODE -ne 0 -or $address -notmatch ':(\d+)$') { throw 'No se pudo obtener el puerto de la API.' }
    & $adbPath reverse tcp:3000 "tcp:$($Matches[1])"
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo conectar el puerto de la API.' }
    & $adbPath reverse tcp:8081 tcp:8081
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo conectar el puerto de Expo.' }
    $env:EXPO_PUBLIC_API_URL = 'http://127.0.0.1:3000/api'
    npx --no-install expo start --dev-client --localhost --port 8081
} finally {
    $env:EXPO_PUBLIC_API_URL = $previousUrl
    Pop-Location
}
