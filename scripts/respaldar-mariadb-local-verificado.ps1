[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidatePattern('^camdix_erp(?:_demo_[A-Za-z0-9_]+)?$')]
    [string] $BaseDatos
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$mysqldump = 'C:\xampp\mysql\bin\mysqldump.exe'
$backupDirectory = 'D:\CAMDIX-ERP\backups'

if (-not (Test-Path -LiteralPath $mysql -PathType Leaf) -or -not (Test-Path -LiteralPath $mysqldump -PathType Leaf)) {
    throw 'No están disponibles las herramientas MariaDB 10.4.32 de XAMPP.'
}

Add-Type -AssemblyName System.Security

function Invoke-MariaDbQuery {
    param([Parameter(Mandatory = $true)][string] $Sql)

    $resultado = & $mysql --connect-timeout=5 -h 127.0.0.1 -P 3306 -u root -N -B -e $Sql 2>$null
    if ($LASTEXITCODE -ne 0) {
        throw 'La consulta local de verificación MariaDB falló; no se continúa.'
    }

    return ,@($resultado)
}

function Get-CountsByTable {
    param([Parameter(Mandatory = $true)][string] $Database)

    $tableRows = Invoke-MariaDbQuery "SELECT table_name FROM information_schema.tables WHERE table_schema='$Database' AND table_type='BASE TABLE' ORDER BY table_name"
    $tables = @($tableRows | Where-Object { -not [string]::IsNullOrWhiteSpace([string] $_) } | ForEach-Object { ([string] $_).Trim() })
    if ($tables.Count -eq 0) {
        throw "El esquema '$Database' no tiene tablas base; no se toma un respaldo vacío como evidencia."
    }

    $parts = foreach ($tableName in $tables) {
        $safeTable = $tableName.Replace('`', '``')
        $safeLiteral = $tableName.Replace("'", "''")
        "SELECT '$safeLiteral', COUNT(*) FROM ``$Database``.``$safeTable``"
    }

    $rows = Invoke-MariaDbQuery ($parts -join ' UNION ALL ')
    $counts = [ordered]@{}
    foreach ($row in $rows) {
        $columns = ([string] $row).Split("`t", 2)
        if ($columns.Count -ne 2) {
            throw 'El cotejo de conteos por tabla devolvió una fila mal formada.'
        }

        $counts[$columns[0]] = [long] $columns[1]
    }

    if ($counts.Count -ne $tables.Count) {
        throw 'El cotejo no devolvió el conteo de todas las tablas base.'
    }

    return $counts
}

function Get-HashHex {
    param([Parameter(Mandatory = $true)][byte[]] $Bytes)

    $sha = [Security.Cryptography.SHA256]::Create()
    try {
        return [BitConverter]::ToString($sha.ComputeHash($Bytes)).Replace('-', '').ToLowerInvariant()
    } finally {
        $sha.Dispose()
    }
}

function Start-RedirectedClient {
    param(
        [Parameter(Mandatory = $true)][string] $Executable,
        [Parameter(Mandatory = $true)][string] $Arguments
    )

    $startInfo = New-Object System.Diagnostics.ProcessStartInfo
    $startInfo.FileName = $Executable
    $startInfo.Arguments = $Arguments
    $startInfo.UseShellExecute = $false
    $startInfo.RedirectStandardInput = $true
    $startInfo.RedirectStandardOutput = $true
    $startInfo.RedirectStandardError = $true
    $startInfo.CreateNoWindow = $true
    $process = New-Object System.Diagnostics.Process
    $process.StartInfo = $startInfo
    if (-not $process.Start()) {
        throw 'No se pudo iniciar una herramienta de respaldo MariaDB.'
    }

    return $process
}

$versionRows = Invoke-MariaDbQuery 'SELECT VERSION(), @@version_comment'
if ($versionRows.Count -ne 1 -or $versionRows[0] -notmatch '^10\.4\.32-MariaDB') {
    throw 'El servidor local no coincide con MariaDB 10.4.32; no se respalda ni restaura.'
}

$schemaExists = Invoke-MariaDbQuery "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$BaseDatos'"
if ($schemaExists.Count -ne 1 -or [int] $schemaExists[0] -ne 1) {
    throw "El esquema exacto '$BaseDatos' no existe en el MariaDB local verificado."
}

$sourceCounts = Get-CountsByTable -Database $BaseDatos
$totalRows = [long] 0
foreach ($value in $sourceCounts.Values) {
    $totalRows += [long] $value
}
Write-Output "Clasificación por conteo: $($sourceCounts.Count) tablas, $totalRows filas; valores de filas no leídos ni mostrados."

foreach ($sensitiveTable in @('users', 'personal_access_tokens', 'sessions', 'password_reset_tokens', 'administradores_plataforma', 'empresa_usuario')) {
    if ($sourceCounts.Contains($sensitiveTable)) {
        $count = [long] $sourceCounts[$sensitiveTable]
        Write-Output ("Conteo tabla sensible {0}: {1}. Se usará cifrado DPAPI en cualquier caso." -f $sensitiveTable, $count)
    }
}

$schemaRows = Invoke-MariaDbQuery "SELECT default_collation_name FROM information_schema.schemata WHERE schema_name='$BaseDatos'"
$collation = ([string] $schemaRows[0]).Trim()
if ($collation -notmatch '^[A-Za-z0-9_]+$') {
    throw 'La collation MariaDB no pasó la validación de formato.'
}

