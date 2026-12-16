[CmdletBinding()]
param (
    [switch] $MostrarCredenciales
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$repositoryRoot = Split-Path -Parent $PSScriptRoot
$backendRoot = Join-Path $repositoryRoot 'backend'
$phpExecutable = 'D:\tools\php83\php.exe'
$credentialRoot = Join-Path $env:LOCALAPPDATA 'CAMDIX-ERP\demo'

function Mostrar-CredencialDemo {
    $credentialFile = Get-ChildItem -LiteralPath $credentialRoot -Filter 'credenciales-*.json' -File |
        Sort-Object LastWriteTime -Descending |
        Select-Object -First 1

    if ($null -eq $credentialFile) {
        throw 'No se encontró un archivo de credenciales demo protegido para este usuario de Windows.'
    }

    $credentialData = Get-Content -LiteralPath $credentialFile.FullName -Raw | ConvertFrom-Json
    $securePassword = ConvertTo-SecureString -String $credentialData.contrasena_dpapi
    $passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
    try {
        $plainPassword = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
        Write-Host "Base demo: $($credentialData.base_datos)"
        Write-Host "Usuario: $($credentialData.correo)"
        Write-Host "Contraseña temporal: $plainPassword"
        Write-Host 'No compartas esta salida ni la guardes en el repositorio.'

        $securePlatformPassword = ConvertTo-SecureString -String $credentialData.contrasena_plataforma_dpapi
        $platformPasswordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePlatformPassword)
        try {
            $plainPlatformPassword = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($platformPasswordPointer)
            Write-Host "Operador SaaS: $($credentialData.plataforma_correo)"
            Write-Host "ContraseÃ±a temporal: $plainPlatformPassword"
        } finally {
            [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($platformPasswordPointer)
            $securePlatformPassword.Dispose()
        }
    } finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    }
}

if ($MostrarCredenciales) {
    Mostrar-CredencialDemo
    exit 0
}

if (-not (Test-Path -LiteralPath $phpExecutable -PathType Leaf)) {
    throw "No se encontró PHP 8.3.37 en $phpExecutable."
}

$phpVersion = (& $phpExecutable -r 'echo PHP_VERSION;')
if ($LASTEXITCODE -ne 0 -or $phpVersion -ne '8.3.37') {
    throw 'La demo requiere PHP 8.3.37 de D:\tools\php83.'
}

if (-not (Test-Path -LiteralPath (Join-Path $backendRoot 'vendor/autoload.php'))) {
    throw 'Faltan las dependencias del backend; no se instalaron automáticamente.'
}

function New-TemporaryPassword {
    $bytes = [byte[]]::new(32)
    $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $generator.GetBytes($bytes)
        return [Convert]::ToBase64String($bytes).TrimEnd('=').Replace('+', '-').Replace('/', '_')
    } finally {
        $generator.Dispose()
        [Array]::Clear($bytes, 0, $bytes.Length)
    }
}

New-Item -ItemType Directory -Path $credentialRoot -Force | Out-Null
$suffix = [guid]::NewGuid().ToString('N').Substring(0, 8)
$databaseName = 'camdix_erp_demo_{0}_{1}' -f (Get-Date -Format 'yyyyMMdd'), $suffix
$credentialPath = Join-Path $credentialRoot "credenciales-$databaseName.json"
$password = New-TemporaryPassword
$platformPassword = New-TemporaryPassword
$securePassword = ConvertTo-SecureString -String $password -AsPlainText -Force
$securePlatformPassword = ConvertTo-SecureString -String $platformPassword -AsPlainText -Force
$encryptedPassword = ConvertFrom-SecureString -SecureString $securePassword
$encryptedPlatformPassword = ConvertFrom-SecureString -SecureString $securePlatformPassword
$credentialData = @{
    base_datos = $databaseName
    correo = 'administrador@demo.camdix.test'
    contrasena_dpapi = $encryptedPassword
    plataforma_correo = 'plataforma@demo.camdix.test'
    contrasena_plataforma_dpapi = $encryptedPlatformPassword
} | ConvertTo-Json
[System.IO.File]::WriteAllText($credentialPath, $credentialData, [System.Text.UTF8Encoding]::new($false))

$previousPassword = $env:CAMDIX_DEMO_ADMIN_PASSWORD
$previousPlatformPassword = $env:CAMDIX_DEMO_PLATFORM_PASSWORD
try {
    $env:CAMDIX_DEMO_ADMIN_PASSWORD = $password
    $env:CAMDIX_DEMO_PLATFORM_PASSWORD = $platformPassword
    Push-Location $backendRoot
    try {
        & $phpExecutable artisan camdix:demo:crear $databaseName
        if ($LASTEXITCODE -ne 0) {
            throw 'Laravel no terminó de crear la demo. No se eliminó ningún esquema.'
        }
    } finally {
        Pop-Location
    }
} finally {
    if ($null -eq $previousPassword) {
        Remove-Item Env:CAMDIX_DEMO_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    } else {
        $env:CAMDIX_DEMO_ADMIN_PASSWORD = $previousPassword
    }
    if ($null -eq $previousPlatformPassword) {
        Remove-Item Env:CAMDIX_DEMO_PLATFORM_PASSWORD -ErrorAction SilentlyContinue
    } else {
        $env:CAMDIX_DEMO_PLATFORM_PASSWORD = $previousPlatformPassword
    }
    $password = $null
    $platformPassword = $null
    $securePassword = $null
    $securePlatformPassword.Dispose()
}

Write-Host "Demo independiente preparada: $databaseName"
Write-Host "Credenciales protegidas con DPAPI para el usuario actual: $credentialPath"
Write-Host 'Para mostrar la contraseña en esta sesión, ejecuta: .\scripts\preparar-demo.ps1 -MostrarCredenciales'
Write-Host "Para iniciar la demo: .\iniciar-camdix.ps1 -BaseDatos '$databaseName'"
