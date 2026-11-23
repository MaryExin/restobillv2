param([switch]$Apply, [switch]$Pause)
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$exitCode = 0
$mutex = $null
$mutexAcquired = $false
try {
  $principal = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
  if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    $arguments = '-NoProfile -ExecutionPolicy Bypass -File "' + $PSCommandPath + '" -Pause' + $(if($Apply){' -Apply'}else{''})
    $process = Start-Process -FilePath "$PSHOME\powershell.exe" -Verb RunAs -ArgumentList $arguments -Wait -PassThru
    if ($process.ExitCode -ne 0) { Write-Host 'The elevated hotfix failed. Use the message and backup path shown in its window.' -ForegroundColor Red }
    exit $process.ExitCode
  }
  $mutex = New-Object Threading.Mutex($false, 'Global\LightemPosRuntimeInstaller')
  try { $mutexAcquired = $mutex.WaitOne(0) } catch [Threading.AbandonedMutexException] { $mutexAcquired = $true }
  if (-not $mutexAcquired) { throw 'Another Lightem installer or hotfix is running.' }
  $env:ProgramData = [Environment]::GetFolderPath('CommonApplicationData')
  $state = Join-Path $env:ProgramData 'LightemStandalone'
  # The adapter verifies ownership, service registration and redirected paths.
  & "$PSHOME\powershell.exe" -NoProfile -ExecutionPolicy Bypass -File "$PSScriptRoot\windows-adapter.ps1" -Action Inspect | Out-Null
  if ($LASTEXITCODE -ne 0) { throw 'Cannot verify the standalone HTTP service.' }
  $runtime = (Get-Content -LiteralPath (Join-Path $state 'standalone-runtime.json') -Raw | ConvertFrom-Json).runtimeRoot
  $php = Join-Path $runtime 'php\php.exe'
  $env:PHP_INI_SCAN_DIR = ''
  $env:PATH = (Join-Path $runtime 'php') + ';' + (Join-Path $runtime 'apache\bin') + ';' + $env:PATH
  $argsList = @('-n', (Join-Path $PSScriptRoot 'hotfix.php'))
  if ($Apply) { $argsList += '--apply' }
  & $php @argsList
  if ($LASTEXITCODE -ne 0) { throw 'The backend hotfix did not complete. Read the message above and retain its backup.' }
  Write-Host 'Done. Existing database records and credentials were not modified.'
} catch { Write-Host $_.Exception.Message -ForegroundColor Red; $exitCode = 1 }
finally {
  if ($mutexAcquired) { $mutex.ReleaseMutex() }
  if ($null -ne $mutex) { $mutex.Dispose() }
  if ($Pause) { [void](Read-Host 'Keep any error and backup path above. Press Enter to close') }
}
exit $exitCode
