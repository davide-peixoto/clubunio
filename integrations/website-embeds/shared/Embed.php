<?php

declare(strict_types=1);

namespace ClubUnio\WebsiteEmbeds;

final class Embed
{
    public static function url(mixed $url): ?string
    {
        if (!is_string($url)) {
            return null;
        }

        return preg_match('~\Ahttps://dev\.clubunio\.ch/api/v1/website-embeds/[a-f0-9]{32}(?:/(?:de|en))?\z~D', $url) === 1
            ? $url : null;
    }

    public static function height(mixed $height): int
    {
        $value = filter_var($height, FILTER_VALIDATE_INT, ['options' => ['min_range' => 220, 'max_range' => 1600]]);

        return $value !== false ? $value : 480;
    }

    public static function messages(string $language): array
    {
        return str_starts_with(strtolower($language), 'de')
            ? ['title' => 'ClubUnio-Einbettung', 'open' => 'Einbettung öffnen']
            : ['title' => 'ClubUnio embed', 'open' => 'Open embed'];
    }

    public static function markup(mixed $source, mixed $height, string $language, bool $preview = false): string
    {
        $url = self::url($source);
        if ($url === null) {
            return '';
        }

        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $url = $escape($url);
        $labels = self::messages($language);
        $title = $escape($labels['title']);
        $open = $escape($labels['open']);
        $height = self::height($height);

        return '<div class="clubunio-embed"><iframe src="'.$url.'" title="'.$title.'" width="100%" height="'.$height.
            '" loading="'.($preview ? 'eager' : 'lazy').'" referrerpolicy="no-referrer" style="border:0;display:block;width:100%"></iframe>'.
            '<a href="'.$url.'" target="_blank" rel="noopener noreferrer">'.$open.'</a></div>';
    }
}
