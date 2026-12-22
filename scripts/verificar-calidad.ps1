[CmdletBinding()]
param ()

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$repositoryRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$backendRoot = Join-Path $repositoryRoot 'backend'
$frontendRoot = Join-Path $repositoryRoot 'frontend'
$phpExecutable = 'D:\tools\php83\php.exe'
$phpDirectory = Split-Path -Parent $phpExecutable
$originalPath = $env:Path
$processEnvironmentNames = @(
    'APP_ENV',
    'APP_DEBUG',
    'DB_CONNECTION',
    'DB_DATABASE',
    'DB_URL',
    'CACHE_STORE',
    'SESSION_DRIVER',
    'MAIL_MAILER',
    'QUEUE_CONNECTION',
    'CAMDIX_E2E_LARAVEL'
)
$originalEnvironment = @{}

foreach ($name in $processEnvironmentNames) {
    $originalEnvironment[$name] = [System.Environment]::GetEnvironmentVariable($name, 'Process')
}

function Invoke-NativeCheck {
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
    $exitCode = $LASTEXITCODE

    if ($exitCode -ne 0) {
        throw "$Name fallo con codigo $exitCode."
    }
}

function Assert-SecretFilesAreNotTracked {
    $git = (Get-Command git -ErrorAction Stop).Source

    & $git -C $repositoryRoot check-ignore --quiet 'backend/.env'

    if ($LASTEXITCODE -ne 0) {
        throw 'La regla Git no excluye backend/.env.'
    }

    & $git -C $repositoryRoot check-ignore --quiet 'backend/.env.example'

    if ($LASTEXITCODE -eq 0) {
        throw 'backend/.env.example debe permanecer permitido en Git.'
    }

    & $git -C $repositoryRoot check-ignore --quiet 'backend/.env.production.local'

    if ($LASTEXITCODE -ne 0) {
        throw 'La regla Git no excluye las variantes privadas de .env.'
    }

    $trackedPaths = @(& $git -C $repositoryRoot ls-files)

    if ($LASTEXITCODE -ne 0) {
        throw 'No se pudo consultar el indice de Git.'
    }

    $statusLines = @(& $git -C $repositoryRoot status --short --untracked-files=all)

    if ($LASTEXITCODE -ne 0) {
        throw 'No se pudo consultar el estado de Git.'
    }

    $changedPaths = foreach ($line in $statusLines) {
        if ($line.Length -ge 4) {
            $path = $line.Substring(3).Trim('"')

            if ($path -match ' -> ') {
                $path = ($path -split ' -> ', 2)[-1].Trim('"')
            }

            $path
        }
    }

    $secretPathPattern = '(?i)(^|[\\/])\.env(?:\..*)?$|(^|[\\/])auth\.json$|\.(?:pem|key|p12|pfx|jks|sqlite|sqlite3|db)$'
    $allowedExamplePattern = '(?i)(^|[\\/])\.env\.example$'
    $sensitivePaths = @(@($trackedPaths + $changedPaths) | Where-Object {
        $_ -match $secretPathPattern -and $_ -notmatch $allowedExamplePattern
    })

    if ($sensitivePaths.Count -gt 0) {
        throw 'Git contiene rutas de archivos sensibles o bases de datos locales; revise los nombres sin mostrar su contenido.'
    }

    Write-Host 'Git excluye .env y sus variantes; .env.example esta permitido y no hay rutas sensibles rastreadas o modificadas.' -ForegroundColor Green
}

