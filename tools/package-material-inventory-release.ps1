param(
    [Parameter(Mandatory=$true)][ValidateSet('dev','stage')][string]$Target,
    [Parameter(Mandatory=$true)][string]$PrivateDirectory
)
$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path
if ($root -ne 'C:\ClubUnio') { throw 'Canonical workspace required' }
$private = [IO.Path]::GetFullPath($PrivateDirectory)
if (-not $private.StartsWith('C:\SVS-Private\material-inventory-', [StringComparison]::OrdinalIgnoreCase)) { throw 'Private release directory required' }
$native = Join-Path $private $Target
$baseline = Get-Content -Raw -LiteralPath (Join-Path $native 'baseline.json') | ConvertFrom-Json -AsHashtable
if ($baseline.target -ne $Target) { throw 'Wrong native baseline' }
$out = Join-Path $private ('payload-'+$Target)
New-Item -ItemType Directory -Force -Path $out | Out-Null
$files = @{}
$encoding = [Text.UTF8Encoding]::new($false)
foreach ($path in $baseline.baseline.Keys | Sort-Object) {
    $source = Join-Path $root $path
    if (-not (Test-Path -LiteralPath $source -PathType Leaf)) { throw "Missing source: $path" }
    $wanted = [IO.File]::ReadAllText($source).Replace("`r`n","`n").Replace('clubora.','clubunio.')
    $old = Join-Path $native $path
    if (Test-Path -LiteralPath $old) {
        $oldText = [IO.File]::ReadAllText($old).Replace("`r`n","`n")
        switch ($path) {
            'app/Providers/AppServiceProvider.php' {
                $line = "        \Livewire\Livewire::component('clubunio.material-inventory-workspace', \App\Livewire\ClubUnio\MaterialInventoryWorkspace::class);"
                if ($oldText.Contains('clubunio.material-inventory-workspace')) { $wanted = $oldText; break }
                $pattern = '(public function boot\(\): void\s*\{)'
                if ([regex]::Matches($oldText,$pattern).Count -ne 1) { throw 'Provider boot anchor differs' }
                $wanted = [regex]::Replace($oldText,$pattern,('$1'+"`n"+$line),1)
            }
            'app/Providers/Filament/ClubUnioPanelProvider.php' {
                if ($oldText.Contains('\App\ClubUnio\Pages\MaterialInventory::class')) { $wanted = $oldText; break }
                $anchor = '            ->userMenuItems(['
                if (($oldText.Split($anchor)).Count -ne 2) { throw 'Panel page anchor differs' }
                $wanted = $oldText.Replace($anchor, '            ->pages([\App\ClubUnio\Pages\MaterialInventory::class])'+"`n"+$anchor)
            }
            'routes/mobile.php' {
                if ($oldText.Contains('MobileMaterialInventoryRoutes::register();')) { $wanted = $oldText; break }
                $anchor = '        \App\ClubUnio\Mobile\MobileClubhouseRoutes::register();'
                if (($oldText.Split($anchor)).Count -ne 2) { throw 'Mobile route anchor differs' }
                $wanted = $oldText.Replace($anchor,$anchor+"`n"+'        \App\ClubUnio\Mobile\MobileMaterialInventoryRoutes::register();')
            }
            'routes/web.php' {
                if ($oldText.Contains("require __DIR__.'/clubunio-material-inventory.php';")) { $wanted = $oldText; break }
                $anchor = "require __DIR__.'/clubunio-clubhouse.php';"
                if (($oldText.Split($anchor)).Count -ne 2) { throw 'Web route anchor differs' }
                $wanted = $oldText.Replace($anchor,$anchor+"`n"+"require __DIR__.'/clubunio-material-inventory.php';")
            }
            'app/ClubUnio/Services/PermissionCatalog.php' {
                if ($oldText.Contains("'material_inventory' => 'material_inventory.title'")) { $wanted = $oldText; break }
                $module = "        'material_inventory' => 'material_inventory.title',"
                $functionLine = @([regex]::Matches($wanted, "(?m)^.*if \(\`$module === 'material_inventory'\).*$") | ForEach-Object { $_.Value })
                if ($functionLine.Count -ne 1) { throw 'Inventory permission function contract differs' }
                $anchor = '    public const MODULES = ['
                $pattern = '(public static function functions\(string \$module\): array\s*\{)'
                if (($oldText.Split($anchor)).Count -ne 2 -or [regex]::Matches($oldText,$pattern).Count -ne 1) { throw 'Permission catalogue anchors differ' }
                $wanted = $oldText.Replace($anchor,$anchor+"`n"+$module)
                $wanted = [regex]::Replace($wanted,$pattern,('$1'+"`n"+$functionLine[0]),1)
            }
            default {
                if ($oldText -eq $wanted) { break }
                $baseOutput = & git show "HEAD:$path" 2>$null
                if ($LASTEXITCODE -ne 0) { throw "Untracked native collision: $path" }
                $baseText = (($baseOutput -join "`n")+"`n").Replace('clubora.','clubunio.')
                $materialDependencies = @('app/ClubUnio/Services/TeamMaterialAccess.php','app/ClubUnio/Services/MaterialReceiptService.php','app/ClubUnio/Services/MaterialReturnService.php','app/ClubUnio/Services/LegacyMaterialReceiptService.php')
                if ($path -in $materialDependencies -and $oldText -ne $baseText) {
                    $known = $false
                    foreach ($commit in (& git log --all -30 --format=%H -- $path)) {
                        $candidate = ((& git show "${commit}:$path") -join "`n")+"`n"
                        if ($candidate.Replace('clubora.','clubunio.') -eq $oldText) { $known = $true; break }
                    }
                    if (-not $known) { throw "Unknown native material dependency variant: $path; review explicitly" }
                } elseif ($oldText -ne $baseText -and $oldText -ne $wanted) {
                    $merge = Join-Path $out 'merge'
                    New-Item -ItemType Directory -Force -Path $merge | Out-Null
                    [IO.File]::WriteAllText((Join-Path $merge 'base.php'), $baseText, $encoding)
                    [IO.File]::WriteAllText((Join-Path $merge 'wanted.php'), $wanted, $encoding)
                    $merged = & git merge-file -p --diff3 $old (Join-Path $merge 'base.php') (Join-Path $merge 'wanted.php')
                    $status = $LASTEXITCODE
                    [IO.File]::WriteAllText((Join-Path $merge 'result.php'), (($merged -join "`n")+"`n"), $encoding)
                    if ($status -ne 0) { throw "Native merge needs review: $path" }
                    $wanted = ($merged -join "`n")+"`n"
                }
            }
        }
    }
    $destination = Join-Path (Join-Path $out 'files') $path
    New-Item -ItemType Directory -Force -Path (Split-Path $destination) | Out-Null
    [IO.File]::WriteAllText($destination,$wanted,$encoding)
    $files[$path] = (Get-FileHash -LiteralPath $destination -Algorithm SHA256).Hash.ToLowerInvariant()
}
$baseline.files = $files
[IO.File]::WriteAllText((Join-Path $out 'manifest.json'),(ConvertTo-Json -InputObject $baseline -Depth 8),$encoding)
Write-Output "Prepared $($files.Count) reviewed $Target files"
