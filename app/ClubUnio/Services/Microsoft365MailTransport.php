<?php

namespace App\ClubUnio\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\MailboxListHeader;

final class Microsoft365MailTransport extends AbstractTransport
{
    private ?string $token = null;
    private int $refreshAt = 0;

    public function __construct(
        private readonly string $directoryId,
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $secret,
        private readonly string $sender,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'microsoft365';
    }

    public function verifyCredentials(): void
    {
        try {
            $this->accessToken();
        } catch (ConnectionException) {
            throw new TransportException(trans('platform_smtp.graph_connection_failed'));
        }
    }

    protected function doSend(SentMessage $message): void
    {
        $mime = $this->mime($message);
        try {
            $response = Http::withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(20)
                ->withToken($this->accessToken())->withBody(base64_encode($mime), 'text/plain')
                ->post('https://graph.microsoft.com/v1.0/users/'.rawurlencode($this->sender).'/sendMail');
        } catch (ConnectionException) {
            throw new TransportException(trans('platform_smtp.graph_connection_failed'));
        }
        if ($response->status() === 401) $this->token = null;
        if ($response->status() !== 202) throw new TransportException(trans('platform_smtp.graph_send_failed'));
    }

    private function accessToken(): string
    {
        if ($this->token !== null && time() < $this->refreshAt) return $this->token;
        $response = Http::withOptions(['allow_redirects' => false])->asForm()->connectTimeout(5)->timeout(12)
            ->post('https://login.microsoftonline.com/'.rawurlencode($this->directoryId).'/oauth2/v2.0/token', [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->secret,
                'scope' => 'https://graph.microsoft.com/.default',
            ]);
        $token = $response->json('access_token');
        $lifetime = filter_var($response->json('expires_in'), FILTER_VALIDATE_INT);
        if (!$response->ok() || !is_string($token) || $token === '' || $lifetime === false || $lifetime < 1) {
            throw new TransportException(trans('platform_smtp.graph_token_failed'));
        }
        $this->refreshAt = time() + max(0, $lifetime - 60);
        return $this->token = $token;
    }

    private function mime(SentMessage $message): string
    {
        $email = $message->getOriginalMessage();
        $mailbox = mb_strtolower($this->sender);
        $address = static fn (Address $value): string => mb_strtolower($value->getAddress());
        if (!$email instanceof Email || array_map($address, $email->getFrom()) !== [$mailbox]
            || ($email->getSender() && $address($email->getSender()) !== $mailbox)
            || $address($message->getEnvelope()->getSender()) !== $mailbox
            || array_filter($email->getHeaders()->getNames(), fn ($name) => str_starts_with(strtolower($name), 'resent-'))) {
            throw new TransportException(trans('platform_smtp.graph_sender_invalid'));
        }
        $envelope = [];
        foreach ($message->getEnvelope()->getRecipients() as $recipient) $envelope[$address($recipient)] = $recipient;
        $visible = array_map($address, [...$email->getTo(), ...$email->getCc()]);
        if (array_diff($visible, array_keys($envelope))) {
            throw new TransportException(trans('platform_smtp.graph_recipients_invalid'));
        }
        // Symfony removes Bcc during MIME serialization. Graph takes its recipients from the MIME headers.
        $blind = array_values(array_diff_key($envelope, array_fill_keys($visible, true)));
        $mime = $message->toString();
        if ($blind) $mime = (new MailboxListHeader('Bcc', $blind))->toString()."\r\n".$mime;
        return $mime;
    }
}
