[CmdletBinding()]
param ()

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$repositoryRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$backendRoot = Join-Path $repositoryRoot 'backend'
$frontendRoot = Join-Path $repositoryRoot 'frontend'
$phpExecutable = 'D:\tools\php83\php.exe'

function Invoke-Audit {
    param (
        [Parameter(Mandatory = $true)]
        [string] $Name,

        [Parameter(Mandatory = $true)]
        [string] $Executable,

        [Parameter()]
        [string[]] $Arguments = @()
    )

    Write-Host "`n== $Name ==" -ForegroundColor Cyan
    & $Executable @Arguments

    if ($LASTEXITCODE -ne 0) {
        throw "$Name termino con codigo $LASTEXITCODE. No se han actualizado dependencias."
    }
}

if (-not (Test-Path -LiteralPath $phpExecutable -PathType Leaf)) {
        throw "No se encontro el PHP oficial del proyecto en $phpExecutable."
    }

    foreach ($path in @(
        (Join-Path $backendRoot 'composer.json'),
        (Join-Path $backendRoot 'composer.lock'),
        (Join-Path $backendRoot 'package.json'),
        (Join-Path $backendRoot 'package-lock.json'),
        (Join-Path $frontendRoot 'package.json'),
        (Join-Path $frontendRoot 'package-lock.json')
    )) {
        if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
            throw "Falta el manifiesto o lockfile requerido: $path."
        }
    }

    $phpOutput = @(& $phpExecutable -r 'echo PHP_VERSION;')

    if ($LASTEXITCODE -ne 0 -or $phpOutput.Count -eq 0) {
        throw 'No se pudo consultar la version del PHP oficial.'
    }

    $phpVersion = [version] $phpOutput[0]

    if ($phpVersion.Major -ne 8 -or $phpVersion.Minor -ne 3) {
        throw "Se requiere PHP 8.3 desde $phpExecutable; se detecto $phpVersion."
    }

    $composerCommand = Get-Command composer -ErrorAction Stop
    $composerPhar = Join-Path (Split-Path -Parent $composerCommand.Source) 'composer.phar'

    if (-not (Test-Path -LiteralPath $composerPhar -PathType Leaf)) {
        throw 'No se encontro composer.phar junto al lanzador de Composer.'
    }

    $npm = (Get-Command npm -ErrorAction Stop).Source

    Write-Host "Auditoria de lockfiles con PHP $phpVersion y Composer PHAR ejecutado por el PHP oficial. Requiere acceso a los avisos en linea." -ForegroundColor Green

    Push-Location $backendRoot

    try {
        Invoke-Audit 'Composer audit (dependencias bloqueadas)' $phpExecutable @($composerPhar, 'audit', '--locked', '--no-interaction')
        Invoke-Audit 'NPM audit (lockfile de backend)' $npm @('audit', '--audit-level=low')
    } finally {
        Pop-Location
    }

    Push-Location $frontendRoot

    try {
        Invoke-Audit 'NPM audit (dependencias de runtime y desarrollo)' $npm @('audit', '--audit-level=low')
    } finally {
        Pop-Location
    }

Write-Host "`nAuditoria terminada. No se instalaron ni actualizaron paquetes, ni se modificaron lockfiles." -ForegroundColor Green
