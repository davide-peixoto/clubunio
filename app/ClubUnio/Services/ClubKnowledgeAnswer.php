<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Str;

/** Local retrieval only. A reply is a verbatim published article, never a model prompt. */
final class ClubKnowledgeAnswer
{
    private const STOP = [
        'de' => 'aber als auch auf aus bei bitte das dem den der des die diese ein eine einem einen einer fur fuer gibt habe hat ich im ins ist kann konnen koennen man mein meine mich mir mit muss nach oder sie sind und unser unsere vom von was welche welchen wie wir wo zum zur',
        'en' => 'about and are can could did does for from have how into may need our please should the this what when where which who will with would you your',
    ];

    public function answer(string $question, ?int $club, bool $staff, bool $platform, string $locale): ?array
    {
        if (!$staff || $platform || !$club || $club < 1 || !isset(self::STOP[$locale])
            || mb_strlen($question) > 500) return null;

        $phrase = $this->normalize($question);
        $terms = $this->terms($phrase, $locale);
        if (!$terms) return null;

        $candidates = [];
        foreach (app(ClubKnowledge::class)->published($club, $locale) as $row) {
            if ((int) $row->tenant_id !== $club || $row->locale !== $locale
                || !Str::isUuid($row->id) || (int) $row->revision < 1) continue;
            $candidates['kb-'.$row->id] = $row;
        }
        // The separate Frappe pilot serves only the two bound SV Sissach environments.
        $wikiPilot = match (config('clubunio-platform-oidc.client')) {
            'clubunio-platform-dev' => $club === 4 && config('clubunio-platform-oidc.origin') === 'https://dev.clubunio.ch',
            'clubunio-platform-stage' => $club === 3 && config('clubunio-platform-oidc.origin') === 'https://stage.clubunio.com',
            default => false,
        };
        if ($wikiPilot && class_exists(SupportWikiReleases::class)) {
            $wiki = app(SupportWikiReleases::class)->visible($club, $locale, null);
            if ($wiki) $candidates['wiki-'.$locale] = $wiki;
        }

        $best = 0;
        $answer = null;
        foreach ($candidates as $id => $row) {
            if (trim($row->title) === '' || trim($row->body) === '') continue;
            $article = ['id'=>$id, 'title'=>$row->title];
            if (isset($row->revision)) {
                $article['revision'] = (int) $row->revision;
                $article['title'] .= ' · v'.$article['revision'];
            }
            $score = $this->score($row, $phrase, $terms, $locale);
            if ($score === $best) {
                // When equally relevant articles disagree, let the usual support guide handle it.
                if ($answer && ($row->body !== $answer['text'] || $article['title'] !== $answer['article']['title'])) {
                    $answer = null;
                }
            } elseif ($score > $best) {
                $best = $score;
                $answer = ['text'=>$row->body, 'source'=>null, 'article'=>$article, 'ai'=>false];
            }
        }
        return $answer;
    }

    private function normalize(string $value): string
    {
        $value = strtr(mb_strtolower($value), ['ä'=>'ae', 'ö'=>'oe', 'ü'=>'ue', 'ß'=>'ss']);
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', $value));
    }

    private function terms(string $text, string $locale): array
    {
        if ($locale === 'de') {
            $text = preg_replace('/\bweis(?:e|t|en)\b(?=.*\bzu\b)/u', 'zuweisen', $text);
            $text = preg_replace('/\b(?:be)?antwort(?:e|en|et)?\b/u', 'antworten', $text);
        } else {
            $text = preg_replace('/\b(?:reply|respond|answer)\b/u', 'answer', $text);
        }
        $words = array_diff(explode(' ', $text), explode(' ', self::STOP[$locale]), ['clubunio']);
        $terms = [];
        foreach ($words as $word) {
            if (mb_strlen($word) < 3 || is_numeric($word)) continue;
            // Match common inflected forms such as "eskaliere" and "eskalieren".
            if ($locale === 'de' && mb_strlen($word) >= 7) $word = preg_replace('/(?:en|e|s)$/', '', $word);
            if ($locale === 'en' && mb_strlen($word) >= 5) $word = preg_replace('/(?<!s)s$/', '', $word);
            $terms[$word] = true;
        }
        return $terms;
    }

    private function score(object $row, string $phrase, array $terms, string $locale): int
    {
        $title = $this->normalize($row->title);
        if ($title === $phrase) return PHP_INT_MAX;
        $head = array_intersect_key($terms, $this->terms($title, $locale));
        $body = array_intersect_key($terms, $this->terms($this->normalize($row->body), $locale));
        $category = array_intersect_key($terms, $this->terms($this->normalize($row->category ?? ''), $locale));
        $matches = count($head + $body + $category);
        if ($matches * 2 < count($terms) || (!$head && count($body) < 2)) return 0;
        if ($matches === 1 && (!$head || count($terms) !== 1
            || in_array(array_key_first($head), ['support','ticket','tickets','help','hilfe','club','verein'], true))) return 0;
        return count($head) * 4 + count($body) + count($category);
    }
}
