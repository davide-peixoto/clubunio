<?php
/**
 * Plugin Name: ClubUnio Embed
 * Description: Embed published ClubUnio club information.
 * Version: 0.1.0
 * Requires at least: 6.3
 * Requires PHP: 8.2
 * Text Domain: clubunio-embed
 */

defined('ABSPATH') || exit;

require_once __DIR__.'/Embed.php';

add_action('init', static function (): void {
    wp_register_script('clubunio-embed-editor', plugins_url('editor.js', __FILE__),
        ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element'], '0.1.0', true);

    $render = static fn (array $attributes): string => \ClubUnio\WebsiteEmbeds\Embed::markup(
        $attributes['url'] ?? null, $attributes['height'] ?? 480, get_locale()
    );

    register_block_type(__DIR__.'/block.json', ['render_callback' => $render]);
    add_shortcode('clubunio_embed', static fn ($attributes): string => $render(
        shortcode_atts(['url' => '', 'height' => 480], is_array($attributes) ? $attributes : [], 'clubunio_embed')
    ));
});
