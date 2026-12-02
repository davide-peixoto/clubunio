<?php
namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Registration, Tenant};
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Converts encrypted application contacts only. Never creates a member, login or grant. */
final class RegistrationRepresentativeMigration
{
    public function candidate(array $values, int $tenant, int $id, array $relations, ?string $recipientField): array
    {
        if (array_key_exists('representatives', $values)) return ['action' => 'canonical', 'values' => $values, 'reasons' => []];
        $rows = []; $reasons = [];
        foreach (['mother', 'father'] as $side) {
            $name = trim((string) ($values[$side.'_name'] ?? ''));
            $email = trim((string) ($values[$side.'_email'] ?? ''));
            $mobile = trim((string) ($values[$side.'_mobile'] ?? ''));
            if ($name === '' && $email === '' && $mobile === '') continue;
            if ($name === '' || ! isset($relations[$side]) || ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL))) {
                $reasons[] = 'invalid_legacy_contact'; continue;
            }
            $rows[] = ['client_key' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "clubunio:registration:$tenant:$id:$side"),
                'kind' => 'person', 'name' => $name, 'contact_name' => null, 'email' => $email ?: null,
                'mobile' => $mobile ?: null, 'relation_type_id' => (int) $relations[$side], 'is_legal' => true,
                'login_enabled' => false, 'login_email' => null, 'valid_from' => null, 'valid_until' => null];
        }
        if ($reasons) return ['action' => 'review', 'values' => $values, 'reasons' => array_values(array_unique($reasons))];
        $new = $values; $new['representatives'] = $rows;
        // Existing nomination first; the explicitly approved fallback is father, then mother.
        if (empty($new['billing_recipient_key'])) {
            $options = [];
            foreach ($rows as $row) {
                if (!filter_var($row['email'] ?? null, FILTER_VALIDATE_EMAIL)) continue;
                foreach (['father','mother'] as $side) {
                    if ($row['relation_type_id'] === ($relations[$side] ?? null)) $options[$side.'_email'] = 'representative:'.$row['client_key'];
                }
            }
            if ($recipientField === 'email' && filter_var($values['email'] ?? null, FILTER_VALIDATE_EMAIL)
                && !app(MemberBillingRecipientService::class)->isMinor($values['birth_date'] ?? null)
                && !empty($values['birth_date'])) $new['billing_recipient_key'] = 'self';
            elseif (isset($options[$recipientField ?? ''])) $new['billing_recipient_key'] = $options[$recipientField];
            else $new['billing_recipient_key'] = $options['father_email'] ?? $options['mother_email'] ?? null;
        }
        return ['action' => 'convert', 'values' => $new, 'reasons' => []];
    }

    /** Read-only legacy form preparation; saving still validates the current revision and full intake. */
    public function draft(Registration $registration, array $values): array
    {
        $db=DB::connection('clubunio');
        $relations=$db->table('clubora.representative_relation_types')->where('tenant_id',$registration->tenant_id)->where('active',true)
            ->whereIn('code',['mother','father'])->pluck('id','code')->all();
        $field=$db->table('clubora.billing_recipients')->where('tenant_id',$registration->tenant_id)->where('active',true)
            ->where('id',$values['billing_recipient_id']??0)->value('email_field');
        return $this->candidate($values,(int)$registration->tenant_id,(int)$registration->id,$relations,$field);
    }

    public function run(Account $actor, Tenant $tenant, ?string $expectedHash = null): array
    {
        $db = DB::connection('clubunio');
        return $db->transaction(function () use ($db, $actor, $tenant, $expectedHash) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $tenant);
            $relations = $db->table('clubora.representative_relation_types')->where('tenant_id', $tenant->id)->where('active', true)
                ->whereIn('code', ['mother', 'father'])->pluck('id', 'code')->all();
            $recipients = $db->table('clubora.billing_recipients')->where('tenant_id', $tenant->id)->where('active', true)->pluck('email_field', 'id')->all();
            $registrations = Registration::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)
                ->whereNull('accepted_at')->whereDoesntHave('status', fn ($q) => $q->whereIn('workflow_key', ['accepted', 'rejected']))
                ->orderBy('id')->lockForUpdate()->get();
            abort_if($registrations->count() > 10000, 422);
            $counts = ['converted' => 0, 'review' => 0, 'canonical' => 0, 'unchanged' => 0]; $plans = []; $fingerprints = [];
            foreach ($registrations as $r) {
                $values = app(RegistrationDataService::class)->values($r);
                $plan = $this->candidate($values, (int) $tenant->id, (int) $r->id, $relations, $recipients[$values['billing_recipient_id'] ?? 0] ?? null);
                if ($plan['action'] === 'canonical') { $counts['canonical']++; continue; }
                if ($plan['action'] === 'convert') {
                    try {
                        $rows = app(RepresentativeService::class)->intake($tenant, $plan['values']);
                        app(MemberBillingRecipientService::class)->validateIntake($tenant, $plan['values'], $rows);
                    } catch (ValidationException $error) {
                        $plan['action'] = 'review'; $plan['reasons'] = array_keys($error->errors());
                    }
                }
                $source = hash_hmac('sha256', json_encode([$r->only(['id','revision','status_id']), $values], JSON_THROW_ON_ERROR), (string) config('app.key'));
                $fingerprints[] = $source;
                $payload = $r->applicant_encrypted ? json_decode(Crypt::decryptString($r->applicant_encrypted), true, flags: JSON_THROW_ON_ERROR) : [];
                $marker = ['version' => 2, 'state' => $plan['action'] === 'convert' ? 'converted' : 'review', 'reasons' => $plan['reasons']];
                if (($payload['representatives_migration'] ?? null) === $marker && $plan['action'] === 'review') { $counts['unchanged']++; continue; }
                if ($plan['action'] === 'convert') {
                    $payload['representatives'] = $plan['values']['representatives'];
                    $payload['billing_recipient_key'] = $plan['values']['billing_recipient_key'];
                }
                $payload['representatives_migration'] = $marker;
                $counts[$marker['state']]++; $plans[] = [$r, $payload, $marker];
            }
            $hash = hash_hmac('sha256', json_encode([$tenant->id, $actor->id, now('Europe/Zurich')->toDateString(), $relations, $recipients, $fingerprints, $counts], JSON_THROW_ON_ERROR), (string) config('app.key'));
            if ($expectedHash !== null) {
                abort_unless(preg_match('/^[a-f0-9]{64}$/D', $expectedHash) && hash_equals($hash, $expectedHash), 409);
                foreach ($plans as [$r, $payload, $marker]) {
                    $revision = (int) $r->revision;
                    $r->forceFill(['applicant_encrypted' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), 'revision' => $revision + 1])->saveQuietly();
                    $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                        'object_type' => 'registrations', 'object_id' => $r->id, 'before_value' => json_encode(['revision' => $revision]),
                        'after_value' => json_encode(['revision' => $revision + 1, 'operation' => 'representatives_intake_migration', 'state' => $marker['state'], 'reasons' => $marker['reasons']], JSON_THROW_ON_ERROR)]);
                }
                $this->authorize($actor, $tenant);
            }
            return ['tenant_id' => (int) $tenant->id, 'counts' => $counts, 'plan_hash' => $hash, 'applied' => $expectedHash !== null];
        });
    }

    private function authorize(Account $actor, Tenant $tenant): void
    {
        abort_unless(app(RepresentativeService::class)->enabled($tenant) && app(MemberBillingRecipientService::class)->enabled($tenant), 503);
        abort_unless($actor->fresh()?->active && ! $actor->api_only && $actor->fresh()->hasUnrestrictedBackofficeAccess($tenant), 403);
        abort_if(request()->attributes->get('clubunio_impersonation') !== null || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'registrations', 'update');
    }
}