New-Item -ItemType Directory -Path $backupDirectory -Force | Out-Null
$suffix = [guid]::NewGuid().ToString('N').Substring(0, 8)
$stamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$backupPath = Join-Path $backupDirectory ("{0}_pre_migration_{1}_{2}.sql.dpapi" -f $BaseDatos, $stamp, $suffix)
$verifyDatabase = "camdix_restoreverify_rc3_${stamp}_${suffix}"
$dumpBytes = $null
$cipherBytes = $null
$restoredBytes = $null
$hashPlain = $null
$process = $null
$restoreProcess = $null
$stream = $null

try {
    $dumpArguments = "--host=127.0.0.1 --port=3306 --user=root --single-transaction --quick --hex-blob --default-character-set=utf8mb4 $BaseDatos"
    $process = Start-RedirectedClient -Executable $mysqldump -Arguments $dumpArguments
    $errorTask = $process.StandardError.ReadToEndAsync()
    $stream = New-Object System.IO.MemoryStream
    $process.StandardOutput.BaseStream.CopyTo($stream)
    $process.WaitForExit()
    $null = $errorTask.GetAwaiter().GetResult()
    if ($process.ExitCode -ne 0 -or $stream.Length -lt 1) {
        throw 'mysqldump no produjo un respaldo utilizable; el texto SQL no se escribió a disco.'
    }

    $dumpBytes = $stream.ToArray()
    $stream.Dispose()
    $hashPlain = Get-HashHex -Bytes $dumpBytes
    $cipherBytes = [Security.Cryptography.ProtectedData]::Protect($dumpBytes, $null, [Security.Cryptography.DataProtectionScope]::CurrentUser)
    [System.IO.File]::WriteAllBytes($backupPath, $cipherBytes)
    $hashCipher = Get-HashHex -Bytes $cipherBytes

    $restoredBytes = [Security.Cryptography.ProtectedData]::Unprotect($cipherBytes, $null, [Security.Cryptography.DataProtectionScope]::CurrentUser)
    if ((Get-HashHex -Bytes $restoredBytes) -ne $hashPlain) {
        throw 'La comprobación DPAPI del respaldo no coincidió; no se intenta restaurar.'
    }

    $existingVerify = Invoke-MariaDbQuery "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$verifyDatabase'"
    if ([int] $existingVerify[0] -ne 0) {
        throw 'El nombre generado para restauración ya existe; no se sobrescribe ni reutiliza.'
    }

    $null = Invoke-MariaDbQuery "CREATE DATABASE ``$verifyDatabase`` CHARACTER SET utf8mb4 COLLATE $collation"
    $restoreArguments = "--connect-timeout=5 --host=127.0.0.1 --port=3306 --user=root --database=$verifyDatabase --binary-mode=1 --default-character-set=utf8mb4"
    $restoreProcess = Start-RedirectedClient -Executable $mysql -Arguments $restoreArguments
    $restoreErrorTask = $restoreProcess.StandardError.ReadToEndAsync()
    $restoreProcess.StandardInput.BaseStream.Write($restoredBytes, 0, $restoredBytes.Length)
    $restoreProcess.StandardInput.BaseStream.Flush()
    $restoreProcess.StandardInput.Close()
    $restoreProcess.WaitForExit()
    $null = $restoreErrorTask.GetAwaiter().GetResult()
    if ($restoreProcess.ExitCode -ne 0) {
        throw "La restauración de verificación falló en '$verifyDatabase'; se conserva el esquema para revisión, sin limpieza automática."
    }

    $restoredCounts = Get-CountsByTable -Database $verifyDatabase
    $mismatches = @()
    foreach ($tableName in $sourceCounts.Keys) {
        if (-not $restoredCounts.Contains($tableName) -or [long] $sourceCounts[$tableName] -ne [long] $restoredCounts[$tableName]) {
            $mismatches += $tableName
        }
    }
    foreach ($tableName in $restoredCounts.Keys) {
        if (-not $sourceCounts.Contains($tableName)) {
            $mismatches += $tableName
        }
    }
    if ($mismatches.Count -gt 0) {
        throw "La restauración no coincidió en $($mismatches.Count) tablas; el esquema '$verifyDatabase' se conserva sin alteraciones automáticas."
    }

    Write-Output "Respaldo cifrado DPAPI escrito: $backupPath"
    Write-Output "SHA-256 del artefacto cifrado: $hashCipher"
    Write-Output "Hash del SQL en memoria validado por roundtrip DPAPI: $hashPlain"
    Write-Output "Restauración de lectura verificada en ${verifyDatabase}: $($restoredCounts.Count) tablas y $totalRows filas; conteos coincidentes."
} finally {
    if ($null -ne $dumpBytes) { [Array]::Clear($dumpBytes, 0, $dumpBytes.Length) }
    if ($null -ne $cipherBytes) { [Array]::Clear($cipherBytes, 0, $cipherBytes.Length) }
    if ($null -ne $restoredBytes) { [Array]::Clear($restoredBytes, 0, $restoredBytes.Length) }
    if ($null -ne $stream) { $stream.Dispose() }
    if ($null -ne $process) { $process.Dispose() }
    if ($null -ne $restoreProcess) { $restoreProcess.Dispose() }
}
