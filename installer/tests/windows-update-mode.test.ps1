# Run only extracted installer policy functions; never execute services or SQL.
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$tokens = $null; $parseErrors = $null
$tree = [System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot '../windows/install-standalone.ps1'), [ref]$tokens, [ref]$parseErrors)
if ($parseErrors.Count) { throw ($parseErrors | Out-String) }
foreach ($name in @('Assert-PrimaryDatabaseName', 'Get-StandaloneWizardChoice', 'Resolve-StandaloneUpdateMode', 'Get-ResetFailurePolicy', 'Get-StandaloneResetStatus', 'Get-ResetCredentialsPath', 'Get-ResetDatabaseSelection', 'Get-StandaloneDatabaseHint')) {
    $node = $tree.Find({param($item) $item -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $item.Name -eq $name}, $false)
    if (-not $node) { throw "Missing update mode function: $name" }
    . ([scriptblock]::Create($node.Extent.Text))
}
$count = 0
function Check([bool]$Condition, [string]$Label) { if (-not $Condition) { throw "FAIL: $Label" }; $script:count++; Write-Output "PASS: $Label" }
function Reject([scriptblock]$Action, [string]$Label) { $failed = $false; try { & $Action | Out-Null } catch { $failed = $true }; Check $failed $Label }
$none = [pscustomobject]@{phase='none';pending=$false;requiresRecovery=$false;matchesBuild=$true}
$ready = [pscustomobject]@{status='ready'}
$initializing = [pscustomobject]@{status='initializing'}
$preserve = @{RequiresName=$false;Name='ChosenStore'}
$new = @{RequiresName=$true;Name=''}
Check ((Get-StandaloneWizardChoice 'Fresh' $null $new $none) -ceq 'required') 'new store asks for a blank custom database name'
Check ((Get-StandaloneWizardChoice 'Standalone' $ready $preserve $none) -ceq 'existing') 'only ready stores receive the update or reset choice'
Check ((Get-StandaloneWizardChoice 'Standalone' $initializing $preserve $none) -ceq 'preserve') 'interrupted named stores resume without offering reset'
Check ((Get-StandaloneWizardChoice 'Standalone' $initializing $new $none) -ceq 'required') 'older uncommitted stores collect their original name choice'
foreach ($kind in @('Fresh','Standalone')) {
    $state = if ($kind -eq 'Standalone') { $ready } else { $null }
    $mode = Resolve-StandaloneUpdateMode $kind $state 'app-only' $false $none
    Check ($mode.Mode -ceq 'app-only' -and -not $mode.Confirmed -and -not $mode.Resume) "$kind defaults to app-only without reset authorization"
}
Reject { Resolve-StandaloneUpdateMode 'Standalone' $ready 'reset' $false $none } 'ready stores cannot reset without a second confirmation'
Reject { Resolve-StandaloneUpdateMode 'Fresh' $null 'reset' $true $none } 'explicit reset cannot initialize an unowned fresh destination'
Reject { Resolve-StandaloneUpdateMode 'Standalone' $initializing 'reset' $true $none } 'an interrupted first installation cannot begin a reset'
Reject { Resolve-StandaloneUpdateMode 'Standalone' $ready 'app-only' $true $none } 'ambiguous app-only and reset flags are rejected'
Reject { Resolve-StandaloneUpdateMode 'Standalone' $ready 'unexpected' $false $none } 'unknown mode is rejected'
Reject { Resolve-StandaloneUpdateMode 'Standalone' $ready 'reset' $false $none $true } 'stale resume choice cannot start a new reset when its journal disappeared'
Reject { Resolve-StandaloneUpdateMode 'Standalone' $ready 'reset' $true ([pscustomobject]@{phase='completed';pending=$false;matchesBuild=$true}) $true } 'a reset completed by another installer cannot be repeated by a stale resume wizard'
$mode = Resolve-StandaloneUpdateMode 'Standalone' $ready 'reset' $true $none
Check ($mode.Mode -ceq 'reset' -and $mode.Confirmed -and -not $mode.Resume) 'confirmed ready store can select a primary name for reset'
Reject { Get-ResetDatabaseSelection '' $false $none } 'Start fresh cannot silently use the existing primary name'
foreach ($name in @(' ', 'reports_database', 'mysql', '1store', 'a-b', 'A" -Other')) {
    Reject { Get-ResetDatabaseSelection $name $false $none } "Start fresh rejects invalid target: [$name]"
}
foreach ($name in @('NewRestaurant', 'ExistingStore', 'db_cnc_pos')) {
    $selected = Get-ResetDatabaseSelection $name $false $none
    Check ($selected.RequiresName -and $selected.Name -ceq $name) "Start fresh uses only explicitly entered target: $name"
}
$pinnedReset = [pscustomobject]@{phase='committed';pending=$true;targetDatabaseName='NewRestaurant';currentDatabaseName='OldRestaurant'}
$selected = Get-ResetDatabaseSelection '' $true $pinnedReset
Check (-not $selected.RequiresName -and $selected.Name -ceq 'NewRestaurant') 'committed resume uses receipt target even when runtime pin still names the source'
Check ((Get-ResetDatabaseSelection 'NewRestaurant' $true $pinnedReset).Name -ceq 'NewRestaurant') 'resume accepts the exact already confirmed target'
Reject { Get-ResetDatabaseSelection 'OtherRestaurant' $true $pinnedReset } 'resume cannot select a different primary name'
Reject { Get-ResetDatabaseSelection '' $true $none } 'missing target pin fails instead of inventing a reset name'
Check ((Get-StandaloneDatabaseHint ([pscustomobject]@{primaryDatabase='OldRestaurant'}) ([pscustomobject]@{currentDatabaseName='NewRestaurant'})) -ceq 'NewRestaurant') 'backend hint takes precedence over an old runtime pin after commit'
Check ((Get-StandaloneDatabaseHint ([pscustomobject]@{primaryDatabase='OldRestaurant'}) $none) -ceq 'OldRestaurant') 'older no-receipt state supplies its current primary-name hint'
Check ((Get-StandaloneDatabaseHint $null $none) -ceq '') 'fresh setup has no fabricated name hint'
Check ((Get-StandaloneDatabaseHint $null ([pscustomobject]@{currentDatabaseName='123_legacy'})) -ceq '123_legacy') 'legacy name can be shown as a hint without becoming a new-name default'
Reject { Get-StandaloneDatabaseHint $null ([pscustomobject]@{currentDatabaseName='bad|name'}) } 'invalid hint cannot inject the native choice protocol delimiter'
foreach ($phase in @('prepared','staged','resetting','committed','recovery-required')) {
    $pending = [pscustomobject]@{phase=$phase;pending=$true;requiresRecovery=($phase -in @('resetting','recovery-required'));matchesBuild=$true}
    Check ((Get-StandaloneWizardChoice 'Standalone' $ready $preserve $pending) -ceq 'resuming') "$phase offers only the existing authorized operation"
    $mode = Resolve-StandaloneUpdateMode 'Standalone' $ready 'app-only' $false $pending
    Check ($mode.Mode -ceq 'reset' -and $mode.Confirmed -and $mode.Resume) "$phase resumes previous authorization even without a new reset flag"
    $resumeMode = Resolve-StandaloneUpdateMode 'Standalone' $ready 'reset' $false $pending $true
    Check ($resumeMode.Resume -and $resumeMode.Confirmed) "$phase accepts the explicit resume-only native action"
    $pending.matchesBuild = $false
    Reject { Resolve-StandaloneUpdateMode 'Standalone' $ready 'reset' $true $pending } "$phase cannot be resumed by a different build"
}
foreach ($phase in @('none','prepared','staged','rolled-back','completed')) {
    $policy = Get-ResetFailurePolicy ([pscustomobject]@{phase=$phase}) $false
    Check (-not $policy.RetainFiles -and -not $policy.StopServices) "$phase with no committed reset can restore the original backend"
}
$policy = Get-ResetFailurePolicy ([pscustomobject]@{phase='committed'}) $false
Check ($policy.RetainFiles -and -not $policy.StopServices) 'committed journal protects new credentials even if PHP output was lost'
$policy = Get-ResetFailurePolicy ([pscustomobject]@{phase='completed'}) $true
Check ($policy.RetainFiles) 'acknowledgment response loss cannot restore old credentials over a committed reset'
foreach ($phase in @('resetting','recovery-required')) {
    $policy = Get-ResetFailurePolicy ([pscustomobject]@{phase=$phase}) $false
    Check ($policy.RetainFiles -and $policy.StopServices) "$phase preserves recovery state and keeps both services stopped"
}
$policy = Get-ResetFailurePolicy $null $false
Check ($policy.RetainFiles -and $policy.StopServices) 'unreadable or invalid journal fails closed without replacing configuration'
$policy = Get-ResetFailurePolicy ([pscustomobject]@{phase='rolled-back'}) $false $true
Check ($policy.RetainFiles -and $policy.StopServices) 'verified recovery keeps original restored config instead of replacing it with a partial retry backup'

