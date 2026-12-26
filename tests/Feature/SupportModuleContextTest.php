<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\MobileModuleReleases;
use App\ClubUnio\Services\HelpLibrary;
use App\ClubUnio\Services\SupportModuleContext;
use Tests\TestCase;

final class SupportModuleContextTest extends TestCase
{
    public function test_registered_web_routes_reference_existing_bilingual_topics(): void
    {
        $context = new SupportModuleContext;
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            $name = $route->getName();
            if ($name && in_array('GET', $route->methods(), true) && ($key = $context->webTopic($name))) {
                $routes[$name] = $key;
            }
        }
        $this->assertSame('admission_process', $routes['clubunio.portal.registration.process']);
        $this->assertSame('help_and_calendar', $routes['clubunio.workspace.planning.calendar']);
        $this->assertSame('reservations', $routes['clubunio.bus.index']);
        $this->assertSame('expense_review_accounting', $routes['filament.clubunio.resources.expenses.view']);
        $this->assertSame('invoice_history', $routes['filament.clubunio.resources.invoices.view']);
        $this->assertSame('billing', $routes['filament.clubunio.resources.invoices.index']);
        $this->assertSame('ai_costs', $routes['clubunio.platform.ai-billing']);
        $this->assertNull($context->webTopic('clubunio.platform.support'));
        $this->assertNull($context->webTopic('other.resources.invoices.view'));
        foreach (['de', 'en'] as $locale) {
            $catalog = trans('support-web-guides', locale: $locale) + trans('support-web-extra', locale: $locale);
            $this->assertSame([], array_diff($routes, array_keys($catalog)));
        }
    }

    public function test_app_index_uses_module_ids_and_only_selected_guide_keys(): void
    {
        $context = new SupportModuleContext;
        foreach (['de', 'en'] as $locale) {
            $catalog = trans('support-app-guides', locale: $locale) + trans('support-app-extra', locale: $locale);
            $index = $context->appIndex($catalog);
            $this->assertEqualsCanonicalizing(array_keys(MobileModuleReleases::MODULES), array_keys($index));
            $this->assertSame('expense', $index['Spesen'][0]);
            $this->assertSame('training', $index['Trainingsplaner'][0]);
            $this->assertSame('translation', $index['ChatUebersetzung'][0]);
        }
        $this->assertSame(['Spesen' => ['expense_match_rules']], $context->appIndex(['expense_match_rules' => []]));
        $this->assertSame([], $context->appIndex([]));
    }

    public function test_club_launcher_uses_live_escaped_title_and_falls_back_after_withdrawal(): void
    {
        config(['clubunio-support.enabled' => true]);
        app()->setLocale('en');
        $name = 'filament.clubunio.pages.material-inventory';
        request()->setRouteResolver(fn () => app('router')->getRoutes()->getByName($name));
        request()->query->set('q', 'private-input');
        $knowledge = new class {
            public array $topics = ['material_stocktaking' => ['title' => 'Stock "A" & <B>']];

            public function published(string $locale, string $surface, ?string $key = null): array
            {
                return $locale === 'en' && $surface === 'web' && $key === 'material_stocktaking' ? $this->topics : [];
            }
        };
        app()->instance(HelpLibrary::class, $knowledge);
        $tenant = (new Tenant)->forceFill(['id' => 41]);
        $render = fn () => view('clubunio.support.launcher', ['supportTenant' => $tenant])->render();
        $target = route('clubunio.support.center', ['club' => 41]);
        $html = $render();
        $this->assertStringContainsString(e($target.'?tab=knowledge&surface=web#faq-material_stocktaking'), $html);
        $this->assertStringContainsString(e('Stock "A" & <B>'), $html);
        $this->assertStringNotContainsString('private-input', $html);
        $knowledge->topics = [];
        $this->assertStringContainsString('data-support-url="'.$target.'"', $render());
        $this->assertStringNotContainsString('Stock', $render());
    }
}
