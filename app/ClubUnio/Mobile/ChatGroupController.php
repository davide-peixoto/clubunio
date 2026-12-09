<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Thin personal-session adapter. Middleware and its module policy stay unchanged. */
final class ChatGroupController
{
    private function actor(Request $r): Account { return $r->attributes->get('mobile.actor'); }
    private function tenant(Request $r): Tenant { return $r->attributes->get('mobile.tenant'); }
    private function data(mixed $data) { return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store'); }

    public function options(Request $r)
    {
        $a = $this->actor($r); $t = $this->tenant($r);
        app(ChatAccess::class)->enter($a, $t);
        return $this->data(['can_create' => app(ChatGroups::class)->available($t) && app(ChatAccess::class)->allows($a, $t, 'create_group')
            && app(ChatAccess::class)->allows($a, $t, 'send')]);
    }

    public function contacts(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:120', 'chat_id' => 'nullable|integer|min:1']);
        return $this->data(app(ChatGroups::class)->contacts($this->actor($r), $this->tenant($r), $d['q'] ?? '', $d['chat_id'] ?? null));
    }

    public function show(Request $r) { return $this->data(app(ChatGroups::class)->details($this->actor($r), $this->tenant($r), (int) $r->route('chat'))); }
    public function image(Request $r) { return app(ChatGroups::class)->image($this->actor($r), $this->tenant($r), (int) $r->route('chat'), true); }
    public function create(Request $r) { return $this->write($r, 'create'); }
    public function command(Request $r) { return $this->write($r, $r->route('action'), (int) $r->route('chat')); }

    public function systemSettings(Request $r)
    {
        $s = app(ChatGroupSystemSettings::class);
        if ($r->isMethod('GET')) return $this->data($s->snapshot($this->actor($r), $this->tenant($r)));
        abort_unless($r->isMethod('POST'), 405);
        return $this->withFreshSession($r, fn ($actor, $tenant) => $this->data($s->save($actor, $tenant, $r->all())));
    }

    private function write(Request $r, string $action, ?int $id = null)
    {
        return $this->withFreshSession($r, fn ($actor, $tenant) => $this->data(
            app(ChatGroups::class)->command($actor, $tenant, $action, $r->all(), $id)));
    }

    private function withFreshSession(Request $r, callable $operation)
    {
        return DB::connection('clubunio')->transaction(function () use ($r, $operation) {
            Tenant::whereKey($this->tenant($r)->id)->lockForUpdate()->firstOrFail();
            $session = $r->attributes->get('mobile.session');
            abort_unless($session, 401);
            DB::connection('clubunio')->table('clubora.mobile_sessions')->where('id', $session->id)->sharedLock()->firstOrFail();
            $actor = app(MobileSessions::class)->authenticate($r);
            return $operation($actor, $this->tenant($r));
        });
    }
}
