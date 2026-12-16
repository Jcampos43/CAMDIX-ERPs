[CmdletBinding()]
param ()

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$repositoryRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$distributionRoot = Join-Path $repositoryRoot 'frontend/dist'
$indexPath = Join-Path $distributionRoot 'index.html'
$sensitivePathPattern = '(?i)(^|[\\/])\.env(?:\..*)?$|(^|[\\/])auth\.json$|\.(?:pem|key|p12|pfx|jks|sqlite|sqlite3|db)$'
$textExtensions = @('.html', '.js', '.css', '.json', '.map', '.svg', '.txt')
$credentialPatterns = [ordered] @{
    'private key block' = '-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----'
    'Bearer PAT' = '(?i)\bBearer\s+\d+\|[A-Fa-f0-9]{40}\b'
    'AWS access key' = '\bAKIA[0-9A-Z]{16}\b'
    'secret assignment' = '(?i)\b(?:APP_KEY|DB_PASSWORD|DATABASE_PASSWORD|AWS_SECRET_ACCESS_KEY|SECRET_ACCESS_KEY)\s*[:=]\s*["'']?(?:base64:)?[A-Za-z0-9+/=_-]{16,}'
}

if (-not (Test-Path -LiteralPath $indexPath -PathType Leaf)) {
    throw 'No existe frontend/dist/index.html. Genere primero el bundle de Vite.'
}

$distributionRootPath = [System.IO.Path]::GetFullPath($distributionRoot)
$indexContent = [System.IO.File]::ReadAllText($indexPath)
$assetReferences = @([regex]::Matches($indexContent, '(?:src|href)=["''](?<path>[^"'']+)["'']') | ForEach-Object {
    $assetPath = $_.Groups['path'].Value

    if ($assetPath -match '^/?assets/') {
        $assetPath
    }
})

if ($assetReferences.Count -eq 0) {
    throw 'index.html no referencia assets compilados de Vite.'
}

foreach ($assetReference in $assetReferences) {
    $relativeAssetPath = $assetReference.TrimStart('/')

    if ($relativeAssetPath -match '(^|[\\/])\.\.([\\/]|$)') {
        throw 'index.html contiene una referencia de asset fuera de frontend/dist.'
    }

    $resolvedAssetPath = [System.IO.Path]::GetFullPath((Join-Path $distributionRootPath $relativeAssetPath))

    if (-not $resolvedAssetPath.StartsWith($distributionRootPath, [System.StringComparison]::OrdinalIgnoreCase)) {
        throw 'index.html contiene una referencia de asset fuera de frontend/dist.'
    }

    if (-not (Test-Path -LiteralPath $resolvedAssetPath -PathType Leaf)) {
        throw "Falta un asset referenciado por index.html: $relativeAssetPath."
    }
}

$bundleFiles = @(Get-ChildItem -LiteralPath $distributionRootPath -Recurse -File)

if ($bundleFiles.Count -eq 0) {
    throw 'frontend/dist no contiene archivos.'
}

$sensitiveFiles = @($bundleFiles | Where-Object {
    $_.FullName.Substring($distributionRootPath.Length) -match $sensitivePathPattern
})

if ($sensitiveFiles.Count -gt 0) {
    throw 'frontend/dist contiene archivos con nombres de entorno, credenciales o bases de datos locales.'
}

$scannedTextFiles = 0

foreach ($file in $bundleFiles) {
    if ($file.Extension.ToLowerInvariant() -notin $textExtensions) {
        continue
    }

    $content = [System.IO.File]::ReadAllText($file.FullName)
    $scannedTextFiles++

    foreach ($entry in $credentialPatterns.GetEnumerator()) {
        if ([regex]::IsMatch($content, $entry.Value)) {
            $relativePath = $file.FullName.Substring($distributionRootPath.Length).TrimStart('\\', '/')
            throw "frontend/dist contiene un patron de $($entry.Key) en $relativePath. El valor no se mostrara."
        }
    }
}

Write-Host "Bundle frontend aprobado: $($bundleFiles.Count) archivos, $scannedTextFiles archivos de texto revisados y $($assetReferences.Count) assets referenciados existentes." -ForegroundColor Green
