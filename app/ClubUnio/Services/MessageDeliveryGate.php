<?php

namespace App\ClubUnio\Services;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Carbon;

/** Prelaunch transport interlock, independent of per-feature delivery switches. */
final class MessageDeliveryGate
{
    public function allowed(): bool
    {
        if (config('clubunio-message-delivery.enabled', false) !== true) return false;
        $notBefore = config('clubunio-message-delivery.not_before', '2026-12-10T00:00:00+01:00');
        if (! is_string($notBefore) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $notBefore)) return false;
        try {
            return now()->greaterThanOrEqualTo(Carbon::parse($notBefore));
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertAllowed(): void
    {
        abort_unless($this->allowed(), 423, trans('message_delivery.held'));
    }

    public function handle(MessageSending $event): ?bool
    {
        if (! $this->allowed()) {
            $mailer = $event->data['mailer'] ?? '';
            // Offline array/log transports may render messages, never SMTP or unknown dynamic transports.
            $transport = is_string($mailer) ? config('mail.mailers.'.$mailer.'.transport') : null;
            if (! in_array($transport, ['array', 'log'], true)) return false;
        }
        return app(TestMailGuard::class)->handle($event);
    }

    public function handleNotification(NotificationSending $event): ?bool
    {
        return $event->channel === 'database' || $this->allowed() ? null : false;
    }
}
