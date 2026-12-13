#requires -Version 7.0
param([string]$PhpAccountSid = [Security.Principal.WindowsIdentity]::GetCurrent().User.Value)

$ErrorActionPreference = 'Stop'
if ([Environment]::OSVersion.Platform -ne [PlatformID]::Win32NT) { throw 'Use owner-only filesystem permissions for the PHP account on non-Windows hosts.' }
$projectRoot = Split-Path -Parent $PSScriptRoot
$directory = [IO.Path]::GetFullPath((Join-Path $projectRoot '.runtime/sessions'))
if (!$directory.StartsWith([IO.Path]::GetFullPath($projectRoot) + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) {
    throw 'Session directory is outside the project.'
}
New-Item -ItemType Directory -Path $directory -Force | Out-Null
$directoryInfo = [IO.DirectoryInfo]::new($directory)
$acl = [IO.FileSystemAclExtensions]::GetAccessControl($directoryInfo, [Security.AccessControl.AccessControlSections]::Access)
$acl.SetAccessRuleProtection($true, $false)
foreach ($existingRule in $acl.GetAccessRules($true, $true, [Security.Principal.SecurityIdentifier])) {
    $acl.RemoveAccessRuleSpecific($existingRule)
}
$inheritance = [Security.AccessControl.InheritanceFlags]'ContainerInherit, ObjectInherit'
$propagation = [Security.AccessControl.PropagationFlags]::None
foreach ($sidText in @($PhpAccountSid, [Security.Principal.WindowsIdentity]::GetCurrent().User.Value, 'S-1-5-18', 'S-1-5-32-544') | Sort-Object -Unique) {
    $sid = [Security.Principal.SecurityIdentifier]::new($sidText)
    $rule = [Security.AccessControl.FileSystemAccessRule]::new($sid, 'FullControl', $inheritance, $propagation, 'Allow')
    $acl.AddAccessRule($rule)
}
[IO.FileSystemAclExtensions]::SetAccessControl($directoryInfo, $acl)
if (!(Get-Acl -LiteralPath $directory).AreAccessRulesProtected) { throw 'Session directory ACL protection failed.' }
'Private session storage ACL configured for the PHP account, deploying account, SYSTEM and Administrators.'
