param(
    [ValidateRange(1024, 65535)]
    [int]$Port = 8001,
    [switch]$Live,
    [switch]$PrepareOnly,
    [ValidateRange(1024, 65535)]
    [int]$ConnectPreviewPort,
    [string]$Php = 'C:\xampp\php\php.exe',
    [string]$Mysql = 'C:\xampp\mysql\bin\mysql.exe'
)

$ErrorActionPreference = 'Stop'
if ($Live -and $PSBoundParameters.ContainsKey('ConnectPreviewPort')) {
    throw 'ConnectPreviewPort is for the shared team snapshot.'
}
$projectRoot = Split-Path -Parent $PSScriptRoot
$presentationDatabase = if ($Live) { 'mypark_presentation' } else { 'mypark_team_presentation' }
$seedMarker = if ($Live) { 'presentation_history_v1' } else { 'team_snapshot_v1' }
$connection = @('--protocol=tcp', '--host=127.0.0.1', '--port=3306', '--user=root')

function Import-PresentationSql($path) {
    $arguments = @{ FilePath = $Mysql; ArgumentList = ($connection + $presentationDatabase)
        RedirectStandardInput = $path; WindowStyle = 'Hidden'; Wait = $true; PassThru = $true }
    $sqlImport = Start-Process @arguments
    if ($sqlImport.ExitCode -ne 0) { throw "Import failed for $(Split-Path -Leaf $path)." }
}

$oldEnvironment = @{}
$settings = @{ MYPARK_DB_NAME = $presentationDatabase; MYPARK_DB_HOST = '127.0.0.1'; MYPARK_DB_PORT = '3306';
    MYPARK_DB_USER = 'root'; MYPARK_DB_PASSWORD = $null }
try {
    foreach ($name in $settings.Keys) {
        $oldEnvironment[$name] = [Environment]::GetEnvironmentVariable($name, 'Process')
        [Environment]::SetEnvironmentVariable($name, $settings[$name], 'Process')
    }
    & $Mysql @connection -e "CREATE DATABASE IF NOT EXISTS $presentationDatabase CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    if ($LASTEXITCODE) { throw 'Start MySQL in XAMPP before opening the presentation.' }

    $initialized = & $Mysql @connection $presentationDatabase --batch --skip-column-names -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workspace_counters'"
    if ($LASTEXITCODE) { throw 'Could not inspect the presentation database.' }
    $hasHistory = if ($initialized -eq '1') {
        & $Mysql @connection $presentationDatabase --batch --skip-column-names -e "SELECT COUNT(*) FROM workspace_counters WHERE workspace_id='shared' AND counter_name='$seedMarker'"
        if ($LASTEXITCODE) { throw 'Could not inspect the presentation records.' }
    }
    if ($hasHistory -ne '1') {
        $sql = [IO.File]::ReadAllText((Join-Path $projectRoot 'sql/database.sql'))
        $sql = $sql -replace '(?m)^(CREATE DATABASE IF NOT EXISTS |USE )mypark_sabah(?=[ ;])', ('$1' + $presentationDatabase)
        $tempSql = [IO.Path]::GetTempFileName()
        try {
            [IO.File]::WriteAllText($tempSql, $sql)
            Import-PresentationSql $tempSql
        } finally {
            Remove-Item -LiteralPath $tempSql
        }
    }
    if ($Live) {
        & $Php (Join-Path $PSScriptRoot 'seed-presentation.php')
        if ($LASTEXITCODE) { throw 'Presentation activity could not be prepared.' }
    } elseif ($hasHistory -ne '1') {
        $snapshotImported = & $Mysql @connection $presentationDatabase --batch --skip-column-names -e "SELECT COUNT(*) FROM workspace_counters WHERE workspace_id='shared' AND counter_name='$seedMarker'"
        if ($LASTEXITCODE -or $snapshotImported -ne '1') {
            throw 'The shared snapshot was not imported. Check whether this database already has activity.'
        }
    }

    # Run the staff seed from the shared import on already-prepared databases too.
    $schema = [IO.File]::ReadAllText((Join-Path $projectRoot 'sql/database.sql'))
    $staffSeed = [regex]::Match($schema, '(?s)-- BEGIN presentation staff activity\r?\n(.*?)-- END presentation staff activity')
    if (!$staffSeed.Success) { throw 'The presentation staff seed could not be found.' }
    ('SET @mypark_import_presentation_staff = 1;' + [Environment]::NewLine + $staffSeed.Groups[1].Value) |
        & $Mysql @connection $presentationDatabase
    if ($LASTEXITCODE) { throw 'Presentation staff activity could not be prepared.' }

    if ($PSBoundParameters.ContainsKey('ConnectPreviewPort')) {
        $configPath = Join-Path $projectRoot 'config/presentation.local.php'
        [IO.File]::WriteAllText($configPath, "<?php return ['team_port' => $ConnectPreviewPort];" + [Environment]::NewLine)
        Write-Host "Refresh http://localhost:$ConnectPreviewPort/ in your existing PHP preview."
        return
    }

    if ($PrepareOnly) {
        Write-Host "MySQL database $presentationDatabase is ready."
        return
    }

    Write-Host "MyPark presentation is available at http://127.0.0.1:$Port/"
    & $Php -S "127.0.0.1:$Port" -t $projectRoot
    if ($LASTEXITCODE) { throw 'Could not start the presentation web server.' }
} finally {
    foreach ($name in $oldEnvironment.Keys) {
        [Environment]::SetEnvironmentVariable($name, $oldEnvironment[$name], 'Process')
    }
}
