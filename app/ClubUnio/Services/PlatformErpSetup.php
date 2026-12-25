<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{Crypt, DB, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PlatformErpSetup
{
    public const STEPS = ['club','source','year','bank','site','access','import','mail','review','activate'];
    public const GATES = [
        5 => ['ownership','company','template','tls','mail_muted'],
        6 => ['sso','roles','revocation','isolation'],
        7 => ['members','duplicates_checked'],
        8 => ['invoice','smtp_test'],
        9 => ['dashboard','transfers_clear','source_current'],
    ];
    private const TABLE = 'clubora.platform_erp_setup';

    public static function available(): bool
    {
        return app()->environment('testing') || (app()->environment('staging')
            && config('app.url') === 'https://stage.clubunio.com'
            && DB::connection('clubunio')->getDatabaseName() === 'clubunio_stage');
    }

    public static function status(Tenant $tenant): string
    {
        if ($tenant->accounting_provider === 'erpnext' || self::pilot($tenant)) return 'manage';
        return DB::connection('clubunio')->table(self::TABLE)->where('tenant_id',$tenant->id)->exists() ? 'resume' : 'start';
    }

    private static function pilot(Tenant $tenant): bool
    {
        return app()->environment('staging') && ($tenant->id == 253 || $tenant->slug === 'sv-sissach-erpnext-pilot');
    }

    public function read(Tenant $tenant): array
    {
        abort_unless(self::available(),404);
        $row = DB::connection('clubunio')->table(self::TABLE)->where('tenant_id',$tenant->id)->first();
        return [
            'step'=>(int)($row->step ?? 1), 'revision'=>(int)($row->revision ?? 0),
            'request'=>$row->request_id ?? null, 'provider'=>$row->provider ?? $tenant->accounting_provider,
            'managed'=>self::pilot($tenant) || $tenant->accounting_provider === 'erpnext',
            'data'=>$row ? json_decode(Crypt::decryptString($row->payload),true,512,JSON_THROW_ON_ERROR) : [],
            'evidence'=>json_decode($row->evidence ?? '{}',true,512,JSON_THROW_ON_ERROR),
            'site'=>$row->site ?? null,
        ];
    }

    private function reject(string $reason): never
    {
        throw ValidationException::withMessages(['setup'=>trans('erp_setup.'.$reason)]);
    }

    public function advance(Account $actor, int $id, array $input, bool $worker = false): void
    {
        abort_unless(self::available() && (!$worker || app()->runningInConsole()),403);
        $db = DB::connection('clubunio');
        $db->transaction(function () use ($db,$actor,$id,$input,$worker) {
            app(PlatformAdministrationService::class)->authorize($actor,true);
            $tenant = Tenant::whereKey($id)->lockForUpdate()->firstOrFail();
            ErpModuleLicense::require($id);
            $state = $this->read($tenant);
            $step = $state['step'];
            $data = $state['data'];
            $proof = $state['evidence'];
            $site = $state['site'];
            abort_if($state['managed'] || $step > 10,409);
            abort_unless((string)($input['revision'] ?? '') === (string)$state['revision']
                && ($input['provider'] ?? null) === $state['provider']
                && $tenant->accounting_provider === $state['provider'],409);
            $request = $state['request'] ?? (string) Str::uuid();
            $back = !$worker && ($input['action'] ?? '') === 'back';
            if (!$tenant->license_plan && $step >= 5) $this->reject('package');
            if ($back) {
                abort_unless(($step >= 2 && $step <= 4) || $step === 10,409);
                if ($step === 10) unset($proof['review']);
                $next = $step - 1;
            } elseif (isset(self::GATES[$step])) {
                abort_unless($worker && ($input['request'] ?? '') === $request
                    && ($input['step'] ?? null) === self::STEPS[$step-1]
                    && ($input['tenant'] ?? null) === $id,409);
                $required = self::GATES[$step];
                if ($step === 7 && $data['mode'] !== 'new') {
                    array_push($required,'chart','contacts','items','lines','payments','credits','preview');
                }
                if ($step === 8 && $data['bank'] !== 'later') $required[] = 'qr';
                if ($step === 9 && $data['bank'] === 'camt') $required[] = 'bank_file';
                if ($step === 9 && $data['mode'] !== 'new') {
                    array_push($required,'balances','open_items','migration_approved');
                    if (($input['difference_cents'] ?? null) !== 0) $this->reject('difference');
                }
                foreach ($required as $check) {
                    if (($input['checks'][$check] ?? null) !== true) $this->reject('missing');
                }
                abort_unless(is_string($input['site'] ?? null) && Str::isUuid($input['site'])
                    && (!$site || $site === $input['site']),409);
                $site = $input['site'];
                $connection = app(ErpNextConfiguration::class)->verifiedConnection($tenant);
                abort_unless(($input['company'] ?? null) === $connection['company']
                    && ($input['origin'] ?? null) === $connection['origin'],409);
                $binding = hash('sha256',json_encode([$connection['company'],$connection['origin'],$tenant->name]));
                abort_if(isset($proof['binding']) && $proof['binding'] !== $binding,409);
                $proof['binding'] = $binding;
                $proof[self::STEPS[$step-1]] = ['at'=>now()->timestamp,'checks'=>$required];
                $next = $step + 1;
            } elseif ($step === 10) {
                abort_if($worker,403);
                Validator::make($input,['confirm'=>'required|accepted'])->validate();
                if (($proof['review']['at'] ?? 0) < now()->subMinutes(30)->timestamp) {
                    $this->reject('expired');
                }
                $connection = app(ErpNextConfiguration::class)->verifiedConnection($tenant);
                abort_unless($proof['binding'] === hash('sha256',json_encode([$connection['company'],$connection['origin'],$tenant->name])),409);
                app(AccountingProvider::class)->choose($actor,$tenant,'erpnext',$state['provider']);
                $next = 11;
            } else {
                abort_if($worker,403);
                $rules = match ($step) {
                    1 => ['company_abbr'=>['required','regex:/^[A-Z]{2,5}$/D'],'language'=>'required|in:de,en',
                        'street'=>'required|string|max:70','house_number'=>'required|string|max:16',
                        'postal_code'=>['required','regex:/^[1-9][0-9]{3}$/D'],'city'=>'required|string|max:35'],
                    2 => ['mode'=>$state['provider']==='bexio' ? 'required|in:opening,annual' : 'required|in:new,opening,annual',
                        'cutoff'=>'exclude_if:mode,new|required|date_format:Y-m-d'],
                    3 => ['fiscal_year_start'=>'required|date_format:Y-m-d',
                        'fiscal_year_end'=>'required|date_format:Y-m-d|after:fiscal_year_start',
                        'vat'=>'required|in:yes,no'],
                    4 => ['bank'=>'required|in:later,qr,camt','confirm'=>'required|accepted'],
                };
                $valid = Validator::make($input,$rules,[],trans('erp_setup.fields'))->validate();
                unset($valid['confirm']);
                if ($step === 2) unset($data['cutoff']);
                $data = array_replace($data,$valid);
                if ($step === 3) {
                    $start = $data['fiscal_year_start'];
                    $end = $data['fiscal_year_end'];
                    if ((new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days > 366
                        || ($data['mode']==='annual' && ($data['cutoff'] < $start || $data['cutoff'] > $end))) {
                        $this->reject('dates');
                    }
                }
                if ($step === 4) {
                    if (!$tenant->license_plan) $this->reject('package');
                    $data['company_name'] = $tenant->name;
                }
                $next = $step + 1;
            }
            $db->table(self::TABLE)->updateOrInsert(['tenant_id'=>$id],[
                'request_id'=>$request,'revision'=>$state['revision']+1,'step'=>$next,
                'provider'=>$state['provider'],'site'=>$site,'evidence'=>json_encode($proof,JSON_THROW_ON_ERROR),
                'payload'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),
                'updated_by'=>$actor->id,'updated_at'=>now(),
            ]);
            $db->table('clubora.platform_changes')->insert(['tenant_id'=>$id,'actor_id'=>$actor->id,
                'action'=>'erp_setup','details'=>json_encode(['request'=>$request,'from'=>$step,'to'=>$next,'worker'=>$worker])]);
        });
    }
}
