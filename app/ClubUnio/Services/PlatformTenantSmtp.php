<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account,Tenant};
use Illuminate\Support\Facades\{Crypt,DB,Mail,Validator};
use Illuminate\Validation\ValidationException;

final class PlatformTenantSmtp
{
    public function ready(): bool { return DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.platform_tenant_smtp'); }

    public function metadata(int $tenant): array
    {
        $row=$this->row($tenant);
        if (!$row) return ['revision'=>0,'enabled'=>false,'host'=>'','port'=>587,'username'=>'','from_address'=>'','has_password'=>false];
        $config=$this->decrypt($row);
        unset($config['password']);
        return [...$config,'revision'=>(int)$row->revision,'enabled'=>(bool)$row->enabled,'has_password'=>true];
    }

    public function save(Account $actor,int $tenant,array $input,?string $password): void
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless($this->ready(),503);
        $data=Validator::make($input,[
            'revision'=>'required|integer|min:0','enabled'=>'required|boolean',
            'host'=>['required','string','max:253','regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D'],
            'port'=>'required|integer|in:465,587','username'=>'required|string|max:254',
            'from_address'=>'required|email:rfc|max:254','reason'=>'required|string|min:10|max:500',
        ],['*'=>trans('platform_smtp.invalid')])->validate();
        if ($password!==null && strlen($password)>1024) throw ValidationException::withMessages(['password'=>trans('platform_smtp.invalid')]);
        $db=DB::connection('clubunio');
        $db->transaction(function () use ($db,$actor,$tenant,$data,$password) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            Tenant::whereKey($tenant)->lockForUpdate()->firstOrFail();
            $row=$db->table('clubora.platform_tenant_smtp')->where('tenant_id',$tenant)->lockForUpdate()->first();
            abort_unless((int)($row->revision??0)===(int)$data['revision'],409,trans('platform_smtp.stale'));
            $previous=$row ? $this->decrypt($row) : [];
            $secret=$password!==null && $password!=='' ? $password : ($previous['password'] ?? null);
            if (!$secret) throw ValidationException::withMessages(['password'=>trans('platform_smtp.password_required')]);
            $config=['host'=>$data['host'],'port'=>(int)$data['port'],'username'=>$data['username'],'from_address'=>$data['from_address'],'password'=>$secret];
            $db->table('clubora.platform_tenant_smtp')->updateOrInsert(['tenant_id'=>$tenant],['revision'=>(int)$data['revision']+1,
                'enabled'=>(bool)$data['enabled'],'encrypted_config'=>Crypt::encryptString(json_encode($config,JSON_THROW_ON_ERROR)),
                'actor_id'=>$actor->id,'updated_at'=>now()]);
            $db->table('clubora.platform_changes')->insert(['tenant_id'=>$tenant,'actor_id'=>$actor->id,'action'=>'tenant.smtp',
                'details'=>json_encode(['revision'=>(int)$data['revision']+1,'enabled'=>(bool)$data['enabled'],'reason'=>$data['reason']],JSON_THROW_ON_ERROR)]);
        });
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
        $ip=$this->publicTarget($config['host']);
        $mailer=Mail::build(['name'=>'clubunio_test','transport'=>'smtp','host'=>$ip,'port'=>$config['port'],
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
