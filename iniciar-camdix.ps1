param(
    [switch] $CheckOnly,
    [string] $BaseDatos = 'camdix_erp'
)

$ErrorActionPreference = 'Stop'

$repositoryRoot = $PSScriptRoot
$backendRoot = Join-Path $repositoryRoot 'backend'
$phpExecutable = 'D:\tools\php83\php.exe'
$xamppMysql = 'C:\xampp\mysql\bin'
$developmentScript = Join-Path $repositoryRoot 'scripts\iniciar-desarrollo.ps1'

if ($BaseDatos -notmatch '^camdix_erp(?:_demo_[A-Za-z0-9_]+)?$') {
    throw 'BaseDatos solo puede ser camdix_erp o el nombre de un esquema local camdix_erp_demo_* ya preparado.'
}

foreach ($requiredFile in @(
        $phpExecutable,
        (Join-Path $backendRoot 'artisan'),
        (Join-Path $backendRoot 'vendor\autoload.php'),
        (Join-Path $xamppMysql 'mysql.exe'),
        (Join-Path $xamppMysql 'mysqld.exe'),
        $developmentScript
    )) {
    if (-not (Test-Path -LiteralPath $requiredFile -PathType Leaf)) {
        throw "Falta un requisito local para CAMDIX ERP: $requiredFile"
    }
}

if (Test-Path -LiteralPath (Join-Path $backendRoot 'bootstrap\cache\config.php')) {
    throw 'Laravel tiene configuración cacheada. No se puede confirmar el destino MariaDB sin riesgo; revisa y limpia esa configuración manualmente antes de iniciar.'
}

foreach ($commandName in @('node', 'npm')) {
    if (-not (Get-Command $commandName -ErrorAction SilentlyContinue)) {
        throw "No se encontró $commandName en PATH."
    }
}

$phpVersion = (& $phpExecutable -r 'echo PHP_VERSION;')
if ($LASTEXITCODE -ne 0 -or $phpVersion -ne '8.3.37') {
    throw "Se requiere PHP 8.3.37 en $phpExecutable; se detectó $phpVersion."
}

$tcpClient = New-Object System.Net.Sockets.TcpClient
try {
    $connect = $tcpClient.BeginConnect('127.0.0.1', 3306, $null, $null)
    if (-not $connect.AsyncWaitHandle.WaitOne(3000)) {
        throw 'MariaDB XAMPP no responde en 127.0.0.1:3306. Inicia MySQL desde el panel XAMPP y vuelve a intentarlo.'
    }
    $tcpClient.EndConnect($connect)
} catch {
    if ($_.Exception.Message -like 'MariaDB XAMPP*') {
        throw
    }
    throw 'No se pudo conectar al puerto local 3306. Comprueba MariaDB en XAMPP.'
} finally {
    $tcpClient.Dispose()
}

 $phpProbe = @'
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    if (config("database.default") !== "mariadb") {
        throw new \RuntimeException("unexpected driver");
    }
    $row = \Illuminate\Support\Facades\DB::connection("mariadb")
        ->selectOne("SELECT VERSION() AS version, DATABASE() AS database_name, @@basedir AS basedir");
    echo json_encode([
        "version" => $row->version,
        "database" => $row->database_name,
        "basedir" => $row->basedir,
    ], JSON_UNESCAPED_SLASHES);
} catch (\Throwable $exception) {
    fwrite(STDERR, "LOCAL_DATABASE_CHECK_FAILED");
    exit(1);
}
'@

$phpProbeFile = Join-Path $env:TEMP ('camdix-db-probe-' + [guid]::NewGuid().ToString('N') + '.php')
[System.IO.File]::WriteAllText($phpProbeFile, "<?php`r`n$phpProbe", [System.Text.UTF8Encoding]::new($false))

Push-Location $backendRoot
$previousDatabase = $env:DB_DATABASE
try {
    $env:DB_DATABASE = $BaseDatos
    $databaseOutput = (& $phpExecutable $phpProbeFile 2>$null) -join ''
    if ($LASTEXITCODE -ne 0) {
        throw 'Laravel no pudo verificar la conexión local. Revisa la configuración fuera de este script; no se mostrarán credenciales.'
    }
} finally {
    if ($null -eq $previousDatabase) {
        Remove-Item Env:DB_DATABASE -ErrorAction SilentlyContinue
    } else {
        $env:DB_DATABASE = $previousDatabase
    }
    Pop-Location
    if (Test-Path -LiteralPath $phpProbeFile) {
        Remove-Item -LiteralPath $phpProbeFile
    }
}

try {
    $database = $databaseOutput | ConvertFrom-Json
} catch {
    throw 'Laravel devolvió una respuesta inesperada al comprobar MariaDB.'
}

if ($database.database -ne $BaseDatos) {
    throw "La conexión Laravel apunta a otra base local ('$($database.database)'). Se esperaba $BaseDatos; no se iniciaron servicios."
}
if ($database.version -notlike '10.4.32-MariaDB*') {
    throw "La conexión no corresponde a MariaDB 10.4.32; se detectó '$($database.version)'. No se iniciaron servicios."
}
if ($database.basedir -notmatch '(?i)xampp[\\/]mysql') {
    throw 'La conexión no apunta al servidor MariaDB incluido en XAMPP. No se iniciaron servicios.'
}

& $developmentScript -CheckOnly
if ($LASTEXITCODE -ne 0) {
    throw 'Falló el preflight del servidor Laravel y Vite.'
}

Write-Host "Entorno listo: PHP $phpVersion, Node $(& node --version), MariaDB $($database.version), base $($database.database)."
Write-Host 'API Laravel: http://127.0.0.1:8000'
Write-Host 'React/Vite: http://127.0.0.1:5173'
Write-Host 'No se ejecutaron migraciones ni se modificó configuración.'

if ($CheckOnly) {
    Write-Host 'Comprobación completada; no se inició ningún servicio.'
    exit 0
}

Write-Host 'Iniciando Laravel y React. Presiona Ctrl+C en esta ventana para detener los procesos iniciados.'
$previousDatabase = $env:DB_DATABASE
try {
    $env:DB_DATABASE = $BaseDatos
    & $developmentScript
    $developmentExitCode = $LASTEXITCODE
} finally {
    if ($null -eq $previousDatabase) {
        Remove-Item Env:DB_DATABASE -ErrorAction SilentlyContinue
    } else {
        $env:DB_DATABASE = $previousDatabase
    }
}
exit $developmentExitCode