function Invoke-QualityChecks {
    if (-not (Test-Path -LiteralPath $phpExecutable -PathType Leaf)) {
        throw "No se encontro el PHP oficial del proyecto en $phpExecutable."
    }

    $requiredPaths = @(
        (Join-Path $backendRoot 'artisan'),
        (Join-Path $backendRoot 'composer.json'),
        (Join-Path $backendRoot 'composer.lock'),
        (Join-Path $backendRoot 'package.json'),
        (Join-Path $backendRoot 'package-lock.json'),
        (Join-Path $backendRoot 'vendor/autoload.php'),
        (Join-Path $backendRoot 'vendor/bin/pint'),
        (Join-Path $backendRoot 'phpunit.xml'),
        (Join-Path $frontendRoot 'package.json'),
        (Join-Path $frontendRoot 'package-lock.json'),
        (Join-Path $frontendRoot 'node_modules/.bin/eslint.cmd'),
        (Join-Path $repositoryRoot 'scripts/auditar-bundle-frontend.ps1'),
        (Join-Path $repositoryRoot 'scripts/PreflightPuertos.psm1'),
        (Join-Path $repositoryRoot 'scripts/tests/PreflightPuertos.Tests.ps1'),
        (Join-Path $repositoryRoot 'scripts/iniciar-desarrollo.ps1'),
        (Join-Path $backendRoot 'node_modules/.bin/concurrently.cmd')
    )

    foreach ($path in $requiredPaths) {
        if (-not (Test-Path -LiteralPath $path)) {
            throw "Falta un requisito local de validacion: $path. No se instalaran dependencias automaticamente."
        }
    }

    $phpVersionOutput = @(& $phpExecutable -v)

    if ($LASTEXITCODE -ne 0 -or $phpVersionOutput.Count -eq 0) {
        throw 'No se pudo consultar la version del PHP oficial.'
    }

    $phpHeader = $phpVersionOutput[0]
    $phpHeaderMatch = [regex]::Match([string] $phpHeader, '^PHP (?<version>\d+\.\d+\.\d+)')

    if (-not $phpHeaderMatch.Success) {
        throw 'No se pudo determinar la version del PHP oficial.'
    }

    $phpVersion = [version] $phpHeaderMatch.Groups['version'].Value

    if ($phpVersion.Major -ne 8 -or $phpVersion.Minor -ne 3) {
        throw "Se requiere PHP 8.3 desde $phpExecutable; se detecto $phpVersion."
    }

    $env:Path = "$phpDirectory$([System.IO.Path]::PathSeparator)$originalPath"
    $composerLauncher = Get-Command composer -ErrorAction Stop
    $composerPhar = Join-Path (Split-Path -Parent $composerLauncher.Source) 'composer.phar'

    if (-not (Test-Path -LiteralPath $composerPhar -PathType Leaf)) {
        throw 'No se encontro composer.phar junto al lanzador de Composer.'
    }

    $composerVersionOutput = @(& $phpExecutable $composerPhar --version)

    if ($LASTEXITCODE -ne 0 -or $composerVersionOutput.Count -eq 0 -or $composerVersionOutput[0] -notmatch '^Composer version \d') {
        throw 'No se pudo ejecutar Composer con el PHP oficial.'
    }

    $npm = (Get-Command npm -ErrorAction Stop).Source
    $node = (Get-Command node -ErrorAction Stop).Source

    Write-Host "PHP oficial: $phpVersion ($phpExecutable); Composer: $($composerVersionOutput[0]) ejecutado mediante ese PHP." -ForegroundColor Green
    $nodeVersion = & $node --version

    if ($LASTEXITCODE -ne 0) {
        throw 'Node.js no pudo iniciar.'
    }

    $npmVersion = & $npm --version

    if ($LASTEXITCODE -ne 0) {
        throw 'NPM no pudo iniciar.'
    }

    Write-Host "Node: $nodeVersion; npm: $npmVersion." -ForegroundColor Green

    [xml] $phpunitConfiguration = Get-Content -LiteralPath (Join-Path $backendRoot 'phpunit.xml') -Raw
    $phpunitEnvironment = @($phpunitConfiguration.phpunit.php.env)
    $configuredConnection = ($phpunitEnvironment | Where-Object { $_.name -eq 'DB_CONNECTION' } | Select-Object -First 1).value
    $configuredDatabase = ($phpunitEnvironment | Where-Object { $_.name -eq 'DB_DATABASE' } | Select-Object -First 1).value

    if ($configuredConnection -ne 'sqlite' -or $configuredDatabase -ne ':memory:') {
        throw 'phpunit.xml debe mantener las pruebas sobre SQLite en memoria.'
    }

    $cachedConfiguration = Join-Path $backendRoot 'bootstrap/cache/config.php'

    if (Test-Path -LiteralPath $cachedConfiguration) {
        throw 'Quite la configuracion cacheada antes de validar; no se puede garantizar que PHPUnit use SQLite en memoria.'
    }

    Assert-SecretFilesAreNotTracked

    $composerManifest = Get-Content -LiteralPath (Join-Path $backendRoot 'composer.json') -Raw | ConvertFrom-Json
    $setupCommands = @($composerManifest.scripts.setup)
    $setupText = $setupCommands -join "`n"
    if ($setupText -match '(?i)artisan\s+(?:migrate(?:\s|:fresh\b|:refresh\b|:reset\b|:rollback\b)|db:wipe)') {
        throw 'El script composer setup no debe ejecutar migraciones automaticamente.'
    }
    if ($setupText -match '(?i)artisan\s+key:generate|(?:^|\s)npm\s+install(?:\s|$)') {
        throw 'El script composer setup no debe modificar APP_KEY existente ni omitir los lockfiles de Node.'
    }
    if ($setupText -notmatch '(?im)^npm\s+ci$' -or $setupText -notmatch '(?i)npm\s+--prefix\s+\.\./frontend\s+ci') {
        throw 'El script composer setup debe instalar los lockfiles de backend/ y frontend/ con npm ci.'
    }

    $devCommands = @($composerManifest.scripts.dev) -join "`n"
    if ($devCommands -notmatch '(?i)iniciar-desarrollo\.ps1') {
        throw 'El script composer dev debe usar el lanzador local de PowerShell.'
    }

    $devLauncherPath = Join-Path $repositoryRoot 'scripts/iniciar-desarrollo.ps1'
    $devLauncherText = Get-Content -LiteralPath $devLauncherPath -Raw
    if ($devLauncherText -notmatch '(?i)D:\\tools\\php83\\php\.exe' -or $devLauncherText -notmatch '8\.3\.37' -or $devLauncherText -notmatch 'npm\s+--prefix\s+\.\./frontend\s+run\s+dev') {
        throw 'El lanzador dev debe validar PHP 8.3.37 y ejecutar Vite de React.'
    }

    $windowsPowerShell = (Get-Command powershell -ErrorAction Stop).Source
    Invoke-NativeCheck 'Development port preflight tests' $windowsPowerShell @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', (Join-Path $repositoryRoot 'scripts/tests/PreflightPuertos.Tests.ps1'))
    Invoke-NativeCheck 'Development launcher preflight' $windowsPowerShell @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $devLauncherPath, '-CheckOnly')

    $lifecycleCommands = @()
    foreach ($scriptProperty in $composerManifest.scripts.PSObject.Properties) {
        $lifecycleCommands += @($scriptProperty.Value)
    }
    if (($lifecycleCommands -join "`n") -match '(?i)artisan\s+(?:migrate(?:\s|:fresh\b|:refresh\b|:reset\b|:rollback\b)|db:wipe)') {
        throw 'Un ciclo de Composer no debe ejecutar migraciones automaticamente.'
    }
    Write-Host 'Composer setup no rota APP_KEY ni aplica migraciones; setup y dev cubren backend y frontend con PHP 8.3.37.' -ForegroundColor Green

    $git = (Get-Command git -ErrorAction Stop).Source

    $env:APP_ENV = 'testing'
    $env:APP_DEBUG = 'false'
    $env:DB_CONNECTION = 'sqlite'
    $env:DB_DATABASE = ':memory:'
    $env:DB_URL = ''
    $env:CACHE_STORE = 'array'
    $env:SESSION_DRIVER = 'array'
    $env:MAIL_MAILER = 'array'
    $env:QUEUE_CONNECTION = 'sync'
    $env:CAMDIX_E2E_LARAVEL = '0'

    Push-Location $backendRoot

    try {
        Invoke-NativeCheck 'Composer validate' $phpExecutable @($composerPhar, 'validate', '--strict', '--no-check-publish')
        Invoke-NativeCheck 'Composer platform requirements (lock file)' $phpExecutable @($composerPhar, 'check-platform-reqs', '--lock')
        Invoke-NativeCheck 'Laravel Pint' $phpExecutable @('vendor/bin/pint', '--test', 'app', 'bootstrap/app.php', 'config', 'database', 'routes', 'tests')
        Invoke-NativeCheck 'PHPUnit (SQLite en memoria)' $phpExecutable @('artisan', 'test')
    } finally {
        Pop-Location
    }

    Push-Location $frontendRoot

    try {
        Invoke-NativeCheck 'Frontend unit tests' $npm @('test')
        Invoke-NativeCheck 'Frontend Playwright smoke (integraciones reales desactivadas)' $npm @('run', 'test:e2e')
        Invoke-NativeCheck 'Frontend lint' $npm @('run', 'lint')
        Invoke-NativeCheck 'Frontend build' $npm @('run', 'build', '--', '--emptyOutDir', 'false')
        Write-Host "`n== Frontend bundle security audit ==" -ForegroundColor Cyan
        & (Join-Path $repositoryRoot 'scripts/auditar-bundle-frontend.ps1')
    } finally {
        Pop-Location
    }

    Push-Location $repositoryRoot

    try {
        Invoke-NativeCheck 'Git diff --check' $git @('diff', '--check')
        Invoke-NativeCheck 'Git staged diff --check' $git @('diff', '--cached', '--check')
    } finally {
        Pop-Location
    }

    Write-Host "`nValidaciones locales completadas. No se ejecutaron migraciones ni operaciones sobre MariaDB." -ForegroundColor Green
}

try {
    Invoke-QualityChecks
} finally {
    $env:Path = $originalPath

    foreach ($name in $processEnvironmentNames) {
        $value = $originalEnvironment[$name]

        if ($null -eq $value) {
            Remove-Item -Path "Env:$name" -ErrorAction SilentlyContinue
        } else {
            Set-Item -Path "Env:$name" -Value $value
        }
    }
}
