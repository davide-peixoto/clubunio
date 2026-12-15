<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{Microsoft365MailTransport, PlatformTenantSmtp};
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class ClubMicrosoft365MailSetup
{
    public function download(Request $request, Tenant $tenant, PlatformTenantSmtp $smtp)
    {
        $actor = $request->user('clubunio');
        abort_unless($smtp->canManageClub($actor, $tenant), 403);
        abort_unless($smtp->ready(), 503);
        $profile = $smtp->metadata($tenant->id);
        $rotate = $profile['provider'] === PlatformTenantSmtp::MICROSOFT365;
        abort_if($profile['enabled'] && !$rotate, 409, trans('platform_smtp.setup_smtp_active'));
        $fields = $request->validate([
            'sender' => 'required|email:rfc|max:254',
            'secret_months' => 'required|integer|between:1,24',
        ]);
        abort_if($rotate && strcasecmp($fields['sender'], $profile['from_address']) !== 0, 409,
            trans('platform_smtp.setup_sender_mismatch'));

        $origin = rtrim((string) config('app.url'), '/');
        abort_unless(parse_url($origin, PHP_URL_SCHEME) === 'https' && parse_url($origin, PHP_URL_HOST), 503);
        $claims = [
            'purpose' => 'clubunio-m365-mail-setup',
            'tenant' => (int) $tenant->id, 'actor' => (int) $actor->id, 'revision' => $profile['revision'],
            'sender' => $rotate ? $profile['from_address'] : $fields['sender'],
            'directory_id' => $profile['directory_id'], 'client_id' => $profile['client_id'],
            'enabled' => $profile['enabled'], 'expires' => now()->addMinutes(30)->getTimestamp(),
        ];
        $configuration = base64_encode(json_encode([
            'sender' => $claims['sender'], 'directory_id' => $claims['directory_id'],
            'client_id' => $claims['client_id'], 'rotate' => $rotate, 'secret_months' => (int) $fields['secret_months'],
            'callback' => $origin.route('clubunio.smtp.graph-handoff', absolute: false),
            'token' => Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR)),
        ], JSON_THROW_ON_ERROR));
        $template = file_get_contents(base_path('tools/Set-ClubUnioMicrosoft365Mail.ps1'));
        abort_unless($template !== false, 503);
        $script = str_replace(
            '$setup = $null # CLUBUNIO_GUIDED_SETUP',
            "\$setup = [Text.Encoding]::UTF8.GetString([Convert]::FromBase64String('$configuration')) | ConvertFrom-Json",
            $template,
            $replacements,
        );
        abort_unless($replacements === 1, 503);

        return response($script, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="ClubUnio-Microsoft365.ps1"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function handoff(Request $request, PlatformTenantSmtp $smtp)
    {
        abort_unless($request->isJson(), 415);
        $password = $request->json('password');
        $request->json()->remove('password');
        $request->query->remove('password');
        abort_unless(is_string($password) && $password !== '' && strlen($password) <= 1024, 422);
        $token = $request->bearerToken();
        abort_unless(is_string($token) && strlen($token) <= 4096, 403);
        try {
            $claims = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            abort(403);
        }
        abort_unless(($claims['purpose'] ?? null) === 'clubunio-m365-mail-setup'
            && $claims['expires'] >= now()->getTimestamp(), 403);
        $tenant = Tenant::findOrFail($claims['tenant']);
        $actor = Account::find($claims['actor']);
        abort_unless($smtp->canManageClub($actor, $tenant), 403);
        abort_unless($smtp->ready(), 503);
        abort_unless($smtp->metadata($tenant->id)['revision'] === $claims['revision'], 409,
            trans('platform_smtp.stale'));
        $fields = $request->validate([
            'directory_id' => 'required|uuid',
            'client_id' => 'required|uuid',
            'expires_at' => 'required|date_format:Y-m-d\TH:i:sP|after:now',
        ]);
        if ($claims['client_id'] !== '') {
            abort_unless(strcasecmp($fields['directory_id'], $claims['directory_id']) === 0
                && strcasecmp($fields['client_id'], $claims['client_id']) === 0, 409);
        }
        try {
            (new Microsoft365MailTransport($fields['directory_id'], $fields['client_id'], $password, $claims['sender']))
                ->verifyCredentials();
        } catch (TransportExceptionInterface) {
            abort(422, trans('platform_smtp.graph_token_failed'));
        }
        $smtp->saveForClub($actor, $tenant, [
            'revision' => $claims['revision'], 'provider' => PlatformTenantSmtp::MICROSOFT365,
            'enabled' => $claims['enabled'], 'from_address' => $claims['sender'],
            'directory_id' => $fields['directory_id'], 'client_id' => $fields['client_id'],
            'reason' => 'Microsoft 365 guided setup',
        ], $password, $fields['expires_at']);

        return response()->json(['saved' => true])->header('Cache-Control', 'no-store');
    }
}
