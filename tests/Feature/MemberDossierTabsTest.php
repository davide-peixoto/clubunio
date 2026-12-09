<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Member;
use App\ClubUnio\Resources\MemberResource\Pages\ViewMember;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Tests\TestCase;

class MemberDossierTabsTest extends TestCase
{
    public function test_wrapping_keeps_the_native_relation_key_and_selection_contract(): void
    {
        $page = new class extends ViewMember {
            public function getCachedRelationManagers(): array { return []; }
            public function getContentTabComponent(): Tab { return Tab::make($this->getContentTabLabel()); }
        };
        $page->record = new Member;
        $page->activeRelationManager = '19';
        $tabs = $page->getRelationManagersContentComponent();

        $this->assertInstanceOf(Tabs::class, $tabs);
        $this->assertSame('relationManagerTabs', $tabs->getKey(isAbsolute: false));
        $this->assertSame('activeRelationManager', $tabs->getLivewireProperty());
        $this->assertSame('cu-dossier-relations', $tabs->getExtraAttributes()['class']);
        $this->assertSame('19', $page->activeRelationManager);
        $this->assertTrue($page->hasCombinedRelationManagerTabsWithContent());
    }

    public function test_content_tab_label_uses_the_active_language(): void
    {
        foreach (['de' => 'Stammdaten', 'en' => 'Reference data'] as $locale => $label) {
            app()->setLocale($locale);
            $this->assertSame($label, (new ViewMember)->getContentTabLabel());
        }
    }

    public function test_css_only_wraps_the_outer_dossier_tabs_without_hiding_them(): void
    {
        $css = file_get_contents(public_path('css/svs.css'));
        $this->assertStringContainsString('.cu-dossier-relations > .fi-tabs { width:100%; flex-wrap:wrap; gap:4px; overflow:visible;', $css);
        $this->assertStringContainsString('.cu-dossier-relations > .fi-tabs > .fi-tabs-item { min-width:0; max-width:100%; white-space:normal;', $css);
        $this->assertStringNotContainsString('scrollbar-width:none', $css);
        $this->assertStringContainsString('dossier-tabs-v5', file_get_contents(app_path('Providers/Filament/ClubUnioPanelProvider.php')));
    }
}
