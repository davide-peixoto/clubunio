<?php

declare(strict_types=1);

namespace ClubUnio\Typo3Embed;

use ClubUnio\WebsiteEmbeds\Embed;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

final class RenderEmbed
{
    private ContentObjectRenderer $content;

    public function setContentObjectRenderer(ContentObjectRenderer $content): void
    {
        $this->content = $content;
    }

    public function render(string $unused, array $configuration, ServerRequestInterface $request): string
    {
        $language = $request->getAttribute('language');
        $locale = $language?->getLocale()->getLanguageCode() ?? 'en';

        return Embed::markup($this->content->data['tx_clubunio_embed_url'] ?? null,
            $this->content->data['tx_clubunio_embed_height'] ?? 480, $locale);
    }
}
