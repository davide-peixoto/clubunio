<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account,Tenant};
use Illuminate\Support\Facades\{Crypt,DB,Mail,Validator};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PlatformTenantSmtp
{
    public const SMTP = 'smtp';
    public const MICROSOFT365 = 'microsoft365';
    public const MAILER_NAME = 'clubunio_tenant_transport';

    public function ready(): bool { return DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.platform_tenant_smtp'); }

    public function metadata(int $tenant): array
    {
        $row=$this->row($tenant);
        $config = $row ? $this->decrypt($row) : [];
        return [
            'revision' => (int) ($row->revision ?? 0), 'enabled' => (bool) ($row->enabled ?? false),
            'provider' => $config['provider'] ?? self::SMTP,
            'host' => $config['host'] ?? '', 'port' => $config['port'] ?? 587,
            'username' => $config['username'] ?? '', 'from_address' => $config['from_address'] ?? '',
            'directory_id' => $config['directory_id'] ?? '', 'client_id' => $config['client_id'] ?? '',
            'expires_at' => $config['expires_at'] ?? null,
            'has_password' => !empty($config['password']),
            'legacy_microsoft' => self::isMicrosoftHost($config['host'] ?? ''),
        ];
    }

    public function canManageClub(?Account $actor, ?Tenant $tenant): bool
    {
        return $actor !== null && $tenant !== null && !$actor->api_only && !app(OwnerSupport::class)->active()
            && app(AccountAdministrationService::class)->allowed($actor, $tenant);
    }

    public function save(Account $actor, int $tenant, array $input, #[\SensitiveParameter] ?string $password): void
    {
        $this->persist($actor, $tenant, $input, $password, platform: true);
    }

    public function saveForClub(Account $actor, Tenant $tenant, array $input, #[\SensitiveParameter] ?string $password, ?string $expiresAt = null): void
    {
        abort_unless($this->canManageClub($actor, $tenant), 403);
        $this->persist($actor, $tenant->id, $input, $password, platform: false, expiresAt: $expiresAt);
    }

    private function persist(Account $actor, int $tenant, array $input, #[\SensitiveParameter] ?string $password, bool $platform, ?string $expiresAt = null): void
    {
        if ($platform) app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless($this->ready(),503);
        $input['provider'] ??= self::SMTP;
        if (isset($input['host']) && is_string($input['host'])) $input['host'] = strtolower(trim($input['host']));
        $data=Validator::make($input,[
            'revision'=>'required|integer|min:0','enabled'=>'required|boolean',
            'provider' => ['required', Rule::in([self::SMTP, self::MICROSOFT365])],
            'host'=>['exclude_unless:provider,smtp','required','string','max:253','regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D'],
            'port'=>'exclude_unless:provider,smtp|required|integer|in:465,587',
            'username'=>'exclude_unless:provider,smtp|required|string|max:254',
            'directory_id'=>'exclude_unless:provider,microsoft365|required|uuid',
            'client_id'=>'exclude_unless:provider,microsoft365|required|uuid',
            'from_address'=>'required|email:rfc|max:254','reason'=>'required|string|min:10|max:500',
        ],['*'=>trans('platform_smtp.invalid')])->validate();
        if ($password!==null && strlen($password)>1024) throw ValidationException::withMessages(['password'=>trans('platform_smtp.invalid')]);
        if ($data['enabled'] && self::isMicrosoftHost($data['host'] ?? '')) {
            throw ValidationException::withMessages(['host' => trans('platform_smtp.microsoft_required')]);
        }
        $config = $data['provider'] === self::SMTP
            ? ['provider' => self::SMTP, 'host' => $data['host'], 'port' => (int) $data['port'], 'username' => $data['username']]
            : ['provider' => self::MICROSOFT365, 'directory_id' => strtolower($data['directory_id']),
                'client_id' => strtolower($data['client_id']), 'from_address' => $data['from_address']];
        $db=DB::connection('clubunio');
        $db->transaction(function () use ($db,$actor,$tenant,$data,$password,$platform,$config,$expiresAt) {
            if ($platform) app(PlatformAdministrationService::class)->authorize($actor,true);
            $club = Tenant::whereKey($tenant)->lockForUpdate()->firstOrFail();
            if (!$platform) $this->authorizeClubWrite($actor, $club);
            $row=$db->table('clubora.platform_tenant_smtp')->where('tenant_id',$tenant)->lockForUpdate()->first();
            abort_unless((int)($row->revision??0)===(int)$data['revision'],409,trans('platform_smtp.stale'));
            $previous = $row ? $this->decrypt($row) + ['provider' => self::SMTP] : [];
            $unchangedLogin = array_diff_assoc($config, $previous) === [];
            $secret = $password !== null && $password !== '' ? $password : ($unchangedLogin ? ($previous['password'] ?? null) : null);
            if (!$secret) throw ValidationException::withMessages(['password'=>trans('platform_smtp.password_required')]);
            $config += ['from_address' => $data['from_address'], 'password' => $secret];
            if ($data['provider'] === self::MICROSOFT365) {
                $config['expires_at'] = $expiresAt ?? (($password === null || $password === '') ? ($previous['expires_at'] ?? null) : null);
            }
            $db->table('clubora.platform_tenant_smtp')->updateOrInsert(['tenant_id'=>$tenant],['revision'=>(int)$data['revision']+1,
                'enabled'=>(bool)$data['enabled'],'encrypted_config'=>Crypt::encryptString(json_encode($config,JSON_THROW_ON_ERROR)),
                'actor_id'=>$actor->id,'updated_at'=>now()]);
            $db->table('clubora.platform_changes')->insert(['tenant_id'=>$tenant,'actor_id'=>$actor->id,'action'=>'tenant.smtp',
                'details'=>json_encode(['revision'=>(int)$data['revision']+1,'enabled'=>(bool)$data['enabled'],
                    'provider'=>$data['provider'],'reason'=>$data['reason']],JSON_THROW_ON_ERROR)]);
        });
    }

    private function authorizeClubWrite(Account $actor, Tenant $tenant): void
    {
        $db = DB::connection('clubunio');
        abort_unless($this->canManageClub($actor, $tenant)
            && Account::whereKey($actor->id)->where('active', true)->where('api_only', false)->sharedLock()->first()
            && $db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)
                ->where('role', 'admin')->sharedLock()->first(), 403);
    }

    private static function isMicrosoftHost(string $host): bool
    {
        return preg_match('/(?:^|\.)(?:office365\.com|office365\.us|office365\.cn|outlook\.com|outlook\.office\.com|partner\.outlook\.cn|microsoftonline\.com|mail\.protection\.outlook\.com)$/iD', rtrim($host, '.')) === 1;
    }

    public function configured(int $tenant): bool { return (bool)$this->row($tenant)?->enabled; }

    public function fromAddress(int $tenant): string
    {
        $row=$this->row($tenant);
        return $row && $row->enabled ? $this->decrypt($row)['from_address'] : (string)config('clubunio-integrations.from');
    }

    /** Resolve once, reject every non-public answer, and connect to that exact IP. */
    public function publicTarget(string $host): string
    {
        $addresses=app(PlatformSmtpDns::class)->addresses($host);
        if (!$addresses) throw new \RuntimeException('SMTP_TARGET_UNAVAILABLE');
        foreach ($addresses as $ip) {
            // Reject IPv4-mapped IPv6 and non-global/reserved addresses as well.
            if (str_contains($ip,':') && (str_starts_with(strtolower($ip),'::ffff:') || !preg_match('/^[23][0-9a-f]{3}:/i',$ip))) throw new \RuntimeException('SMTP_TARGET_REJECTED');
            if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) throw new \RuntimeException('SMTP_TARGET_REJECTED');
            if (\Symfony\Component\HttpFoundation\IpUtils::checkIp($ip,['0.0.0.0/8','10.0.0.0/8','100.64.0.0/10','127.0.0.0/8','169.254.0.0/16',
                '172.16.0.0/12','192.0.0.0/24','192.0.2.0/24','192.168.0.0/16','198.18.0.0/15','198.51.100.0/24','203.0.113.0/24','224.0.0.0/4','240.0.0.0/4',
                '2001:db8::/32','2001::/32','2002::/16'])) throw new \RuntimeException('SMTP_TARGET_REJECTED');
        }
        return $addresses[0];
    }

    public function mailer(int $tenant): \Illuminate\Contracts\Mail\Mailer
    {
        // Honour Laravel's mail fake: building a transport must never bypass it.
        if (Mail::getFacadeRoot() instanceof \Illuminate\Support\Testing\Fakes\MailFake) return Mail::mailer('clubunio_test');
        $row=$this->row($tenant);
        if (!$row || !$row->enabled) return Mail::mailer('clubunio_test');
        $config=$this->decrypt($row);
        if (($config['provider'] ?? self::SMTP) === self::MICROSOFT365) {
            $mailer = Mail::build(['name' => self::MAILER_NAME, 'transport' => 'array']);
            $mailer->setSymfonyTransport(new Microsoft365MailTransport(
                $config['directory_id'], $config['client_id'], $config['password'], $config['from_address'],
            ));
            return $mailer;
        }
        if (self::isMicrosoftHost($config['host'])) throw new \RuntimeException('SMTP_MICROSOFT365_REQUIRES_GRAPH');
        $ip=$this->publicTarget($config['host']);
        $mailer=Mail::build(['name'=>self::MAILER_NAME,'transport'=>'smtp','host'=>$ip,'port'=>$config['port'],
            'scheme'=>$config['port']===465?'smtps':'smtp','username'=>$config['username'],'password'=>$config['password'],'timeout'=>10]);
        $transport=$mailer->getSymfonyTransport();
        $transport->setRequireTls(true);
        $transport->getStream()->setStreamOptions(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false,
            'peer_name'=>$config['host'],'SNI_enabled'=>true,'SNI_server_name'=>$config['host']]]);
        return $mailer;
    }

    private function row(int $tenant): ?object
    {
        return $this->ready() ? DB::connection('clubunio')->table('clubora.platform_tenant_smtp')->where('tenant_id',$tenant)->first() : null;
    }

    private function decrypt(object $row): array
    {
        return json_decode(Crypt::decryptString($row->encrypted_config),true,512,JSON_THROW_ON_ERROR);
    }
}
