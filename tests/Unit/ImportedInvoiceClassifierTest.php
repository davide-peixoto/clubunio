<?php

namespace Tests\Unit;

use App\ClubUnio\Services\ImportedInvoiceClassifier;
use PHPUnit\Framework\TestCase;

final class ImportedInvoiceClassifierTest extends TestCase
{
    public function test_html_boundaries_and_explicit_service_categories(): void
    {
        $c = new ImportedInvoiceClassifier;
        foreach (['<p>Spielersponsoring</p><p>gemäss Vereinbarung</p>' => 'other',
            'SPOTS Inserate' => 'other', 'Unterstützungsbeitrag Gemeinde' => 'other',
            'Kursbeitrag Fortbildungskurs' => 'other', 'Trainerausbildung UEFA C' => 'other',
            'Forfait Spielabsage' => 'fine', 'Familienmitgliedschaft Passiv' => 'contribution',
            'TH Shirt' => 'kit'] as $text => $category) {
            self::assertSame($category, $c->classify('', [['type' => 'KbPositionArticle', 'text' => $text]])['category']);
        }
        $r = $c->classify('Beitragsrechnung 2024', [['type' => 'KbPositionArticle', 'text' => 'Mitgliedsbeitrag'], ['type' => 'KbPositionCustom', 'text' => 'Busmiete Geburtstag']]);
        self::assertNull($r['category']);
        self::assertContains('mixed_categories', $r['reviews']);
        self::assertNotContains('season_unresolved', $c->classify('Sponsoring gemäss Vereinbarung', [])['reviews']);
    }

    public function test_short_membership_seasons_and_explicit_fine_dates(): void
    {
        $c = new ImportedInvoiceClassifier;
        self::assertSame('2025/2026', $c->classify('Beitragsrechnung 25/26', [])['season']);
        self::assertSame('2024/2025', $c->classify('Nachrechnung Beitrag 2024', [], null, true)['season']);
        self::assertSame('2025/2026', $c->classify('Bussen Spielbetrieb 08/09 2025', [
            ['type' => 'KbPositionCustom', 'text' => 'Spieldaten: 160753 - 13.09.2025'],
            ['type' => 'KbPositionCustom', 'text' => 'Spieldaten: 160754 - 20.09.2025']])['season']);
        self::assertNull($c->classify('Bussen Spielbetrieb 08/09 2025', [])['season']);
        self::assertNull($c->classify('Strafe', [
            ['type' => 'KbPositionCustom', 'text' => 'Spiel 30.06.2025'], ['type' => 'KbPositionCustom', 'text' => 'Spiel 01.07.2025']])['season']);
    }

    public function test_reversed_annual_period_requires_explicit_repair_and_matching_title_and_start(): void
    {
        $c = new ImportedInvoiceClassifier;
        $p = [['type' => 'KbPositionArticle', 'text' => 'Mitgliederbeitrag Zeitraum: 01.07.2022 - 30.06.2022']];
        self::assertNull($c->classify('Beitragsrechnung 2022', $p, null, true)['season']);
        $r = $c->classify('Beitragsrechnung 2022', $p, null, true, true);
        self::assertSame('2022/2023', $r['season']);
        self::assertContains('operator_confirmed_reversed_annual_period', $r['evidence']);
        self::assertSame([], $r['reviews']);
        self::assertNull($c->classify('Beitragsrechnung 2021', $p, null, true, true)['season']);
        self::assertNull($c->classify('Unbekannter Zeitraum', $p, null, true, true)['season']);
        $p[] = ['type' => 'KbPositionText', 'text' => 'Zeitraum 31.02.2022 - 30.06.2023'];
        self::assertNull($c->classify('Beitragsrechnung 2022', $p, null, true, true)['season']);
    }

    public function test_named_sponsorship_season_and_september_contract_are_compatible(): void
    {
        $c = new ImportedInvoiceClassifier;
        self::assertSame('2025/2026', $c->classify('Sponsoring-Beitrag Saison 25/26', [
            ['type' => 'KbPositionArticle', 'text' => 'Sponsoring Zeitdauer 01.09.2025 - 31.08.2026']])['season']);
        self::assertNull($c->classify('Sponsoring-Beitrag Saison 25/26', [
            ['type' => 'KbPositionArticle', 'text' => 'Sponsoring Zeitdauer 01.09.2024 - 31.08.2026']])['season']);
    }

    public function test_membership_positions_and_explicit_period_override_a_generic_invoice_title(): void
    {
        $c = new ImportedInvoiceClassifier;
        $r = $c->classify('Rechnung 2025', [
            ['type' => 'KbPositionArticle', 'text' => '<strong>Mitglieder Beitrag - Aktive / Frauen</strong><br>Produktcode: MTG-AKT-FRA'],
            ['type' => 'KbPositionText', 'text' => 'Zeitraum: 01.07.2024 - 30.06.2025'],
            ['type' => 'KbPositionArticle', 'text' => 'Familienrabatt 2. Kind'],
        ]);
        self::assertSame('contribution', $r['category']);
        self::assertSame('2024/2025', $r['season']);
        self::assertTrue($r['contribution']);
        self::assertSame([], $r['reviews']);
    }

