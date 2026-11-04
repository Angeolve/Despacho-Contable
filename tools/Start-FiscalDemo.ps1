param(
    [ValidateRange(1024, 65535)][int]$Port = 8077,
    [string]$Php,
    [switch]$Clean,
    [switch]$Stop
)

$ErrorActionPreference = 'Stop'
if ($Clean -and $Stop) { throw 'Usa -Stop antes de -Clean, en comandos separados.' }
if (-not $Php) {
    # Prefer Laragon's PHP rather than another installation on PATH.
    $laragonRoot = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
    $laragonRoot = Split-Path $laragonRoot -Parent
    $candidates = @(Get-ChildItem -Path (Join-Path $laragonRoot 'bin/php/*/php.exe') -ErrorAction SilentlyContinue | Sort-Object FullName -Descending)
    $pathPhp = Get-Command php -ErrorAction SilentlyContinue
    if ($pathPhp) { $candidates += $pathPhp.Source }
    foreach ($candidate in $candidates) {
        $executable = if ($candidate -is [System.IO.FileInfo]) { $candidate.FullName } else { [string]$candidate }
        & $executable -r "exit(PHP_VERSION_ID >= 80200 && extension_loaded('pdo_sqlite') ? 0 : 1);" 2>$null
        if ($LASTEXITCODE -eq 0) { $Php = $executable; break }
    }
}
if (-not $Php) { throw 'No se encontro PHP >= 8.2 con pdo_sqlite. Usa -Php RUTA/php.exe.' }

$demoConsole = Join-Path $PSScriptRoot 'fiscal-demo/console.php'
if ($Clean) { & $Php $demoConsole clean } elseif ($Stop) { & $Php $demoConsole stop } else { & $Php $demoConsole serve "--port=$Port" }
if ($LASTEXITCODE -ne 0) { throw "La demostracion termino con codigo $LASTEXITCODE." }
