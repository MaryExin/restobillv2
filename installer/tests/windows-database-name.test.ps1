# Execute only extracted pure selection functions against disposable files.
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$tokens = $null; $parseErrors = $null
$source = Join-Path $PSScriptRoot '../windows/install-standalone.ps1'
$tree = [System.Management.Automation.Language.Parser]::ParseFile($source, [ref]$tokens, [ref]$parseErrors)
if ($parseErrors.Count) { throw ($parseErrors | Out-String) }
foreach ($name in @('Assert-PrimaryDatabaseName', 'Get-PrimaryDatabaseSelection', 'Save-InterruptedPrimaryDatabaseName')) {
    $node = $tree.Find({param($item) $item -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $item.Name -eq $name}, $false)
    if (-not $node) { throw "Missing selection function: $name" }
    . ([scriptblock]::Create($node.Extent.Text))
}
$count = 0
function Check([bool]$Condition, [string]$Label) { if (-not $Condition) { throw "FAIL: $Label" }; $script:count++; Write-Output "PASS: $Label" }
function Reject([scriptblock]$Action, [string]$Label) { $failed = $false; try { & $Action | Out-Null } catch { $failed = $true }; Check $failed $Label }
# The production pin helper writes only the fixture state below. Windows ACL
# application is mocked; no production path, service, or installer body is run.
$protectedPaths = New-Object System.Collections.Generic.List[string]
function Assert-NoReparsePoint([string]$Path) {}
function Set-PrivateAcl([string]$Path) { $script:protectedPaths.Add($Path) }
function Write-Utf8File([string]$Path, [string]$Contents) { [IO.File]::WriteAllText($Path, $Contents) }
$root = Join-Path ([IO.Path]::GetTempPath()) ('lightem-dbname-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory $root | Out-Null
try {
    foreach ($name in @('Restaurant', 'store_2026', ('A' * 64), 'db_cnc_pos')) { Check ((Assert-PrimaryDatabaseName $name) -ceq $name) "valid name preserved: $name" }
    foreach ($name in @('', ' ', '1store', '_store', ('A' * 65), 'store-name', 'store.name', 'store/name', 'store name', 'store" -Other', "store`nname", 'café', 'MYSQL', 'Information_Schema', 'performance_schema', 'sys', 'REPORTS_DATABASE')) {
        Reject { Assert-PrimaryDatabaseName $name } "invalid or reserved name rejected: [$name]"
    }
    $choice = Get-PrimaryDatabaseSelection 'Fresh' $null '' $root
    Check ($choice.RequiresName -and $choice.Name -ceq '') 'fresh selection remains blank and required'
    $choice = Get-PrimaryDatabaseSelection 'Fresh' $null 'MyRestaurant' $root
    Check ($choice.RequiresName -and $choice.Name -ceq 'MyRestaurant') 'fresh choice remains exact for provisioning or copy'
    $choice = Get-PrimaryDatabaseSelection 'Standalone' ([pscustomobject]@{status='ready'}) '' $root
    Check (-not $choice.RequiresName -and $choice.Name -ceq '') 'old ready store omits database argument and skips prompt'
    Reject { Get-PrimaryDatabaseSelection 'Standalone' ([pscustomobject]@{status='ready'}) 'Replacement' $root } 'old ready store cannot be renamed by an unattended flag'
    foreach ($status in @('ready','initializing')) {
        $state = [pscustomobject]@{status=$status;primaryDatabase='ChosenStore'}
        $choice = Get-PrimaryDatabaseSelection 'Standalone' $state '' $root
        Check (-not $choice.RequiresName -and $choice.Name -ceq 'ChosenStore') "$status selection uses protected saved name"
        Check ((Get-PrimaryDatabaseSelection 'Standalone' $state 'ChosenStore' $root).Name -ceq 'ChosenStore') "$status accepts same explicit name"
        Reject { Get-PrimaryDatabaseSelection 'Standalone' $state 'DifferentStore' $root } "$status rejects name change"
    }
    $partial = [pscustomobject]@{status='initializing'}
    Check ((Get-PrimaryDatabaseSelection 'Standalone' $partial '' $root).RequiresName) 'uncommitted old interrupted install still requires a choice'
    New-Item -ItemType Directory (Join-Path $root 'api') | Out-Null
    [IO.File]::WriteAllText((Join-Path $root '.env'), 'fixture private configuration')
    [IO.File]::WriteAllText((Join-Path $root 'api/config.php'), 'fixture private configuration')
    $choice = Get-PrimaryDatabaseSelection 'Standalone' $partial '' $root
    Check (-not $choice.RequiresName -and $choice.Name -ceq '') 'committed interrupted store preserves backend configuration without reading credentials'
    Reject { Get-PrimaryDatabaseSelection 'Standalone' $partial 'OtherStore' $root } 'committed interrupted store cannot be renamed'
    Reject { Get-PrimaryDatabaseSelection 'Standalone' ([pscustomobject]@{status='initializing';primaryDatabase='reports_database'}) '' $root } 'invalid protected name is never forwarded'
    Check ([IO.File]::ReadAllText((Join-Path $root '.env')) -ceq 'fixture private configuration') 'selection leaves saved configuration unchanged'

    $emptyBackend = Join-Path $root 'empty-backend'
    New-Item -ItemType Directory $emptyBackend | Out-Null
    $statePath = Join-Path $root 'standalone-runtime.json'
    $backupPath = Join-Path $root 'saved-runtime.json'
    $old = [pscustomobject]@{status='initializing';sourceKind='xampp-copy';buildId='123';runtimeRoot='fixture-old-runtime';runtimeManifestSha256=('a' * 64);httpPort=8080}
    Write-Utf8File $statePath ($old | ConvertTo-Json)
    $choice = Get-PrimaryDatabaseSelection 'Standalone' $old 'RetryStore' $emptyBackend
    Save-InterruptedPrimaryDatabaseName $old $choice $statePath
    $saved = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
    Check ($saved.primaryDatabase -ceq 'RetryStore') 'older interrupted setup pins its newly selected name before database work'
    Check ($saved.buildId -ceq '123' -and $saved.sourceKind -ceq 'xampp-copy' -and $saved.runtimeRoot -ceq 'fixture-old-runtime' -and $saved.runtimeManifestSha256 -ceq ('a' * 64)) 'pinning preserves original runtime and source ownership metadata'
    Check ($protectedPaths.Count -eq 2 -and $protectedPaths[0] -ceq "$statePath.tmp" -and $protectedPaths[1] -ceq $statePath) 'pin temporary and final files receive private permissions'
    Copy-Item -LiteralPath $statePath -Destination $backupPath
    Write-Utf8File $statePath '{"status":"initializing","temporaryMutation":true}'
    Copy-Item -LiteralPath $backupPath -Destination $statePath -Force
    $restored = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
    $retry = Get-PrimaryDatabaseSelection 'Standalone' $restored '' $emptyBackend
    Check (-not $retry.RequiresName -and $retry.Name -ceq 'RetryStore') 'backup and rollback retain the name so retry never prompts again'
    Reject { Get-PrimaryDatabaseSelection 'Standalone' $restored 'DifferentStore' $emptyBackend } 'retry after rollback cannot choose a different database'
    $before = [IO.File]::ReadAllText($statePath)
    Save-InterruptedPrimaryDatabaseName $restored $retry $statePath
    Check ([IO.File]::ReadAllText($statePath) -ceq $before) 'an already pinned state is not rewritten'
    Save-InterruptedPrimaryDatabaseName ([pscustomobject]@{status='ready'}) @{RequiresName=$false;Name=''} $statePath
    Save-InterruptedPrimaryDatabaseName $partial (Get-PrimaryDatabaseSelection 'Standalone' $partial '' $root) $statePath
    Check ([IO.File]::ReadAllText($statePath) -ceq $before) 'ready and committed stores are not changed by pending-choice persistence'
    $unrecorded = [pscustomobject]@{status='initializing';buildId='123'}
    Reject { Save-InterruptedPrimaryDatabaseName $unrecorded @{RequiresName=$true;Name='OtherStore'} $statePath } 'changed ownership state is rejected before pinning'
    Check ([IO.File]::ReadAllText($statePath) -ceq $before) 'ownership mismatch preserves the saved state and name'
    Write-Output "Completed $count database-name selection checks."
} finally { Remove-Item -LiteralPath $root -Recurse -Force }
