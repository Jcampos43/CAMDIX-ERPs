$ErrorActionPreference = 'Stop'

$modulePath = Join-Path $PSScriptRoot '..\PreflightPuertos.psm1'
Import-Module -Name $modulePath -Force

$listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 0)

try {
    $listener.Start()
    $port = ([System.Net.IPEndPoint] $listener.LocalEndpoint).Port
    $message = ''

    try {
        Assert-CamdixPortsAvailable -Ports @($port)
        throw 'El preflight aceptó un puerto que estaba ocupado.'
    } catch {
        if ($_.Exception.Message -notmatch "127\.0\.0\.1:$port") {
            throw 'El preflight no identificó el puerto ocupado de forma segura.'
        }

        $message = $_.Exception.Message
    }

    if ($message -match '(?i)password|token|secret|credential|contraseñ') {
        throw 'El mensaje del preflight contiene términos de credenciales.'
    }
} finally {
    $listener.Stop()
}

Assert-CamdixPortsAvailable -Ports @($port)

$developmentLauncher = Join-Path $PSScriptRoot '..\iniciar-desarrollo.ps1'
$testListener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 8000)
$ownsDevelopmentPort = $false

try {
    try {
        $testListener.Start()
        $ownsDevelopmentPort = $true
    } catch {
        # Si otra aplicación ocupa el puerto, el proceso hijo debe rechazarlo igual.
    }

    $powershell = (Get-Command powershell -ErrorAction Stop).Source
    $previousErrorActionPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = 'Continue'
        $launcherOutput = @(& $powershell -NoProfile -ExecutionPolicy Bypass -File $developmentLauncher -CheckOnly 2>&1)
        $launcherExitCode = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previousErrorActionPreference
    }

    if ($launcherExitCode -eq 0 -or ($launcherOutput -join "`n") -notmatch '127\.0\.0\.1:8000') {
        throw 'El lanzador no rechazó el puerto API ocupado con un mensaje controlado.'
    }
} finally {
    if ($ownsDevelopmentPort) {
        $testListener.Stop()
    }
}

Write-Host 'Preflight de puertos: un puerto ocupado se rechaza con un mensaje seguro y un puerto libre se acepta.' -ForegroundColor Green
