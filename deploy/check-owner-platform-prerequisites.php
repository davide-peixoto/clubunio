<?php
if (PHP_SAPI !== 'cli' || !isset($argv[1])) exit(2);
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo json_encode(['database'=>config('database.connections.clubunio.database'),
    'platform_oidc_enabled'=>(bool)config('clubunio-platform-oidc.enabled'),
    'platform_legacy_allowed'=>(bool)config('clubunio-platform-oidc.legacy_allowed'),
    'platform_mfa_acr_configured'=>is_string(config('clubunio-platform-oidc.mfa_acr')),
    'club_mfa_acr_configured'=>is_string(config('clubunio-verein-oidc.mobile_mfa_acr')),
    'web_assurance_class'=>class_exists(\App\ClubUnio\Services\KeycloakWebAssurance::class),
    'logout_state_class'=>class_exists(\App\ClubUnio\Services\KeycloakLogoutState::class),
    'role_mfa_class'=>class_exists(\App\ClubUnio\Services\RoleMfaPolicy::class),
    'runtime_role'=>\Illuminate\Support\Facades\DB::connection('clubunio')->selectOne('SELECT current_user AS role')->role,
],JSON_THROW_ON_ERROR)."\n";