# Exercise the real read-only status wrapper with a synthetic journal and a
# mocked bundled-PHP boundary, validating argv and response parsing only.
$root = Join-Path ([IO.Path]::GetTempPath()) ('lightem-update-mode-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory $root | Out-Null
$script:phpCalls = 0
$script:statusJson = '{"phase":"committed","pending":true,"requiresRecovery":false,"matchesBuild":true}'
function Assert-NoReparsePoint([string]$Path) {}
function Invoke-BundledPhp([string]$Runtime, [string]$Ini, [string[]]$Arguments, [string]$Label) {
    $script:phpCalls++
    Check ($Arguments[0] -ceq '-n' -and $Arguments[1].EndsWith('reset-status.php')) 'status uses the shared read-only helper with no PHP configuration' | Out-Null
    Check (($Arguments -join '|') -match '--root\|.*--build-id\|123' -and $Arguments -notcontains '--confirm-reset') 'status passes only the root and expected build identity' | Out-Null
    return $script:statusJson
}
try {
    $status = Get-StandaloneResetStatus $root $root '123'
    Check ($status.phase -ceq 'none' -and $script:phpCalls -eq 0) 'missing journal needs no PHP launch or filesystem mutation'
    [IO.File]::WriteAllText((Join-Path $root '.lightem-reset.json'), 'synthetic journal; PHP parsing mocked')
    $status = Get-StandaloneResetStatus $root $root '123'
    Check ($status.pending -and $status.phase -ceq 'committed') 'shared status result is returned without reading credentials'
    $script:statusJson = '{"phase":"unknown","pending":false,"requiresRecovery":false,"matchesBuild":true}'
    Reject { Get-StandaloneResetStatus $root $root '123' } 'unknown phase is rejected'
    $script:statusJson = '{"phase":"committed","pending":"false","requiresRecovery":false,"matchesBuild":true}'
    Reject { Get-StandaloneResetStatus $root $root '123' } 'string booleans cannot bypass pending-state validation'
    Check ([IO.File]::ReadAllText((Join-Path $root '.lightem-reset.json')) -ceq 'synthetic journal; PHP parsing mocked') 'status inspection never rewrites the journal'
    Remove-Item -LiteralPath (Join-Path $root '.lightem-reset.json') -Force
    [IO.File]::WriteAllText((Join-Path $root '.lightem-managed-install.json'), 'synthetic marker; PHP parsing mocked')
    $script:statusJson = '{"phase":"none","pending":false,"requiresRecovery":false,"matchesBuild":false,"currentDatabaseName":"NamedExistingStore","targetDatabaseName":""}'
    $status = Get-StandaloneResetStatus $root $root '123'
    Check ((Get-StandaloneDatabaseHint $null $status) -ceq 'NamedExistingStore') 'existing store without a reset receipt still obtains its managed primary-name hint'
    $credentialsRoot = Join-Path $root 'credentials'
    New-Item -ItemType Directory $credentialsRoot | Out-Null
    $originalNote = Join-Path $credentialsRoot 'original-reset.txt'
    [IO.File]::WriteAllText($originalNote, 'synthetic protected note')
    Check ((Get-ResetCredentialsPath ([pscustomobject]@{credentialsFile=$originalNote}) $credentialsRoot) -ceq $originalNote) 'committed retry reuses its original protected access note'
    Reject { Get-ResetCredentialsPath ([pscustomobject]@{credentialsFile=(Join-Path $root '.lightem-reset.json')}) $credentialsRoot } 'access note outside protected credentials directory is rejected'
    Reject { Get-ResetCredentialsPath ([pscustomobject]@{credentialsFile=(Join-Path $credentialsRoot 'missing.txt')}) $credentialsRoot } 'missing committed access note is not silently replaced by a fresh note'
} finally { Remove-Item -LiteralPath $root -Recurse -Force }
Write-Output "Completed $count update-mode checks."
