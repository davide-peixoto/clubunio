<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\Validator;

final class ClubhouseMenuContent
{
    public function equals(array $left, array $right): bool
    {
        return $this->canonical($left) === $this->canonical($right);
    }

    private function canonical(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonical($item);
            }
        }

        return $value;
    }

    public function validate(array $content): array
    {
        abort_if(strlen(json_encode($content, JSON_THROW_ON_ERROR)) > 100000, 413);
        Validator::make(['content' => $content], ['content' => 'required|array:version,sections'])->validate();
        $data = Validator::make($content, [
            'version' => 'required|integer|in:1', 'sections' => 'present|array|list|max:30',
            'sections.*' => 'array:title,title_en,category,items', 'sections.*.title' => 'required|string|max:160',
            'sections.*.title_en' => 'sometimes|nullable|string|max:160',
            'sections.*.category' => 'sometimes|nullable|in:food,softdrinks,beer,other',
            'sections.*.items' => 'present|array|list|max:100',
            'sections.*.items.*' => 'array:name,name_en,description,description_en,price_chf,allergens,allergens_en,dietary,dietary_en,sold_out,image',
            'sections.*.items.*.image' => ['sometimes','nullable','string','max:2048','regex:~^/clubhouse-menu-images/[a-z0-9-]+/[a-f0-9-]{36}$~D'],
            'sections.*.items.*.name' => 'required|string|max:200',
            'sections.*.items.*.name_en' => 'sometimes|nullable|string|max:200',
            'sections.*.items.*.description' => 'present|nullable|string|max:2000',
            'sections.*.items.*.description_en' => 'sometimes|nullable|string|max:2000',
            'sections.*.items.*.sold_out' => 'sometimes|boolean',
            'sections.*.items.*.price_chf' => ['present', 'nullable', 'string', 'regex:/^(?:0|[1-9][0-9]{0,4})\.[0-9]{2}$/D'],
            'sections.*.items.*.allergens' => 'present|array|list|max:30',
            'sections.*.items.*.allergens.*' => 'string|max:100',
            'sections.*.items.*.dietary' => 'present|array|list|max:20',
            'sections.*.items.*.dietary.*' => 'string|max:100',
            'sections.*.items.*.allergens_en' => 'sometimes|nullable|array|list|max:30',
            'sections.*.items.*.allergens_en.*' => 'string|max:100',
            'sections.*.items.*.dietary_en' => 'sometimes|nullable|array|list|max:20',
            'sections.*.items.*.dietary_en.*' => 'string|max:100',
        ])->validate();

        $data['version'] = 1;

        // Keep legacy v1 payloads stable when an editor adds empty optional controls.
        foreach ($data['sections'] as &$section) {
            foreach (['title_en','category'] as $key) if (empty($section[$key])) unset($section[$key]);
            foreach ($section['items'] as &$item) {
                foreach (['name_en','description_en','allergens_en','dietary_en','image'] as $key) {
                    if (array_key_exists($key,$item) && $item[$key] === null) unset($item[$key]);
                }
                if (isset($item['sold_out']) && !$item['sold_out']) unset($item['sold_out']);
            }
            unset($item);
        }
        unset($section);

        return $data;
    }

    /** Legacy content stays German; missing English fields explicitly fall back to German. */
    public function localized(array $content, string $locale): array
    {
        if ($locale !== 'en') return $content;
        foreach ($content['sections'] as &$section) {
            $section['title'] = trim($section['title_en'] ?? '') ?: $section['title'];
            foreach ($section['items'] as &$item) {
                foreach (['name', 'description', 'allergens', 'dietary'] as $key) {
                    $english = $item[$key.'_en'] ?? null;
                    if (is_array($english) || (is_string($english) && trim($english) !== '')) $item[$key] = $english;
                }
            }
            unset($item);
        }
        unset($section);
        return $content;
    }
}
