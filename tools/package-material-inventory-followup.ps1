param(
    [Parameter(Mandatory=$true)][ValidateSet('dev','stage')][string]$Target,
    [Parameter(Mandatory=$true)][string]$PrivateDirectory
)
$ErrorActionPreference = 'Stop'
$private = [IO.Path]::GetFullPath($PrivateDirectory)
if (-not $private.StartsWith('C:\SVS-Private\material-inventory-', [StringComparison]::OrdinalIgnoreCase)) { throw 'Private directory required' }
$native = Join-Path $private $Target
$manifest = Get-Content -Raw (Join-Path $native 'baseline.json') | ConvertFrom-Json -AsHashtable
if ($manifest.target -ne $Target) { throw 'Wrong target' }
$encoding = [Text.UTF8Encoding]::new($false)
$out = Join-Path $private ('payload-'+$Target)
$files = @{}
foreach ($path in $manifest.baseline.Keys) {
    $old = [IO.File]::ReadAllText((Join-Path $native $path)).Replace("`r`n","`n")
    switch ($path) {
        'app/ClubUnio/NavigationStructure.php' {
            $anchor = "'CompetitionResource'"
            if (($old.Split($anchor)).Count -ne 2) { throw 'Navigation anchor changed' }
            $wanted = if ($old.Contains("'MaterialInventory'")) { $old } else { $old.Replace($anchor,$anchor+", 'MaterialInventory'") }
        }
        'app/ClubUnio/Services/MaterialInventoryAccess.php' {
            $anchor = '        if (in_array($link->role, ModulePermissionService::FULL_BACKOFFICE_ROLES, true)) {'
            $replacement = @'
        $fullRoles = defined(ModulePermissionService::class.'::FULL_BACKOFFICE_ROLES')
            ? ModulePermissionService::FULL_BACKOFFICE_ROLES : ['admin', 'office'];
        if (in_array($link->role, $fullRoles, true)) {
'@
            $wanted = if ($old.Contains($anchor)) { $old.Replace($anchor,$replacement) } else { $old }
            $local = [IO.File]::ReadAllText((Join-Path (Get-Location) $path)).Replace("`r`n","`n").Replace('clubora.','clubunio.')
            if ($wanted -ne $local) { throw 'Unreviewed material compatibility change' }
        }
        { $_ -in @('app/ClubUnio/Services/MaterialInventoryService.php', 'lang/de/material_inventory.php', 'lang/en/material_inventory.php', 'tools/material-inventory-native-qa.php', 'resources/views/clubunio/material-inventory/workspace.blade.php') } {
            $wanted = [IO.File]::ReadAllText((Join-Path (Get-Location) $path)).Replace("`r`n","`n").Replace('clubora.','clubunio.')
        }
        default { throw 'Followup file not approved' }
    }
    $destination = Join-Path (Join-Path $out 'files') $path
    New-Item -ItemType Directory -Force (Split-Path $destination) | Out-Null
    [IO.File]::WriteAllText($destination,$wanted,$encoding)
    $files[$path] = (Get-FileHash $destination -Algorithm SHA256).Hash.ToLowerInvariant()
}
$manifest.files = $files
[IO.File]::WriteAllText((Join-Path $out 'manifest.json'),(ConvertTo-Json $manifest -Depth 8),$encoding)
Write-Output "Prepared $($files.Count) pinned material followup files for $Target"
