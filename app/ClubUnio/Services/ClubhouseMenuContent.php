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
            'sections.*' => 'array:title,items', 'sections.*.title' => 'required|string|max:160',
            'sections.*.items' => 'present|array|list|max:100',
            'sections.*.items.*' => 'array:name,description,price_chf,allergens,dietary',
            'sections.*.items.*.name' => 'required|string|max:200',
            'sections.*.items.*.description' => 'present|nullable|string|max:2000',
            'sections.*.items.*.price_chf' => ['present', 'nullable', 'string', 'regex:/^(?:0|[1-9][0-9]{0,4})\.[0-9]{2}$/D'],
            'sections.*.items.*.allergens' => 'present|array|list|max:30',
            'sections.*.items.*.allergens.*' => 'string|max:100',
            'sections.*.items.*.dietary' => 'present|array|list|max:20',
            'sections.*.items.*.dietary.*' => 'string|max:100',
        ])->validate();

        $data['version'] = 1;

        return $data;
    }
}
