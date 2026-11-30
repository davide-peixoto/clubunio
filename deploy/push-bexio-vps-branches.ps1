$ErrorActionPreference = 'Stop'
Set-Location C:\ClubUnio
$data = Get-Content C:\SVS-Private\clubunio-bexio-dev-20261130\git-promotions.json -Raw | ConvertFrom-Json
$credentialText = "protocol=https`nhost=github.com`n`n" | git credential fill
if ($LASTEXITCODE -ne 0) { throw 'Git credential lookup failed' }
$credential = ConvertFrom-StringData ($credentialText -join "`n")
if (-not $credential.password) { throw 'GitHub authorization missing' }
$headers = @{ Authorization = "Bearer $($credential.password)"; Accept = 'application/vnd.github+json'; 'X-GitHub-Api-Version' = '2022-11-28' }
$endpoint = 'https://api.github.com/repos/davide-peixoto/clubunio/hooks'
$hooks = Invoke-RestMethod -Uri $endpoint -Headers $headers
$hooks = @($hooks)
if ($hooks.Count -ne 2 -or @($hooks | Where-Object { ([Uri]$_.config.url).Host -ne 'manage.runcloud.io' }).Count -ne 0) {
    throw 'Unexpected webhook inventory; no hook changed'
}
$changed = @()
try {
    foreach ($hook in $hooks) {
        if ($hook.active) {
            $changed += $hook
            Invoke-RestMethod -Method Patch -Uri "$endpoint/$($hook.id)" -Headers $headers -ContentType 'application/json' -Body '{"active":false}' | Out-Null
        }
    }
    git push --atomic origin "$($data.stage.commit):refs/heads/stage" "$($data.prod.commit):refs/heads/prod" 'HEAD:refs/heads/codex/support-center'
    if ($LASTEXITCODE -ne 0) { throw 'Atomic branch push rejected; no force retry' }
    git update-ref refs/heads/stage $data.stage.commit $data.stage.previous
    if ($LASTEXITCODE -ne 0) { throw 'Local Stage ref changed concurrently' }
    git update-ref refs/heads/prod $data.prod.commit $data.prod.previous
    if ($LASTEXITCODE -ne 0) { throw 'Local PROD ref changed concurrently' }
} finally {
    $restoreFailures = @()
    foreach ($hook in $changed) {
        try {
            Invoke-RestMethod -Method Patch -Uri "$endpoint/$($hook.id)" -Headers $headers -ContentType 'application/json' -Body '{"active":true}' | Out-Null
        } catch { $restoreFailures += $hook.id }
    }
    if ($restoreFailures.Count -ne 0) { throw ('Verify webhook restoration: ' + ($restoreFailures -join ',')) }
}
$after = Invoke-RestMethod -Uri $endpoint -Headers $headers
$after = @($after)
foreach ($hook in $hooks) {
    $current = @($after | Where-Object { $_.id -eq $hook.id })
    if ($current.Count -ne 1 -or $current[0].active -ne $hook.active) { throw 'Verify webhook restoration manually' }
}
Write-Output 'Stage/PROD Git refs updated without replaying deployment; both push hooks restored.'
