#Requires -Version 7.4
[CmdletBinding()]
param(
    [guid] $TenantId,
    [string] $ExchangeAdmin,
    [string] $Sender,
    [ValidateRange(1, 24)] [int] $SecretMonths = 24,
    [switch] $InstallDependencies,
    [switch] $Rotate
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$setup = $null # CLUBUNIO_GUIDED_SETUP
if ($setup) {
    $Sender = $setup.sender
    $InstallDependencies = $true
    $Rotate = [bool] $setup.rotate
    if ($setup.directory_id) { $TenantId = [guid] $setup.directory_id }
    $SecretMonths = $setup.secret_months
}
if (-not $Sender) { $Sender = Read-Host 'Sender email address' }
if ($env:OS -ne 'Windows_NT') {
    throw 'Windows is required to protect the handoff with Windows DPAPI.'
}
foreach ($address in @($ExchangeAdmin, $Sender) | Where-Object { $_ }) {
    if ([System.Net.Mail.MailAddress]::new($address).Address -ne $address) {
        throw 'Provide the bare admin sign-in name and sender email address.'
    }
}
$moduleVersions = [ordered] @{
    'Microsoft.Graph.Authentication' = '2.42.0'
    'Microsoft.Graph.Applications' = '2.42.0'
    'ExchangeOnlineManagement' = '3.11.1'
}
foreach ($module in $moduleVersions.Keys) {
    $version = $moduleVersions[$module]
    if (-not (Get-Module -ListAvailable -Name $module | Where-Object Version -eq ([version] $version))) {
        if (-not $InstallDependencies) {
            throw "Missing PowerShell module $module $version. Run again with -InstallDependencies."
        }
        Install-Module -Name $module -RequiredVersion $version -Scope CurrentUser -Repository PSGallery -Force -AllowClobber
    }
    Import-Module $module -RequiredVersion $version
}
if ((Get-MgContext) -or @(Get-ConnectionInformation).Count -gt 0) {
    throw 'Run this script in a fresh PowerShell process.'
}

$connectedToGraph = $false
$connectedToExchange = $false
try {
    $login = @{ Scopes = 'Application.ReadWrite.All'; ContextScope = 'Process'; NoWelcome = $true }
    if ($TenantId -and $TenantId -ne [guid]::Empty) { $login.TenantId = $TenantId.Guid }
    Connect-MgGraph @login | Out-Null
    $connectedToGraph = $true
    $graph = Get-MgContext
    if (-not $TenantId -or $TenantId -eq [guid]::Empty) { $TenantId = [guid] $graph.TenantId }
    if (-not $ExchangeAdmin) { $ExchangeAdmin = $graph.Account }
    Connect-ExchangeOnline -UserPrincipalName $ExchangeAdmin -ShowBanner:$false | Out-Null
    $connectedToExchange = $true
    $exchangeConnections = @(Get-ConnectionInformation)
    if ($graph.TenantId -ne $TenantId.Guid -or $exchangeConnections.Count -ne 1 -or
        $exchangeConnections[0].TenantID -ne $TenantId.Guid) {
        throw 'Graph and Exchange Online must both be signed into the specified tenant.'
    }

    $mailbox = Get-EXOMailbox -PrimarySmtpAddress $Sender -Properties UserPrincipalName,ExternalDirectoryObjectId
    if (-not $mailbox -or $mailbox.PrimarySmtpAddress.ToString() -ne $Sender -or $mailbox.UserPrincipalName -ne $Sender) {
        throw 'The sender must be both the primary address and the Entra sign-in name of an Exchange Online mailbox.'
    }
    $mailboxId = ([guid] $mailbox.ExternalDirectoryObjectId).Guid
    $handoffDirectory = Join-Path ([Environment]::GetFolderPath('LocalApplicationData')) 'ClubUnio\Graph'
    [IO.Directory]::CreateDirectory($handoffDirectory) | Out-Null
    $handoffName = "$($TenantId.Guid)-$mailboxId"
    if ($Rotate) { $handoffName += "-rotation-$([guid]::NewGuid().Guid)" }
    $handoff = Join-Path $handoffDirectory "$handoffName.json"
    if (-not $setup -and (Test-Path -LiteralPath $handoff)) {
        throw "The protected handoff already exists at $handoff. Reuse it for the pending cutover."
    }

    $name = "ClubUnio Mail $mailboxId"
    $tag = "ClubUnio-Mailbox-$mailboxId"
    $applicationFields = 'Id','AppId','SignInAudience','Tags','RequiredResourceAccess'
    $applications = @(Get-MgApplication -Filter "displayName eq '$name'" -All -Property $applicationFields)
    if ($applications.Count -gt 1) {
        throw "Multiple Entra apps match $name."
    }
    if ($applications.Count -eq 1) {
        $app = $applications[0]
        if ($app.Tags -notcontains $tag -or $app.SignInAudience -ne 'AzureADMyOrg' -or $app.RequiredResourceAccess) {
            throw 'The existing Entra app does not match the dedicated, single-tenant ClubUnio mail registration.'
        }
    } elseif ($Rotate) {
        throw 'Rotation requires an existing ClubUnio mail application.'
    } else {
        $app = New-MgApplication -DisplayName $name -SignInAudience 'AzureADMyOrg' -Tags @($tag)
    }
    if ($setup.client_id -and $app.AppId -ne $setup.client_id) {
        throw 'The Microsoft application differs from the ClubUnio profile being rotated.'
    }
    $principal = Get-MgServicePrincipal -Filter "appId eq '$($app.AppId)'"
    if (-not $principal) {
        $principal = New-MgServicePrincipal -AppId $app.AppId
    }
    if (Get-MgServicePrincipalAppRoleAssignment -ServicePrincipalId $principal.Id -All) {
        throw 'The Entra app already has application permission grants. Review them before using this app.'
    }

    if (-not (Get-ServicePrincipal | Where-Object AppId -eq $app.AppId)) {
        if ($Rotate) { throw 'Rotation requires the existing Exchange service principal.' }
        New-ServicePrincipal -AppId $app.AppId -ObjectId $principal.Id -DisplayName $name | Out-Null
    }
    $scopeName = "ClubUnio-$mailboxId"
    $filter = "ExternalDirectoryObjectId -eq '$mailboxId'"
    $scope = Get-ManagementScope | Where-Object Name -eq $scopeName
    if ($scope) {
        $expected = $filter -replace '[()\s]', ''
        if ($scope.Exclusive -or $scope.RecipientRoot -or ($scope.RecipientFilter -replace '[()\s]', '') -ne $expected) {
            throw 'The existing Exchange management scope has a different definition.'
        }
    } else {
        if ($Rotate) { throw 'Rotation requires the existing Exchange management scope.' }
        $scope = New-ManagementScope -Name $scopeName -RecipientRestrictionFilter $filter
    }
    $scopedRecipients = @(Get-Recipient -Filter $scope.RecipientFilter -ResultSize 2)
    if ($scopedRecipients.Count -ne 1 -or $scopedRecipients[0].ExternalDirectoryObjectId -ne $mailboxId) {
        throw 'The Exchange scope does not match exactly the selected mailbox.'
    }
    $role = 'Application Mail.Send'
    $permissions = @(Test-ServicePrincipalAuthorization -Identity $principal.Id -Resource $Sender)
    if ($permissions.Count -eq 0) {
        if ($Rotate) { throw 'Rotation requires the existing Exchange role assignment.' }
        New-ManagementRoleAssignment -Name $scopeName -Role $role -App $principal.Id -CustomResourceScope $scopeName | Out-Null
        $permissions = @(Test-ServicePrincipalAuthorization -Identity $principal.Id -Resource $Sender)
    }
    if ($permissions.Count -ne 1 -or $permissions[0].RoleName -ne $role -or
        $permissions[0].AllowedResourceScope -ne $scopeName -or [string] $permissions[0].InScope -ne 'True') {
        throw 'Exchange did not confirm exactly one scoped Application Mail.Send assignment. Review the assignment or retry after propagation.'
    }

    $expires = [DateTimeOffset]::UtcNow.AddMonths($SecretMonths)
    $password = Add-MgApplicationPassword -ApplicationId $app.Id -PasswordCredential @{
        DisplayName = 'ClubUnio mail transport'
        EndDateTime = $expires
    }
    $temporary = Join-Path $handoffDirectory ([guid]::NewGuid().Guid + '.tmp')
    $protected = $null
    $delivered = $false
    try {
        if ($setup) {
            $credentials = @{
                directory_id = $TenantId.Guid
                client_id = $app.AppId
                password = $password.SecretText
                expires_at = $expires.ToString('yyyy-MM-ddTHH:mm:sszzz')
            } | ConvertTo-Json -Compress
            try {
                $receipt = Invoke-RestMethod -Method Post -Uri $setup.callback -ContentType 'application/json' -Headers @{
                    Authorization = "Bearer $($setup.token)"
                    Accept = 'application/json'
                } -Body $credentials -MaximumRedirection 0 -TimeoutSec 30
                if ($receipt.saved -ne $true) { throw 'ClubUnio returned an unexpected response.' }
                $delivered = $true
            } catch {
                # The server may have saved the secret even if the response was lost.
                Write-Warning 'ClubUnio did not confirm the handoff. A DPAPI-protected local copy will be saved.'
                $handoff = Join-Path $handoffDirectory "$handoffName-$([guid]::NewGuid().Guid).json"
            }
            $credentials = $null
        }
        if ($delivered) {
            Write-Host "Credentials saved in ClubUnio for $Sender."
            return
        }
        $protected = ConvertTo-SecureString -String $password.SecretText -AsPlainText -Force
        $payload = [ordered] @{
            version = 1
            provider = 'microsoft365'
            directory_id = $TenantId.Guid
            client_id = $app.AppId
            from_address = $mailbox.PrimarySmtpAddress.ToString()
            secret_key_id = $password.KeyId
            expires_at = $expires.ToString('o')
            secret_dpapi = ConvertFrom-SecureString -SecureString $protected
        }
        [IO.File]::WriteAllText($temporary, ($payload | ConvertTo-Json))
        [IO.File]::Move($temporary, $handoff)
    } catch {
        if (-not $setup) { Remove-MgApplicationPassword -ApplicationId $app.Id -KeyId $password.KeyId }
        throw
    } finally {
        if ($protected) { $protected.Dispose() }
        if (Test-Path -LiteralPath $temporary) { Remove-Item -LiteralPath $temporary }
        $password = $null
    }

    Write-Host "Provisioned Microsoft 365 mail for $Sender."
    Write-Host "Protected handoff: $handoff"
    Write-Host "Secret expires: $($expires.ToString('yyyy-MM-dd'))"
} finally {
    if ($connectedToExchange) { Disconnect-ExchangeOnline -Confirm:$false -ErrorAction SilentlyContinue }
    if ($connectedToGraph) { Disconnect-MgGraph -ErrorAction SilentlyContinue | Out-Null }
}
