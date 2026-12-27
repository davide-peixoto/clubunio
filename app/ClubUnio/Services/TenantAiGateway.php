<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;

final class TenantAiGateway
{
    public function expenseModel(): string
    {
        abort_unless(OpenAiModels::supports(OpenAiModels::TEXT), 503, trans('tenant_ai.not_ready'));
        return OpenAiModels::TEXT;
    }
    public function clubhouseModel(?string $mime = null): string
    {
        $model = config('clubunio-tenant-ai.clubhouse.model',OpenAiModels::TEXT);
        abort_unless(OpenAiModels::supports($model),503,trans('tenant_ai.not_ready'));
        if ($mime !== null) {
            $kind = $mime === 'application/pdf' ? 'pdf' : 'image';
            $allowed = config('clubunio-tenant-ai.clubhouse.'.$kind.'_models',[OpenAiModels::TEXT]);
            abort_unless(is_array($allowed) && in_array($model,$allowed,true),503,trans('tenant_ai.not_ready'));
        }
        return $model;
    }

    public function respond(Tenant $tenant, string $task, array $payload, ?array $document = null, ?string $requestId = null, ?Closure $authorization = null): \Illuminate\Http\Client\Response
    {
        $access = app(TenantAiPolicy::class)->gateway($tenant, $task);
        abort_unless(in_array($task, ['training','assistant','mobile','clubhouse','expense'], true), 422);
        abort_if($document !== null && !in_array($task, ['clubhouse','expense'], true), 422);
        if ($task === 'expense') {
            abort_unless($authorization && is_string($requestId) && Str::isUuid($requestId) && $document !== null, 422);
            $authorization();
            abort_if(!empty($payload['background']) || ($payload['model'] ?? '') !== $this->expenseModel(), 422);
        }
        if (in_array($task, ['clubhouse','expense'], true)) {
            abort_if(!empty($payload['tools']) || ($payload['model'] ?? '') !== ($task === 'expense' ? $this->expenseModel() : $this->clubhouseModel($document['mime'] ?? null)), 422);
            if ($document !== null) {
                abort_unless(in_array($document['mime'] ?? '', ['application/pdf','image/jpeg','image/png'], true)
                    && is_string($document['bytes'] ?? null) && strlen($document['bytes']) > 0 && strlen($document['bytes']) <= ($task === 'expense' ? 4194304 : 10485760)
                    && preg_match('/^'.TenantDocumentStorage::PROFILE.'\.(pdf|jpg|png)$/D',(string)($document['filename'] ?? '')), 422);
                app(DocumentSafety::class)->assertClean($document['bytes']);
            }
        }
        $config = app(TenantAiConfiguration::class);
        $credentials = $config->credentials($tenant, true, $task);
        $model = $payload['model'] ?? '';
        abort_unless(OpenAiModels::supports($model) && ($payload['store'] ?? null) === false, 503);
        if ($task === 'training') {
            $allowed = app(TenantAiKnowledge::class)->trainingStores($tenant);
            abort_unless(count($payload['tools'] ?? [])===1 && ($payload['tools'][0]['type'] ?? '')==='file_search'
                && ($payload['tool_choice'] ?? '')==='required',422);
            $requested = $payload['tools'][0]['vector_store_ids'] ?? [];
            abort_unless(is_array($requested) && count($requested)>0 && array_diff($requested,$allowed)===[],403);
            $payload['tools'][0]['max_num_results'] = 8;
            $payload['max_tool_calls'] = 1;
        } elseif ($task === 'mobile') {
            abort_if(!empty($payload['tools']),422);
        }
        $maximum = $task === 'training' ? 32000 : ($task === 'clubhouse' ? 8000 : ($task === 'assistant' ? 2000 : 1000));
        $payload['max_output_tokens'] = min($maximum, max(1, (int) ($payload['max_output_tokens'] ?? $maximum)));
        abort_if(strlen(json_encode($payload, JSON_THROW_ON_ERROR)) > 131072, 413);
        $reserve = OpenAiModels::cost($model, 272000, $payload['max_output_tokens']) + ($task === 'training' ? 10_000 : 0);
        $id = $task === 'expense' ? $requestId : (string) Str::uuid();
        DB::connection('clubunio')->transaction(function () use ($tenant, $credentials, $config, $id, $task, $model, $reserve, $access) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(TenantAiPolicy::class)->gateway($tenant, $task);
            $current = $config->credentials($tenant, true, $task);
            abort_unless($current['fingerprint'] === $credentials['fingerprint'] && $current['revision'] === $credentials['revision'], 409);
            // A repeated durable receipt work ID never starts another paid request.
            abort_if($config->table('usage')->where('id', $id)->exists(), 409, trans('tenant_ai.provider_failed'));
            if ($task==='training') app(TenantAiKnowledge::class)->trainingStores($tenant);
            $spent = $config->table('usage')->where('tenant_id',$tenant->id)->where('created_at','>=',now()->startOfMonth())
                ->selectRaw('coalesce(sum(coalesce(actual_microusd,reserved_microusd)),0) as total')->value('total');
            abort_if((int) $spent + $reserve > $current['limit'], 429, trans('tenant_ai.budget_exhausted'));
            if ($task === 'clubhouse') {
                abort_if($config->table('usage')->where('tenant_id',$tenant->id)->where('task','clubhouse')
                    ->where('created_at','>=',now()->startOfMonth())->count() >= 100,429,trans('clubhouse_import.quota'));
            }
            $config->table('usage')->insert(['id'=>$id,'tenant_id'=>$tenant->id,'task'=>$task,'mode'=>$credentials['mode'],
                'project_id'=>$credentials['project'],'model'=>$model,'reserved_microusd'=>$reserve]+app(TenantAiPolicy::class)->usageColumns($access));
        });
        $remote = null;
        try {
            $authorization?->__invoke();
            app(TenantAiPolicy::class)->gateway($tenant, $task);
            if (in_array($task, ['clubhouse','expense'], true)) {
                $current = $config->credentials($tenant->fresh() ?? abort(403), true, $task);
                abort_unless($current['fingerprint'] === $credentials['fingerprint'] && $current['revision'] === $credentials['revision'],409);
            }
            if ($document !== null) {
                $upload = Http::withToken($credentials['key'])->withHeaders(['OpenAI-Project'=>$credentials['project']])
                    ->withHeaders($requestId ? ['X-Client-Request-Id' => $requestId.':file'] : [])
                    ->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(35)
                    ->attach('file', $document['bytes'], $document['filename'], ['Content-Type'=>$document['mime']])
                    ->post('https://api.openai.com/v1/files', ['purpose'=>$document['mime'] === 'application/pdf' ? 'user_data' : 'vision',
                        'expires_after[anchor]'=>'created_at', 'expires_after[seconds]'=>'3600']);
                abort_unless($upload->successful() && preg_match('/^file[-_][A-Za-z0-9_-]+$/D', (string)$upload->json('id')),502);
                $remote = $upload->json('id');
                $payload['input'][0]['content'][] = ['type'=>$document['mime'] === 'application/pdf' ? 'input_file' : 'input_image','file_id'=>$remote];
            }
            $authorization?->__invoke();
            if (in_array($task, ['clubhouse','expense'], true)) {
                $current = $config->credentials($tenant, true, $task);
                abort_unless($current['fingerprint'] === $credentials['fingerprint'] && $current['revision'] === $credentials['revision'],409);
                abort_if(strlen(json_encode($payload,JSON_THROW_ON_ERROR)) > 131072,413);
            }
            $response = Http::withToken($credentials['key'])->withHeaders(['OpenAI-Project'=>$credentials['project']])
                ->withHeaders($requestId ? ['X-Client-Request-Id' => $requestId] : [])
                ->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout($task === 'training' ? 85 : 35)
                ->post('https://api.openai.com/v1/responses', $payload);
            abort_unless($response->successful() && $response->json('status') === 'completed', 502, trans('tenant_ai.provider_failed'));
            $input = $response->json('usage.input_tokens'); $output = $response->json('usage.output_tokens');
            abort_unless(is_int($input) && is_int($output) && $input >= 0 && $input <= 272000 && $output >= 0 && $output <= $maximum, 502);
            $searches = collect($response->json('output', []))->where('type','file_search_call')->count();
            abort_if($searches > 4, 502);
            $config->table('usage')->where('id',$id)->where('tenant_id',$tenant->id)->update(['state'=>'completed',
                'actual_microusd'=>OpenAiModels::cost($model,$input,$output)+$searches*2500,
                'input_tokens'=>$input,'output_tokens'=>$output,'search_calls'=>$searches]);
            $current = $config->credentials($tenant, true, $task);
            abort_unless($current['fingerprint'] === $credentials['fingerprint'] && $current['revision'] === $credentials['revision'], 409);
            $authorization?->__invoke();
            app(TenantAiPolicy::class)->gateway($tenant, $task);
            return $response;
        } catch (\Throwable $error) {
            $config->table('usage')->where('id',$id)->where('tenant_id',$tenant->id)->where('state','running')
                ->update(['state'=>'attention','error_code'=>'provider_uncertain']);
            throw $error instanceof \Symfony\Component\HttpKernel\Exception\HttpException ? $error
                : new \RuntimeException('Tenant AI provider requires attention', 502);
        } finally {
            if ($remote !== null) {
                try {
                    Http::withToken($credentials['key'])->withHeaders(['OpenAI-Project'=>$credentials['project']])
                        ->withoutRedirecting()->connectTimeout(5)->timeout(10)->delete('https://api.openai.com/v1/files/'.$remote);
                } catch (\Throwable) { /* Provider expiry bounds retention if deletion is uncertain. */ }
            }
        }
    }
}
