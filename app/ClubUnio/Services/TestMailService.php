<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\MessageTemplate;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TestMailService
{
    public function sendPreview(Account $actor, Tenant $tenant, int $templateId, string $requestId): string
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'templates', 'send');
        Validator::make(['request_id' => $requestId], ['request_id' => ['required', 'uuid']])->validate();
        $smtp = app(PlatformTenantSmtp::class);
        if (! config('clubunio-integrations.test_mail_enabled') || (!$smtp->configured($tenant->id) && ! config('clubunio-integrations.smtp.host')) || ! filter_var($smtp->fromAddress($tenant->id), FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['request_id' => __('Der Testversand ist noch nicht konfiguriert.')]);
        }
        $db = DB::connection('clubunio');
        $attempt = $db->transaction(function () use ($db, $actor, $tenant, $templateId, $requestId) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'templates', 'send');
            $template = MessageTemplate::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereKey($templateId)->firstOrFail();
            if ($template->channel !== 'email' || ! $template->active) {
                throw ValidationException::withMessages(['request_id' => __('Nur aktive E-Mail-Vorlagen können getestet werden.')]);
            }
            $previous = $db->table('clubora.test_mail_attempts')->where('tenant_id', $tenant->id)->where('request_id', $requestId)->first();
            if ($previous) {
                abort_unless((int) $previous->actor_id === (int) $actor->id && (int) $previous->template_id === $templateId, 409);

                return ['existing' => $previous->status];
            }
            if ($db->table('clubora.test_mail_attempts')->where('tenant_id', $tenant->id)->where('actor_id', $actor->id)->where('created_at', '>=', now()->subMinute())->count() >= 5) {
                throw ValidationException::withMessages(['request_id' => __('Maximal fünf Testmails pro Minute. Bitte kurz warten.')]);
            }
            $message = app(MessageTemplateService::class)->preview($template->event_key, $template->title, $template->body, MessageEventCatalog::samples($template->locale));
            $message['locale'] = explode('-', $template->locale)[0];
            $id = $db->table('clubora.test_mail_attempts')->insertGetId(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'template_id' => $template->id, 'revision' => $template->revision, 'request_id' => $requestId,
                'recipient' => TestMailGuard::RECIPIENT, 'status' => 'sending', 'created_at' => now()]);

            return compact('id', 'message');
        });
        if (isset($attempt['existing'])) {
            return $attempt['existing'];
        }
        $status = 'failed';
        try {
            $body = __('Testnachricht aus ClubUnio mit Beispieldaten.', [], $attempt['message']['locale'])."\n\n".$attempt['message']['body'];
            $url = rtrim(config('app.url'), '/').'/message-templates';
            $html = app(ClubUnioMailTheme::class)->render($tenant, $attempt['message']['title'], $body, $url,
                trans('mail_theme.open', [], $attempt['message']['locale']), $attempt['message']['locale']);
            $mailSettings = app(TenantMailSettings::class);
            $fromAddress = $mailSettings->fromAddress($tenant->id);
            $sent = $mailSettings->mailer($tenant->id)->send(['raw' => $body."\n\n".$url], [
                'clubunio_reply_to_tenant_id' => (int) $tenant->id,
            ], function ($mail) use ($attempt, $html, $fromAddress) {
                $mail->to(TestMailGuard::RECIPIENT)->from($fromAddress, 'ClubUnio Test')->subject($attempt['message']['title']);
                $mail->getSymfonyMessage()->html($html);
            });
            $status = $sent ? 'accepted' : 'failed';
        } catch (\Throwable) {
            // Provider responses can contain credentials or recipients. Store a fixed code only.
        }
        $db->table('clubora.test_mail_attempts')->where('id', $attempt['id'])->where('tenant_id', $tenant->id)
            ->update(['status' => $status, 'error_code' => $status === 'failed' ? 'SMTP_SEND_FAILED' : null, 'finished_at' => now()]);

        return $status;
    }
}
