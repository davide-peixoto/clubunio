<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\DB;

/** Local retrieval from current public revisions only. */
final class HelpSuggestions
{
    private const TABLE = 'clubora.help_library';

    private function catalogue(string $locale): ?array
    {
        if (!in_array($locale,['de','en'],true)) return [];
        $db = DB::connection('clubunio');
        if (!$db->getSchemaBuilder()->hasTable(self::TABLE)) return null;

        $guides = ['web'=>[], 'app'=>[]];
        $rows = $db->table(self::TABLE)->where(['locale'=>$locale,'state'=>'published'])
            ->orderBy('position')->orderBy('surface')->get(['surface','guide_key','revision','payload']);
        foreach ($rows as $row) {
            $guide = json_decode($row->payload,true,flags:JSON_THROW_ON_ERROR);
            $guide['revision'] = (int)$row->revision;
            $guides[$row->surface][$row->guide_key] = $guide;
        }
        return $guides;
    }

    private function reference(array $guides, string $surface, string $key): array
    {
        $item = $guides[$surface][$key];
        return [
            'key'=>$key, 'surface'=>$surface, 'title'=>$item['title'],
            'revision'=>$item['revision'], 'intro'=>$item['intro'],
            'url'=>'/help?tab=knowledge&surface='.$surface.'#faq-'.$key,
        ];
    }

    public function suggest(string $question, string $locale, string $preferred): array
    {
        if (mb_strlen(trim($question)) < 4 || mb_strlen($question) > 160) return [];
        $guides = $this->catalogue($locale);
        if (!$guides) return [];
        $ranked = app(HelpMatcher::class)->rank($question,$locale,$preferred,$guides);
        return array_map(fn($match)=>$this->reference($guides,$match['surface'],$match['key']),$ranked);
    }

    /** Null only for deployments before the public library migration. */
    public function answer(string $question, string $locale, string $preferred, ?string $previous = null): ?array
    {
        $guides = $this->catalogue($locale);
        if ($guides === null) return null;
        $handoff = ['text'=>trans('support.handoff',locale:$locale),'source'=>null,'ai'=>false];
        if (!$guides || mb_strlen($question) > 500) return $handoff;

        if (preg_match('/^(?:and then|what next|how exactly|what now|und dann|wie weiter|wie genau|und jetzt)[?!. ]*$/iu', trim($question))) {
            [$surface,$key] = array_pad(explode(':',$previous ?? '',2),2,'');
        } else {
            $match = app(HelpMatcher::class)->rank($question,$locale,$preferred,$guides)[0] ?? null;
            if (!$match) return $handoff;
            $surface = $match['surface'];
            $key = $match['key'];
        }
        $guide = $guides[$surface][$key] ?? null;
        if (!$guide) return $handoff;
        $lines = [$guide['intro']];
        foreach ($guide['steps'] as $i=>$step) {
            $lines[] = ($i+1).'. '.$step['title']."\n".$step['body'];
        }
        foreach ($guide['notes'] as $note) $lines[] = '• '.$note;
        return [
            'text'=>implode("\n\n",$lines), 'source'=>null, 'ai'=>false,
            'guide'=>$this->reference($guides,$surface,$key),
        ];
    }
}
