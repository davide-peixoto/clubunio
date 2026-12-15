<?php

namespace App\ClubUnio\Services;

use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class ErpNextInvoiceSmtpSink
{
    public const MAILER = 'clubunio_erpnext_smtp_sink';

    public const SENDER = 'clubunio-dev@example.invalid';

    public const RECIPIENT = 'erpnext-smtp-sink@example.invalid';

    public static function configured(): bool
    {
        return ErpNextInvoiceDeliveryTrial::enabled()
            && app()->environment(['local', 'testing', 'staging'])
            && config('clubunio-integrations.test_mail_enabled') === true
            && config('clubunio-erpnext.smtp_sink_enabled') === true
            && filter_var(config('clubunio-erpnext.smtp_sink_port'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1024, 'max_range' => 65535],
            ]) !== false;
    }

    public function assertAvailable(): void
    {
        abort_unless(self::configured(), 404);
        app(MessageDeliveryGate::class)->assertAllowed();
    }

    public function allows(Email $message): bool
    {
        if (! self::configured() || count($message->getTo()) !== 1
            || $message->getTo()[0]->getAddress() !== self::RECIPIENT || count($message->getFrom()) !== 1
            || $message->getFrom()[0]->getAddress() !== self::SENDER || $message->getSender()
            || $message->getCc() || $message->getBcc() || $message->getReplyTo()) {
            return false;
        }
        foreach (['Resent-To', 'Resent-Cc', 'Resent-Bcc', 'Resent-Sender', 'Resent-From', 'Return-Path'] as $header) {
            if ($message->getHeaders()->has($header)) {
                return false;
            }
        }

        return true;
    }

    public function send(Email $message): void
    {
        $this->assertAvailable();
        abort_if(app(MessageDeliveryGate::class)->handle(new MessageSending($message, ['mailer' => self::MAILER])) === false,
            409, trans('erpnext.errors.smtp_recipient'));

        $transport = new EsmtpTransport('127.0.0.1', (int) config('clubunio-erpnext.smtp_sink_port'), false);
        $transport->setAutoTls(false);
        $transport->getStream()->setTimeout(5);
        $envelope = new Envelope(new Address(self::SENDER), [new Address(self::RECIPIENT)]);
        abort_unless($transport->send($message, $envelope) !== null, 409, trans('erpnext.errors.smtp_uncertain'));
    }
}
