param(
    [switch] $CheckOnly
)

$ErrorActionPreference = 'Stop'

$repositoryRoot = Split-Path -Parent $PSScriptRoot
$backendRoot = Join-Path $repositoryRoot 'backend'
$frontendRoot = Join-Path $repositoryRoot 'frontend'
$phpExecutable = 'D:\tools\php83\php.exe'
$phpDirectory = Split-Path -Parent $phpExecutable
$concurrentlyExecutable = Join-Path $backendRoot 'node_modules/.bin/concurrently.cmd'
$portPreflight = Join-Path $PSScriptRoot 'PreflightPuertos.psm1'

foreach ($path in @(
        $phpExecutable,
        (Join-Path $backendRoot 'artisan'),
        (Join-Path $backendRoot 'vite.config.js'),
        (Join-Path $frontendRoot 'vite.config.js'),
        $concurrentlyExecutable,
        $portPreflight
    )) {
    if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
        throw "Falta un requisito local para iniciar CAMDIX ERP: $path"
    }
}

Import-Module -Name $portPreflight -Force
Assert-CamdixPortsAvailable -Ports @(8000, 5174, 5173)

$phpVersion = (& $phpExecutable -r 'echo PHP_VERSION;')

if ($LASTEXITCODE -ne 0 -or $phpVersion -ne '8.3.37') {
    throw "Se requiere PHP 8.3.37 en $phpExecutable; se detecto $phpVersion."
}

foreach ($commandName in @('node', 'npm')) {
    if (-not (Get-Command $commandName -ErrorAction SilentlyContinue)) {
        throw "No se encontro $commandName en PATH."
    }
}

if ($CheckOnly) {
    Write-Host "Preflight dev correcto: PHP $phpVersion; API, scheduler de Laravel, Laravel Vite, React Vite y concurrently disponibles."
    exit 0
}

$originalPath = $env:Path
$env:Path = "$phpDirectory$([System.IO.Path]::PathSeparator)$originalPath"
$concurrentlyArguments = @(
    '-c',
    '#93c5fd,#c4b5fd,#a3e635,#fb7185,#fdba74',
    'php artisan serve',
    'php artisan queue:listen --tries=1 --timeout=0',
    'php artisan schedule:work',
    'npm run dev -- --host=127.0.0.1 --port=5174 --strictPort',
    'npm --prefix ../frontend run dev -- --host=127.0.0.1 --port=5173 --strictPort',
    '--names=server,queue,scheduler,laravel-vite,react-vite',
    '--kill-others'
)
$concurrentlyExitCode = 0

Push-Location $backendRoot

try {
    & $concurrentlyExecutable @concurrentlyArguments
    $concurrentlyExitCode = $LASTEXITCODE
} finally {
    Pop-Location
    $env:Path = $originalPath
}

if ($concurrentlyExitCode -ne 0) {
    exit $concurrentlyExitCode
}
