<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Models\TrainingOption;
use App\ClubUnio\Services\DocumentUploadService;
use App\ClubUnio\Services\PublicWebService;
use App\ClubUnio\Services\RegistrationDataService;
use App\ClubUnio\Services\RegistrationDocumentService;
use App\ClubUnio\Services\SignageBrandService;
use App\ClubUnio\Services\SignageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublicWebController
{
    public function domainSignage(Request $request)
    {
        $tenant = app(\App\ClubUnio\Services\TenantDomainService::class)->current();
        abort_unless($tenant, 404);

        return $this->signage($request, $tenant);
    }

    public function signage(Request $request, Tenant $tenant)
    {
        app(PublicWebService::class)->authorize($tenant, 'signage');
        if ($request->query('mode') === 'clubhouse') {
            $signage = app(\App\ClubUnio\Services\ClubhouseSignage::class);
            $zone = app(\App\ClubUnio\Services\ClubhouseHours::class)->timezone($tenant);
            $date = now($zone)->toDateString();
            $locale = $request->query('locale');
            if ($locale !== null) {
                abort_unless(is_string($locale) && array_key_exists($locale, config('clubunio-languages.enabled')), 422);
                app()->setLocale($locale);
            }
            $clubhouse = $signage->display($tenant, $date);
            $data = app(SignageService::class)->publicDisplay($tenant, ['date'=>$date]);
            return response()->view('clubunio.public.clubhouse-signage', $data + compact('tenant','clubhouse'))
                ->header('Cache-Control','no-store')->header('X-Robots-Tag','noindex, nofollow');
        }
        $periods = TrainingOption::where('tenant_id', $tenant->id)->where('category', 'period')->where('active', true)->orderBy('sort_order')->get();
        $brand = app(SignageBrandService::class)->read($tenant);
        $configured = $periods->firstWhere('id', $brand['period_id'])?->id;
        $periodId = $configured;
        $data = app(SignageService::class)->publicDisplay($tenant, ['period_id' => $periodId]);

        return response()->view('clubunio.public.signage', $data + compact('tenant', 'periods', 'periodId', 'brand'))->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function registration(Request $request, Tenant $tenant)
    {
        app(PublicWebService::class)->authorize($tenant, 'registration');
        $key = 'public-registration.'.$tenant->id;
        $form = $request->session()->get($key);
        if ($request->boolean('new') && $form && DB::connection('clubunio')->table('clubora.public_registration_submissions')->where('tenant_id', $tenant->id)->where('request_id', $form['id'])->exists()) {
            $form = null;
        }
        if (! $form || $form['at'] < time() - 3600) {
            $form = ['id' => (string) Str::uuid(), 'at' => time()];
            $request->session()->put($key, $form);
        }
        $choices = [];
        foreach (['country_id' => 'countries', 'nationality_id' => 'countries', 'gender_id' => 'genders', 'billing_recipient_id' => 'billing_recipients'] as $field => $table) {
            $choices[$field] = DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id', $tenant->id)->where('active', true)->orderBy('name')->localizedPluck('name', 'id');
        }

        $billingEmailFields = DB::connection('clubunio')->table('clubora.billing_recipients')
            ->where('tenant_id', $tenant->id)->where('active', true)->pluck('email_field', 'id');
        $representativeRelations = app(\App\ClubUnio\Services\RepresentativeService::class)->relationOptions($tenant);
        $representativesEnabled = app(\App\ClubUnio\Services\RepresentativeService::class)->enabled($tenant);
        $canonicalBillingEnabled = app(\App\ClubUnio\Services\MemberBillingRecipientService::class)->enabled($tenant);

        return response()->view('clubunio.public.registration', compact('tenant', 'form', 'choices', 'billingEmailFields', 'representativeRelations', 'representativesEnabled', 'canonicalBillingEnabled'))->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function submit(Request $request, Tenant $tenant)
    {
        app(PublicWebService::class)->authorize($tenant, 'registration');
        $request->validate(['request_id' => 'required|uuid']);
        $form = $request->session()->get('public-registration.'.$tenant->id);
        abort_unless($form && hash_equals($form['id'], (string) $request->input('request_id')) && $form['at'] >= time() - 3600, 419);
        $allowed = [...RegistrationDataService::CORE, ...RegistrationDataService::DETAILS, 'ahv', '_token', 'request_id', 'consent', 'website', 'portrait', 'identity'];
        abort_if(array_diff(array_keys($request->all()), $allowed), 422);
        $submitted = DB::connection('clubunio')->table('clubora.public_registration_submissions')
            ->where('tenant_id', $tenant->id)->where('request_id', $form['id'])->exists();
        $request->validate(['consent' => 'accepted', 'website' => 'prohibited',
            'ahv' => [$submitted ? 'nullable' : 'required', 'string', 'regex:/^756(?:[. ]?\d){10}$/D'],
            'portrait' => ($submitted ? 'nullable' : 'required').'|file|max:5120|mimetypes:image/jpeg,image/png,image/webp',
            'identity' => ($submitted ? 'nullable' : 'required').'|array|min:1|max:3', 'identity.*' => 'file|max:10240|mimetypes:application/pdf,image/jpeg,image/png,image/webp']);
        if ($form['at'] > time() - 3) {
            throw ValidationException::withMessages(['first_name' => __('Bitte Eingaben prüfen und erneut absenden.')]);
        }
        try {
            DB::connection('clubunio')->transaction(function () use ($request, $tenant, $form) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                if (DB::connection('clubunio')->table('clubora.public_registration_submissions')->where('tenant_id', $tenant->id)->where('request_id', $form['id'])->exists()) {
                    return;
                }
                $r = app(RegistrationDataService::class)->submitPublic($tenant,
                    $request->only([...RegistrationDataService::CORE, ...RegistrationDataService::DETAILS]),
                    $form['id'], preg_replace('/\D/', '', $request->input('ahv')));
                $documents = app(RegistrationDocumentService::class);
                if ($request->hasFile('portrait')) {
                    $documents->addPublic($tenant, $r, $form['id'], 'portrait', $request->file('portrait'));
                }
                foreach ($request->file('identity', []) as $file) {
                    $documents->addPublic($tenant, $r, $form['id'], 'identity', $file);
                }
                app(\App\ClubUnio\Services\RegistrationApplicantService::class)->enqueue($tenant, $r);
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $error) {
            $reference = (string) Str::uuid();
            Log::error('clubunio.public_registration.failed', ['tenant_id' => $tenant->id, 'reference' => $reference,
                'exception_class' => $error::class, 'code' => (string) $error->getCode(), 'origin' => basename($error->getFile()).':'.$error->getLine()]);
            throw ValidationException::withMessages(['first_name' => __('Anmeldung nicht gespeichert. Bitte erneut versuchen. Referenz: :reference', ['reference' => $reference])]);
        }

        // The application and all encrypted files are committed before any external upload.
        $uploads = app(DocumentUploadService::class);
        $registrationId = DB::connection('clubunio')->table('clubora.public_registration_submissions')
            ->where('tenant_id', $tenant->id)->where('request_id', $form['id'])->value('registration_id');
        foreach ($uploads->table()->where('tenant_id', $tenant->id)->where('kind', 'registration')->where('object_id', $registrationId)
            ->where('public_request_id', $form['id'])->where('state', 'pending')->orderBy('id')->pluck('id') as $upload) {
            try {
                $uploads->attempt(null, $tenant, $upload);
            } catch (ValidationException) {
                break;
            }
        }
        $pending = $uploads->table()->where('tenant_id', $tenant->id)->where('kind', 'registration')->where('object_id', $registrationId)->where('state', 'pending')->exists();

        return redirect()->route('clubunio.public.registration', ['tenant' => $tenant->slug])->with('submitted', true)->with('uploads_pending', $pending);
    }
}
