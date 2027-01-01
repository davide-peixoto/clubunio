<?php

namespace App\ClubUnio\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Http\Request;

/** Server-driven React component protocol, also retaining the accessible HTML fallback. */
final class PlatformReactPresentation
{
    public const VERSION = 1;
    private int $nodes = 0;
    private ?Request $request = null;

    public function page(string $html, Request $request): array
    {
        if (strlen($html) > 4194304) throw new \RuntimeException('PLATFORM_PRESENTATION_LIMIT');
        $this->request = $request;
        $document = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
        $body = $document->getElementsByTagName('body')->item(0);
        if (!$body) throw new \RuntimeException('PLATFORM_PRESENTATION_BODY_MISSING');
        $this->nodes = 0;
        $tree = [];
        foreach ($body->childNodes as $child) {
            $node = $this->node($child);
            if ($node !== null) $tree[] = $node;
        }
        $styles = [];
        foreach ($document->getElementsByTagName('link') as $link) {
            if ($link->getAttribute('rel') === 'stylesheet') {
                $href = $link->getAttribute('href');
                if ($this->sameOrigin($href, $request)) $styles[] = $href;
            }
        }
        return [
            'schema_version' => self::VERSION,
            'asset_version' => (string) filemtime(public_path('js/clubunio-owner.js')),
            'url' => $request->fullUrl(),
            'title' => $document->getElementsByTagName('title')->item(0)?->textContent ?? 'ClubUnio',
            'locale' => app()->getLocale(),
            'body_class' => $body->getAttribute('class'),
            'tree' => $tree,
            'styles' => array_values(array_unique($styles)),
            'labels' => trans('platform_app'),
        ];
    }

    public function sameOrigin(string $url, Request $request): bool
    {
        if (preg_match('/[\\\\\x00-\x20\x7f]/', $url)) return false;
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) return true;
        $parts = parse_url($url);
        return is_array($parts) && ($parts['scheme'] ?? '') === $request->getScheme()
            && mb_strtolower($parts['host'] ?? '') === mb_strtolower($request->getHost())
            && ($parts['port'] ?? (($parts['scheme'] ?? '') === 'https' ? 443 : 80)) === $request->getPort();
    }

    private function node(DOMNode $node, int $depth = 0): array|string|null
    {
        if (++$this->nodes > 60000 || $depth > 70) throw new \RuntimeException('PLATFORM_PRESENTATION_LIMIT');
        if ($node->nodeType === XML_TEXT_NODE) return $node->textContent;
        if (!$node instanceof DOMElement) return null;
        $tag = strtolower($node->tagName);
        if ($tag === 'script') {
            // Existing help metadata becomes a React component, never executable markup.
            if ($node->hasAttribute('data-support-url') && $this->request
                && $this->sameOrigin($node->getAttribute('data-support-url'), $this->request)
                && preg_match('~^/platform/support(?:/|$)~', parse_url($node->getAttribute('data-support-url'),PHP_URL_PATH) ?? '')) return [
                'tag'=>'platform-support-launcher', 'attrs'=>[
                    'url'=>$node->getAttribute('data-support-url'),
                    'label'=>$node->getAttribute('data-support-label'),
                    'close'=>$node->getAttribute('data-close-label'),
                ], 'children'=>[],
            ];
            return null;
        }
        if (str_contains($tag,'-') || in_array($tag,['frame','frameset','foreignobject'],true)) return null;
        if ($tag === 'iframe' && !preg_match('~^https://(?:www\.)?youtube(?:-nocookie)?\.com/embed/[A-Za-z0-9_-]{11}(?:\?[^\s]*)?$~D',$node->getAttribute('src'))) return null;
        if (in_array($tag, ['noscript','object','embed','base','meta','link'], true)) return null;
        $attrs = [];
        foreach ($node->attributes as $attribute) {
            $name = strtolower($attribute->name);
            if (str_starts_with($name, 'on') || in_array($name, ['srcdoc','nonce'], true)) continue;
            if (in_array($name, ['href','src','action','formaction','xlink:href'], true)) {
                $url = preg_replace('/[\x00-\x20\x7f]+/','',$attribute->value);
                if (preg_match('/^([a-z][a-z0-9+.-]*):/i',$url,$protocol)
                    && !in_array(strtolower($protocol[1]),['http','https','mailto','tel'],true)
                    && !($tag==='a' && $name==='href' && $this->request?->routeIs('clubunio.platform.product')
                        && preg_match('~^codex://threads/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$~D',$attribute->value))
                    && !($tag==='img' && $name==='src' && preg_match('~^data:image/(?:png|jpeg|gif|webp);base64,~i',$url))) continue;
            }
            if ($tag === 'input' && strtolower($node->getAttribute('type')) === 'password' && $name === 'value') continue;
            $attrs[$name] = $attribute->value;
        }
        if ($tag === 'iframe') $attrs['sandbox']='allow-scripts allow-same-origin allow-presentation';
        $children = [];
        foreach ($node->childNodes as $child) {
            $value = $this->node($child, $depth + 1);
            if ($value !== null) $children[] = $value;
        }
        return ['tag'=>$tag, 'attrs'=>$attrs, 'children'=>$children];
    }
}
