param(
    [ValidateSet('Auto', 'Nativo', 'Docker')]
    [string] $Modo = 'Auto',
    [switch] $Detener,
    [switch] $Verificar,
    [string] $Ejecutable
)

$ErrorActionPreference = 'Stop'
$compose = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\infra\mailpit\compose.yaml'))
$project = 'camdix-mailpit-local'
$nativeRoot = Join-Path $env:LOCALAPPDATA 'CAMDIX-ERP\tools\mailpit\v1.35.1'
$nativeExe = if ($Ejecutable) {
    [System.IO.Path]::GetFullPath($Ejecutable)
} elseif ($env:CAMDIX_MAILPIT_EXE) {
    [System.IO.Path]::GetFullPath($env:CAMDIX_MAILPIT_EXE)
} else {
    Join-Path $nativeRoot 'mailpit.exe'
}
$pidFile = Join-Path $nativeRoot 'mailpit.pid'
$stdoutFile = Join-Path $nativeRoot 'mailpit.stdout.log'
$stderrFile = Join-Path $nativeRoot 'mailpit.stderr.log'

function Get-NativeMailpitProcess {
    if (-not (Test-Path -LiteralPath $pidFile)) {
        return $null
    }

    $savedPid = 0
    if (-not [int]::TryParse((Get-Content -LiteralPath $pidFile -Raw).Trim(), [ref] $savedPid)) {
        throw 'El identificador del proceso Mailpit local no es válido. No se detuvo ningún proceso.'
    }

    $process = Get-CimInstance Win32_Process -Filter "ProcessId = $savedPid" -ErrorAction SilentlyContinue
    if ($null -eq $process) {
        return $null
    }

    if (-not $process.ExecutablePath -or [System.IO.Path]::GetFullPath($process.ExecutablePath) -ne $nativeExe) {
        throw 'El PID registrado pertenece a otro ejecutable. No se detuvo ningún proceso.'
    }

    return $process
}

function Test-MailpitReady {
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        try {
            $response = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8025/' -TimeoutSec 2
            if ($response.StatusCode -eq 200) {
                return $true
            }
        } catch {
            Start-Sleep -Milliseconds 500
        }
    }

    return $false
}

$nativeAvailable = Test-Path -LiteralPath $nativeExe
$selectedMode = if ($Modo -eq 'Auto') {
    if ($nativeAvailable) { 'Nativo' } else { 'Docker' }
} else {
    $Modo
}

if ($selectedMode -eq 'Nativo') {
    if (-not $nativeAvailable) {
        throw "No se encontró Mailpit nativo en '$nativeExe'. Instala un binario verificado o utiliza -Modo Docker."
    }

    if ($Detener) {
        $managedProcess = Get-NativeMailpitProcess
        if ($null -eq $managedProcess) {
            throw 'No se encontró un proceso Mailpit iniciado por este script. No se detuvo ningún proceso.'
        }

        Stop-Process -Id $managedProcess.ProcessId
        Remove-Item -LiteralPath $pidFile
        Write-Output 'Buzón Mailpit nativo detenido. El proceso administrado por este script fue el único detenido.'
        exit 0
    }

    $managedProcess = Get-NativeMailpitProcess
    $smtpListener = Get-NetTCPConnection -LocalPort 1025 -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
    $uiListener = Get-NetTCPConnection -LocalPort 8025 -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1

    if (($smtpListener -or $uiListener) -and $null -eq $managedProcess) {
        throw 'El puerto local 1025 o 8025 está ocupado por un proceso ajeno a este script. No se detuvo ni reemplazó ese proceso.'
    }

    if (-not $Verificar -and $null -eq $managedProcess) {
        New-Item -ItemType Directory -Path $nativeRoot -Force | Out-Null
        $arguments = @(
            '--listen', '127.0.0.1:8025',
            '--smtp', '127.0.0.1:1025',
            '--allowed-hosts', '127.0.0.1:8025,localhost:8025',
            '--smtp-allowed-recipients', '(@example\.invalid|@camdix\.test)$',
            '--disable-version-check',
            '--quiet'
        )
        $started = Start-Process -FilePath $nativeExe -ArgumentList $arguments -WindowStyle Hidden -PassThru -RedirectStandardOutput $stdoutFile -RedirectStandardError $stderrFile
        Set-Content -LiteralPath $pidFile -Value $started.Id -NoNewline
    }

    if (-not (Test-MailpitReady)) {
        throw 'Mailpit nativo no respondió en 127.0.0.1:8025. Revisa los logs locales fuera del repositorio; Laravel y .env no se modificaron.'
    }

    Write-Output 'Buzón local disponible: http://127.0.0.1:8025'
    Write-Output 'SMTP local: 127.0.0.1:1025; ambos listeners están limitados a loopback.'
    Write-Output 'El buzón solo acepta destinatarios @example.invalid o @camdix.test y no tiene relay externo.'
    Write-Output 'Para el proceso Laravel de esta consola, configura MAIL_MAILER=smtp, MAIL_HOST=127.0.0.1, MAIL_PORT=1025 y deja MAIL_USERNAME/MAIL_PASSWORD vacíos.'
    Write-Output 'Detén solo este proceso con: .\scripts\correo-pruebas.ps1 -Modo Nativo -Detener'
    exit 0
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw 'Docker CLI no está instalado. Selecciona -Modo Nativo con un Mailpit verificado; no se inició ni modificó ningún servicio.'
}

$daemonVersion = & docker info --format '{{.ServerVersion}}' 2>$null
if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace(($daemonVersion -join '').Trim())) {
    throw 'El servicio de Docker Desktop no está disponible. Inicia Docker Desktop o selecciona -Modo Nativo.'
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

    Write-Output 'Buzón de pruebas Docker detenido.'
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

if (-not (Test-MailpitReady)) {
    throw 'Mailpit no respondió en 127.0.0.1:8025 después del inicio.'
}

Write-Output 'Buzón local disponible: http://127.0.0.1:8025'
Write-Output 'SMTP local: 127.0.0.1:1025 (los puertos solo se publican en loopback).'
Write-Output 'Para el proceso Laravel de esta consola, configura MAIL_MAILER=smtp, MAIL_HOST=127.0.0.1, MAIL_PORT=1025 y deja MAIL_USERNAME/MAIL_PASSWORD vacíos.'
Write-Output 'No se escribió .env y este buzón no tiene relay hacia destinatarios reales.'
