param(
    [switch]$Detener,
    [switch]$Verificar
)

$ErrorActionPreference = 'Stop'
$compose = Join-Path $PSScriptRoot '..\infra\mailpit\compose.yaml'
$compose = [System.IO.Path]::GetFullPath($compose)
$project = 'camdix-mailpit-local'

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw 'Docker CLI no está instalado. No se inició ni modificó ningún servicio.'
}

$daemonVersion = & docker info --format '{{.ServerVersion}}' 2>$null
if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace(($daemonVersion -join '').Trim())) {
    throw 'El servicio de Docker Desktop no está disponible. Inicia Docker Desktop y vuelve a ejecutar este script.'
}

& docker compose --project-name $project --file $compose config --quiet
if ($LASTEXITCODE -ne 0) {
    throw 'La configuración local de Mailpit no pasó la validación de Docker Compose.'
}

if ($Detener) {
    & docker compose --project-name $project --file $compose stop mailpit
    if ($LASTEXITCODE -ne 0) {
        throw 'No se pudo detener el contenedor local de Mailpit.'
    }

    Write-Output 'Buzón de pruebas detenido. Mailpit usó su base SQLite temporal dentro del contenedor; los mensajes se descartan al terminar el proceso.'
    exit 0
}

$running = @(& docker compose --project-name $project --file $compose ps --status running --services)
$smtpListener = Get-NetTCPConnection -LocalPort 1025 -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
$uiListener = Get-NetTCPConnection -LocalPort 8025 -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
if (($smtpListener -or $uiListener) -and $running -notcontains 'mailpit') {
    throw 'El puerto local 1025 o 8025 está ocupado por otro proceso. No se detuvo ni reemplazó ese proceso.'
}

if (-not $Verificar) {
    & docker compose --project-name $project --file $compose up -d --wait mailpit
    if ($LASTEXITCODE -ne 0) {
        throw 'Docker Compose no pudo iniciar Mailpit. Revisa Docker Desktop; no se modificó Laravel ni .env.'
    }
}

$ready = $false
for ($attempt = 0; $attempt -lt 20; $attempt++) {
    try {
        $response = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8025/' -TimeoutSec 2
        if ($response.StatusCode -eq 200) {
            $ready = $true
            break
        }
    } catch {
        Start-Sleep -Milliseconds 500
    }
}

if (-not $ready) {
    throw 'Mailpit no respondió en 127.0.0.1:8025 después del inicio.'
}

Write-Output 'Buzón local disponible: http://127.0.0.1:8025'
Write-Output 'SMTP local: 127.0.0.1:1025 (los puertos solo se publican en loopback).'
Write-Output 'Para el proceso Laravel de esta misma consola, configura MAIL_MAILER=smtp, MAIL_HOST=127.0.0.1, MAIL_PORT=1025 y deja MAIL_USERNAME/MAIL_PASSWORD vacíos.'
Write-Output 'No se escribió .env y este buzón no tiene relay hacia destinatarios reales.'
