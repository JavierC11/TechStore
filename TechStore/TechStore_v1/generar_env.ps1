# Genera TechStore_v1\.env desde .env.example con claves aleatorias (Windows).
# Lo invoca INICIAR_PROYECTO.bat. Nunca subir .env a Git.
$ErrorActionPreference = 'Stop'
Set-Location -Path $PSScriptRoot

function Nueva-Clave([string]$nombre) {
    if ($nombre -eq 'ALERT_WEBHOOK_TOKEN') {
        return [guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N')
    }
    return [guid]::NewGuid().ToString('N').Substring(0, 24) + 'Aa1!'
}

$utf8 = New-Object System.Text.UTF8Encoding($false)

if (-not (Test-Path '.env')) {
    $lineas = Get-Content -Path '.env.example' -Encoding UTF8
    $salida = foreach ($l in $lineas) {
        if ($l -match '^(\w+)=CAMBIAR_ME$') { "$($Matches[1])=$(Nueva-Clave $Matches[1])" } else { $l }
    }
    [System.IO.File]::WriteAllText((Join-Path $PSScriptRoot '.env'), (($salida -join "`n") + "`n"), $utf8)
    Write-Host '[OK] Se genero .env con claves nuevas. Consulta tus credenciales en TechStore_v1\.env'
    # Señal para que el .bat reinicie los volumenes con las claves antiguas
    [System.IO.File]::WriteAllText((Join-Path $PSScriptRoot '.env.nuevo'), '1', $utf8)
}

# Token del webhook de Alertmanager (archivo leido por el contenedor)
$token = (Get-Content -Path '.env' -Encoding UTF8 | Where-Object { $_ -match '^ALERT_WEBHOOK_TOKEN=' } | Select-Object -First 1) -replace '^ALERT_WEBHOOK_TOKEN=', ''
if (-not (Test-Path 'secrets')) { New-Item -ItemType Directory -Path 'secrets' | Out-Null }
[System.IO.File]::WriteAllText((Join-Path $PSScriptRoot 'secrets\webhook_token'), $token, $utf8)
