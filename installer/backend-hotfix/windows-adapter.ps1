param(
  [ValidateSet('Inspect','Stop','Start','Metadata','SetMetadata')][string]$Action,
  [string]$Path = '', [string]$Acl = ''
)
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$state = Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'LightemStandalone'
$backend = Join-Path $state 'backend'
function Assert-SafePath([string]$Value) {
  $current = [IO.Path]::GetFullPath($Value)
  while ($current) {
    if (Test-Path -LiteralPath $current) {
      if ((Get-Item -LiteralPath $current -Force).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'A standalone path is redirected.' }
    }
    $parent = [IO.Path]::GetDirectoryName($current)
    if ($parent -eq $current) { break }
    $current = $parent
  }
}
function Assert-ProtectedAcl([string]$Value, $Security, [string]$CurrentUserSid) {
  $descriptor = $security.GetSecurityDescriptorSddlForm([Security.AccessControl.AccessControlSections]::Access)
  if (-not $descriptor.StartsWith('D:',[StringComparison]::Ordinal) -or $descriptor.Contains('NO_ACCESS_CONTROL')) { throw 'A standalone path has no explicit protected access list.' }
  $trusted = @('S-1-5-18','S-1-5-32-544',$CurrentUserSid)
  if ($security.GetOwner([Security.Principal.SecurityIdentifier]).Value -notin $trusted) { throw 'A standalone path is not administrator-owned.' }
  $writeRights = [Security.AccessControl.FileSystemRights]'Write, Delete, DeleteSubdirectoriesAndFiles, ChangePermissions, TakeOwnership'
  foreach ($rule in $security.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])) {
    if ($rule.AccessControlType -eq 'Allow' -and ($rule.FileSystemRights -band $writeRights) -ne 0 -and $rule.IdentityReference.Value -notin $trusted) { throw 'A standalone path permits non-administrator writes.' }
  }
}
function Assert-ProtectedPath([string]$Value) {
  Assert-SafePath $Value
  $current = [IO.Path]::GetFullPath($Value)
  if (-not $current.Equals($state,[StringComparison]::OrdinalIgnoreCase) -and -not $current.StartsWith($state + '\',[StringComparison]::OrdinalIgnoreCase)) { throw 'The protected path is outside the standalone installation.' }
  while ($current) {
    Assert-ProtectedAcl $current (Get-Acl -LiteralPath $current) ([Security.Principal.WindowsIdentity]::GetCurrent().User.Value)
    if ($current.Equals($state,[StringComparison]::OrdinalIgnoreCase)) { break }
    $current = [IO.Path]::GetDirectoryName($current)
  }
}
function Assert-ApacheServiceConfigEvidence([string]$Config) {
  $key = Get-Item -LiteralPath 'Registry::HKEY_LOCAL_MACHINE\SYSTEM\CurrentControlSet\Services\LightemApache\Parameters' -ErrorAction Stop
  try {
    if ($key.GetValueKind('ConfigArgs') -ne [Microsoft.Win32.RegistryValueKind]::MultiString) { throw 'The Apache configuration arguments are not REG_MULTI_SZ.' }
    $actual = $key.GetValue('ConfigArgs',$null,[Microsoft.Win32.RegistryValueOptions]::DoNotExpandEnvironmentNames)
    if ($actual -isnot [string[]] -or $actual.Count -ne 2 -or $actual[0] -cne '-f' -or $actual[1] -cne $Config) { throw 'The HTTP service registry configuration does not match this standalone installation.' }
  } finally { if ($key) { $key.Close() } }
}
function Get-OwnedHttp {
  foreach ($file in @($state, $backend, (Join-Path $state 'standalone-runtime.json'), (Join-Path $state 'Installer\backups'))) { Assert-ProtectedPath $file }
  $runtime = Get-Content -LiteralPath (Join-Path $state 'standalone-runtime.json') -Raw | ConvertFrom-Json
  if ($runtime.runtimeKind -ne 'standalone' -or $runtime.status -ne 'ready') { throw 'Standalone setup or recovery is incomplete.' }
  $root = [IO.Path]::GetFullPath([string]$runtime.runtimeRoot)
  $prefix = (Join-Path $state 'runtime') + '\'
  if (-not $root.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase) -or $root.Substring($prefix.Length) -notmatch '^[a-fA-F0-9]{16}$') { throw 'The private runtime path is not recognized.' }
  Assert-ProtectedPath $root
  $exe = Join-Path $root 'apache\bin\httpd.exe'
  $config = Join-Path $state 'config\httpd.conf'
  Assert-ProtectedPath $exe; Assert-ProtectedPath $config
  Assert-ProtectedPath (Join-Path $root 'php\php.exe')
  $service = Get-CimInstance Win32_Service -Filter "Name='LightemApache'"
  $expected = '"' + $exe + '" -k runservice -n LightemApache -f "' + $config + '"'
  if (-not $service -or -not ([string]$service.StartName).Equals('NT SERVICE\LightemApache',[StringComparison]::OrdinalIgnoreCase) -or
      -not ([string]$service.PathName).Equals($expected,[StringComparison]::OrdinalIgnoreCase)) { throw 'The HTTP service does not belong to this standalone installation.' }
  Assert-ApacheServiceConfigEvidence $config
  if ($service.State -notin @('Running','Stopped')) { throw 'The HTTP service is changing state. Retry after it settles.' }
  return $service
}
try {
  $principal = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
  if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'Run the patch as administrator.' }
  $service = Get-OwnedHttp
  switch ($Action) {
    'Inspect' { @{ running = ($service.State -eq 'Running') } | ConvertTo-Json -Compress }
    'Stop' {
      if ($service.State -eq 'Running') { Stop-Service -Name LightemApache; (Get-Service LightemApache).WaitForStatus('Stopped',[TimeSpan]::FromSeconds(30)) }
      @{ success = $true } | ConvertTo-Json -Compress
    }
    'Start' {
      if ($service.State -eq 'Stopped') { Start-Service -Name LightemApache; (Get-Service LightemApache).WaitForStatus('Running',[TimeSpan]::FromSeconds(30)) }
      @{ success = $true } | ConvertTo-Json -Compress
    }
    default {
      $full = [IO.Path]::GetFullPath($Path)
      if (-not $full.StartsWith($backend + '\',[StringComparison]::OrdinalIgnoreCase)) { throw 'Metadata operation is outside the standalone backend.' }
      Assert-ProtectedPath $full
      if (-not (Test-Path -LiteralPath $full -PathType Leaf)) { throw 'The backend metadata target is not a regular file.' }
      if ($Action -eq 'Metadata') {
        $security = Get-Acl -LiteralPath $full
        @{ acl = $security.GetSecurityDescriptorSddlForm([Security.AccessControl.AccessControlSections]::All) } | ConvertTo-Json -Compress
      } else {
        if ([IO.Path]::GetFileName($full) -notmatch '^\.qr-hotfix-[a-f0-9]{16}\.tmp$') { throw 'Only a staged hotfix file may receive preserved permissions.' }
        $security = New-Object Security.AccessControl.FileSecurity
        $security.SetSecurityDescriptorSddlForm($Acl)
        Set-Acl -LiteralPath $full -AclObject $security
        Assert-ProtectedPath $full
        @{ success = $true } | ConvertTo-Json -Compress
      }
    }
  }
} catch { [Console]::Error.WriteLine($_.Exception.Message); exit 1 }
