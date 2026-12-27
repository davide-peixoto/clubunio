<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class WebsiteAddonKnowledge
{
    public const PACKAGES = [
        'wordpress'=>['clubunio-embed-wordpress.zip','63820d6d248003725751f8ecd5e9074b176ca128f7f295115c489478701b20b6'],
        'joomla'=>['mod_clubunio_embed.zip','29d211ad07d43c2c2f7d4736d667ddce12db3acd30a928acacef8cd189649eb0'],
        'typo3'=>['clubunio_embed.zip','37994320817e0c31ae80979ab5a8adca966b86650118843899d22bec20e03a86'],
    ];

    public function allowed(Request $request, ?Account $actor): bool
    {
        if (!$actor || !$request->hasSession() || $request->attributes->has('mobile.actor')
            || !$request->routeIs('clubunio.support.help','clubunio.support.center','clubunio.platform.support')) return false;
        try {
            app(SupportAccess::class)->realAccount($request,$actor);
            return true;
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 403) throw $e;
            return false;
        }
    }

    public function articles(string $locale, ?string $search): array
    {
        $articles = [];
        $needle = mb_strtolower(trim($search ?? ''));
        foreach (self::PACKAGES as $key=>[$file,$hash]) {
            $article = trans('website_addons.'.$key, locale:$locale);
            $text = trans('website_addons.title',locale:$locale).' '.$file.' '.$article['title'].' '.implode(' ',$article['steps']);
            if ($needle !== '' && !str_contains(mb_strtolower($text),$needle)) continue;
            $articles[$key] = $article + compact('file','hash');
        }
        return $articles;
    }

    public function download(Request $request, ?Account $actor)
    {
        abort_unless($this->allowed($request,$actor),403);
        $key = $request->query('addon');
        abort_unless(is_string($key) && isset(self::PACKAGES[$key]),404);
        [$file,$hash] = self::PACKAGES[$key];
        $path = resource_path($file);
        abort_unless(is_file($path) && !is_link($path),404);
        $bytes = file_get_contents($path);
        abort_unless(is_string($bytes) && hash_equals($hash,hash('sha256',$bytes)),503);
        return response($bytes,200,[
            'Content-Type'=>'application/zip',
            'Content-Disposition'=>'attachment; filename="'.$file.'"',
            'Cache-Control'=>'private, no-store, max-age=0',
            'X-Content-Type-Options'=>'nosniff',
            'X-Robots-Tag'=>'noindex, nofollow',
        ]);
    }
}