    public function test_calendar_year_is_not_guessed_and_accepts_only_explicit_operator_policy(): void
    {
        $c = new ImportedInvoiceClassifier;
        $p = [['type' => 'KbPositionCustom', 'text' => 'Passivbeitrag SV Sissach. Zeitraum 01.01.2020 - 31.12.20']];
        $r = $c->classify('Passivbeitrag 2020', $p);
        self::assertSame('contribution', $r['category']);
        self::assertNull($r['season']);
        self::assertSame(2020, $r['calendar_year']);
        self::assertSame('2020/2021', $c->classify('Passivbeitrag 2020', $p, 'starting')['season']);
        self::assertSame('2019/2020', $c->classify('Passivbeitrag 2020', $p, 'ending')['season']);
        self::assertNull($c->classify('Passivbeitrag 2020', $p, 'separate')['season']);
    }

    public function test_passive_calendar_year_requires_matching_explicit_period_and_separate_policy(): void
    {
        $c = new ImportedInvoiceClassifier;
        $p = [['type' => 'KbPositionCustom', 'text' => 'Passivbeitrag 01.01.2020 - 31.12.2020']];
        $r = $c->classify('Passivbeitrag 2020', $p, 'separate');
        self::assertTrue($r['calendar_verified']);
        self::assertNull($r['season']);
        self::assertSame([], $r['reviews']);
        self::assertContains('verified_passive_calendar_year', $r['evidence']);
        self::assertFalse($c->classify('Passivbeitrag 2020', $p)['calendar_verified']);
        foreach (['Passivbeitrag 2021', 'Passivbeitrag 2020/2021', 'Passivbeitrag'] as $title) {
            self::assertFalse($c->classify($title, $p, 'separate')['calendar_verified']);
        }
        $p[] = ['type' => 'KbPositionText', 'text' => '01.07.2020 - 30.06.2021'];
        self::assertFalse($c->classify('Passivbeitrag 2020', $p, 'separate')['calendar_verified']);
    }

    public function test_exact_passive_title_can_confirm_a_calendar_year_without_using_the_issue_date(): void
    {
        $c = new ImportedInvoiceClassifier;
        $r = $c->classify('Passivbeitrag 2023', [], 'separate');
        self::assertSame(2023, $r['calendar_year']);
        self::assertTrue($r['calendar_verified']);
        self::assertNull($r['season']);
        self::assertContains('passive_calendar_title_policy', $r['evidence']);
        self::assertFalse($c->classify('Passivbeitrag', [], 'separate')['calendar_verified']);
        self::assertFalse($c->classify('Passivbeitrag 2023', [])['calendar_verified']);
    }

    public function test_mixed_and_unknown_positions_are_not_silently_charged_as_membership(): void
    {
        $c = new ImportedInvoiceClassifier;
        $r = $c->classify('Beitragsrechnung 2025', [['type' => 'KbPositionArticle', 'text' => 'Mitgliedsbeitrag'], ['type' => 'KbPositionCustom', 'text' => 'Busse']]);
        self::assertNull($r['category']);
        self::assertFalse($r['contribution']);
        self::assertContains('mixed_categories', $r['reviews']);
        $r = $c->classify('Beitrag Saison', [['type' => 'KbPositionArticle', 'text' => 'Mitgliedsbeitrag'], ['type' => 'KbPositionCustom', 'text' => 'Unbekannte Leistung']]);
        self::assertNull($r['category']);
    }

    public function test_service_types_and_partial_seasons_are_recognised_without_using_issue_dates(): void
    {
        $c = new ImportedInvoiceClassifier;
        foreach (['Rechnung Strafverfügungen' => 'fine', 'Verrechnung Initialen Trainerset' => 'kit', 'Merchandising' => 'merchandise', 'Verrechnung Miete Kunstrasen' => 'other'] as $title => $kind) {
            self::assertSame($kind, $c->classify($title, [])['category']);
        }
        self::assertSame('2023/2024', $c->classify('Beitrag Rückrunde 23/24', [])['season']);
        self::assertSame('2023/2024', $c->classify('Mitgliedsbeitrag', [['type' => 'KbPositionText', 'text' => '01.01.2024 - 30.06.2024']])['season']);
        self::assertNull($c->classify('Beitragsrechnung 2024', [])['season']);
        self::assertNull($c->classify('Bussen Spielbetrieb 08/09 2025', [])['season']);
    }

    public function test_conflicting_and_invalid_periods_are_reported(): void
    {
        $c = new ImportedInvoiceClassifier;
        $r = $c->classify('Beitrag Saison 2024/2025', [['type' => 'KbPositionText', 'text' => 'Zeitraum: 01.07.2023 - 30.06.2024']]);
        self::assertNull($r['season']);
        self::assertContains('conflicting_periods', $r['reviews']);
        self::assertContains('invalid_period', $c->classify('Beitragsrechnung', [['type' => 'KbPositionText', 'text' => '31.02.2024 - 30.06.2024']])['reviews']);
    }

    public function test_membership_registration_fees_do_not_turn_the_entire_summary_line_into_dues(): void
    {
        $c = new ImportedInvoiceClassifier;
        $r = $c->classify('Beitragsrechnung 2024', [['type' => 'KbPositionArticle', 'text' => 'Mitgliedsbeitrag'], ['type' => 'KbPositionCustom', 'text' => 'Passanmeldung Junioren']]);
        self::assertSame('contribution', $r['category']);
        self::assertFalse($r['contribution']);
        self::assertSame(1, $r['ancillary_positions']);
        self::assertSame('2024/2025', $c->classify('Beitragsrechnung 2024', [], null, true)['season']);
        self::assertNull($c->classify('Beitragsrechnung 2024', [['type' => 'KbPositionText', 'text' => '01.07.2024 - 30.06.2024']], null, true)['season']);
        self::assertSame('2023/2024', $c->classify('Beitragsrechnung 2024', [['type' => 'KbPositionText', 'text' => '01.07.2023 - 30.06.2024']], null, true)['season']);
    }
}
