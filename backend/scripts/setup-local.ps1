$ErrorActionPreference = 'Stop'
$backend = Split-Path -Parent $PSScriptRoot
$target = Join-Path $backend '.env'
if (Test-Path -LiteralPath $target) {
    Write-Output 'Ya existe backend/.env. Se conserva sin cambios.'
    return
}

function New-ArsidenSecret {
    $bytes = New-Object byte[] 32
    $provider = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $provider.GetBytes($bytes)
        return [Convert]::ToBase64String($bytes)
    } finally {
        $provider.Dispose()
    }
}

$password = (New-ArsidenSecret).Replace('+', '-').Replace('/', '_').TrimEnd('=')
$settings = Get-Content -LiteralPath (Join-Path $backend '.env.example') -Raw
$settings = $settings.Replace('APP_KEY=', 'APP_KEY=base64:' + (New-ArsidenSecret))
$settings = $settings.Replace('APP_DEBUG=true', 'APP_DEBUG=false')
$settings = $settings.Replace('replace-with-a-32-byte-base64-key', (New-ArsidenSecret))
$settings = $settings.Replace('replace-me', 'Obra!7' + (New-ArsidenSecret))
$settings = $settings.Replace('LOCAL_STORAGE_SECRET=', 'LOCAL_STORAGE_SECRET=' + (New-ArsidenSecret))
$settings = $settings.Replace('architecture:architecture@', 'architecture:' + $password + '@')
$settings += [Environment]::NewLine + 'DB_PASSWORD=' + $password + [Environment]::NewLine
$file = [IO.File]::Open($target, [IO.FileMode]::CreateNew, [IO.FileAccess]::Write)
try {
    $bytes = [Text.Encoding]::UTF8.GetBytes($settings)
    $file.Write($bytes, 0, $bytes.Length)
} finally {
    $file.Dispose()
}
Write-Output 'Credenciales locales generadas en backend/.env. No compartas ese archivo.'
