<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Http\PlatformOidcController;
use App\ClubUnio\Models\Account;
use Illuminate\Http\Request;

/** Keycloak-authenticated, request-scoped access to internal Wiki drafts. */
final class PlatformWiki
{
    private const CLIENTS = [
        'clubunio-platform-dev' => ['dev', 'https://dev.clubunio.ch'],
        'clubunio-platform-stage' => ['stage', 'https://stage.clubunio.com'],
    ];

    private function identity(Request $request, Account $actor, string $language): ?array
    {
        $cfg = config('clubunio-platform-oidc');
        $client = $cfg['client'] ?? '';
        if (!isset(self::CLIENTS[$client])) return null;
        [$env, $origin] = self::CLIENTS[$client];
        $proof = $request->hasSession() ? $request->session()->get('platform.oidc.assurance') : null;
        if (!$request->routeIs('clubunio.platform.support')
            || $request->expectsJson() || !$request->isSecure() || !$cfg['enabled']
            || $cfg['origin'] !== $origin || $request->getSchemeAndHttpHost() !== $origin
            || $cfg['issuer'] !== 'https://auth.clubunio.com/realms/clubunio'
            || !PlatformOidcController::required() || !is_array($proof)
            || (int) $request->session()->get('platform.oidc.expires') <= time()
            || !$request->user('platform')?->is($actor)
            || ($proof['level'] ?? null) !== KeycloakWebAssurance::level(true)
            || !KeycloakWebAssurance::acceptsSession($actor, $proof, true)
            || !in_array($language, ['de','en'], true)) return null;

        app(SupportAccess::class)->platform($request, $actor);
        $subjects = array_keys($cfg['subjects'] ?? [], (int) $actor->id, true);
        if (count($subjects) !== 1 || !is_string($subjects[0]) || $subjects[0] === '') return null;
        return [$env, $subjects[0]];
    }

    public function release(Request $request, Account $actor)
    {
        $locale = $request->input('locale');
        abort_unless($request->isMethod('POST') && is_string($locale)
            && ($identity = $this->identity($request, $actor, $locale)), 403);
        [$env,$subject] = $identity;
        $data = $request->validate(['tenant'=>'required|integer|min:1','step'=>'required|in:submit,approve,publish,withdraw',
            'locale'=>'required|in:de,en','version'=>'required|string|regex:/\A[a-f0-9]{64}\z/']);
        $page = null;
        $target = route('clubunio.platform.support',['tab'=>'knowledge','wiki_locale'=>$locale]);
        if ($data['step'] !== 'withdraw') {
            try {
                $page = app(PlatformWikiReader::class)->fetch($env,$locale,$subject)['club_staff'] ?? null;
                if (!$page || PlatformWikiEditor::version($page['title'],$page['body']) !== $data['version']) {
                    return redirect($target)->with('wiki_notice','stale');
                }
                if ($data['step'] !== 'submit') {
                    $review = app(PlatformWikiEditor::class)->save($env,$subject,[
                        'scope'=>'club_staff','locale'=>$locale,'action'=>'review','version'=>$data['version']]);
                    if ($review !== 'saved') return redirect($target)->with('wiki_notice','denied');
                }
            } catch (\Throwable) {
                return redirect($target)->with('wiki_notice','denied');
            }
        }
        app(SupportWikiReleases::class)->change((int)$actor->id,$data,$page);
        return redirect($target)->with('wiki_notice','done');
    }

    public function save(Request $request, Account $actor)
    {
        $language = $request->input('locale');
        abort_unless($request->isMethod('POST') && is_string($language)
            && ($identity = $this->identity($request, $actor, $language)), 403);
        [$env, $subject] = $identity;
        $draft = $request->validate([
            'scope'=>'required|string|in:platform,club_staff', 'locale'=>'required|string|in:de,en',
            'version'=>'required|string|regex:/\A[a-f0-9]{64}\z/',
            'title'=>'required|string|max:160|not_regex:/[\x00-\x1F]/',
            'body'=>'required|string|max:10000|not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F]/',
        ]);
        $draft['body'] = str_replace(["\r\n", "\r"], "\n", $draft['body']);
        try {
            $status = app(PlatformWikiEditor::class)->save($env, $subject, $draft);
        } catch (\Throwable) {
            $status = 'failed';
        }
        $target = route('clubunio.platform.support', ['tab'=>'knowledge', 'wiki_locale'=>$language]);
        if ($status === 'saved') return redirect($target)->with('wiki_saved', $draft['scope']);
        return response()->view('clubunio.support.wiki-recovery', compact('actor','draft','target','status'),
            $status === 'conflict' ? 409 : 503)->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, Account $actor, string $language): ?array
    {
        if (!$request->isMethod('GET') || !($identity = $this->identity($request, $actor, $language))) return null;
        [$env, $subject] = $identity;
        try {
            $request->attributes->set('wiki_editor', app(PlatformWikiEditor::class)->available($env));
            return app(PlatformWikiReader::class)->fetch($env, $language, $subject);
        } catch (\Throwable) {
            // Keep local help available without exposing upstream errors.
            return [];
        }
    }
}
