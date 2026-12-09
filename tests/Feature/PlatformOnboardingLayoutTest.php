<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class PlatformOnboardingLayoutTest extends TestCase
{
    private function renderWorkspace(array $errors = [], array $old = [], ?array $preview = null, ?object $onboarding = null): \DOMXPath
    {
        $session = app('session')->driver();
        $session->flush();
        $session->put('_old_input', $old);
        request()->setLaravelSession($session);
        $bag = (new ViewErrorBag)->put('default', new MessageBag($errors));
        // Render this owned workspace without coupling these checks to the shell.
        $source = file_get_contents(resource_path('views/clubunio/platform/onboarding.blade.php'));
        $source = str_replace(["@extends('clubunio.platform.layout')", "@section('content')", '@endsection'], '', $source);
        $html = Blade::render($source, [
            'tenant' => (object) ['id' => 10, 'name' => 'Synthetic club', 'slug' => 'synthetic-club'],
            'onboarding' => $onboarding, 'imports' => collect(), 'preview' => $preview, 'errors' => $bag,
            'evidence' => ['administrator' => true, 'package' => false, 'lookups' => false, 'domains' => false, 'imports' => 0],
        ]);
        $document = new \DOMDocument;
        $prior = libxml_use_internal_errors(true);
        try { $document->loadHTML('<?xml encoding="UTF-8">'.$html); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($prior); }
        return new \DOMXPath($document);
    }

    public function test_default_workspace_prioritises_setup_and_keeps_advanced_forms_collapsed(): void
    {
        $xpath = $this->renderWorkspace();
        $this->assertSame(1, $xpath->query('//details[@id="onboarding-setup" and @open]')->length);
        $this->assertSame(0, $xpath->query('//details[@id="onboarding-migration" and @open]')->length);
        $this->assertSame(6, $xpath->query('//ol[contains(@class,"cu-platform-stepper")]/li')->length);
        $this->assertSame(1, $xpath->query('//ol[contains(@class,"cu-platform-stepper")]/li[@aria-current="step"]')->length);
        $this->assertSame(4, $xpath->query('//form/input[@name="_token"]')->length);
        $this->assertSame(1, $xpath->query('//form/input[@name="revision"]')->length);
        $this->assertSame(0, $xpath->query('//details[@open]//input[@name="headers"]')->length);
    }

    public function test_mapping_errors_reveal_workspace_and_preserve_the_entered_mapping(): void
    {
        $xpath = $this->renderWorkspace(['mapping.name' => ['Invalid column']], ['kind' => 'teams', 'mapping' => ['name' => 99]]);
        $this->assertSame(1, $xpath->query('//details[@id="onboarding-migration" and @open]')->length);
        $this->assertSame(1, $xpath->query('//input[@name="mapping[name]" and @value="99" and @aria-invalid="true"]/ancestor::details[contains(@class,"cu-platform-disclosure") and @open]')->length);
        $this->assertSame(1, $xpath->query('//form[contains(@action,"/imports")]//select[@name="kind"]/option[@value="teams" and @selected]')->length);
    }

    public function test_ai_errors_reveal_required_fields_without_losing_user_input(): void
    {
        $xpath = $this->renderWorkspace(['confirmed' => ['Confirmation required']], ['kind' => 'teams', 'headers' => 'Source, Team']);
        $this->assertSame(1, $xpath->query('//details[@id="onboarding-migration" and @open]')->length);
        $this->assertSame(1, $xpath->query('//input[@name="headers" and @value="Source, Team"]/ancestor::details[contains(@class,"cu-platform-disclosure") and @open]')->length);
    }

    public function test_cleared_step_checkboxes_are_not_restored_after_a_contact_error(): void
    {
        $xpath = $this->renderWorkspace(['contact_email' => ['Invalid email']], ['revision' => 1, 'contact_email' => 'invalid'], null,
            (object) ['revision' => 1, 'checklist' => '["contacts","branding"]']);
        $this->assertSame(0, $xpath->query('//input[@name="steps[]" and @checked]')->length);
        $this->assertSame(1, $xpath->query('//details[@id="onboarding-setup" and @open]')->length);
        $this->assertSame(1, $xpath->query('//input[@name="contact_email" and @value="invalid" and @aria-invalid="true"]')->length);
    }

    public function test_invalid_preview_is_visible_and_cannot_be_applied(): void
    {
        $preview = ['batch' => (object) ['id' => '00000000-0000-4000-8000-000000000001', 'kind' => 'teams', 'status' => 'preview'],
            'rows' => [['number' => 2, 'data' => ['external_id' => 'team-1', 'name' => '<script>unsafe</script>'], 'errors' => ['Duplicate reference']]]];
        $xpath = $this->renderWorkspace([], [], $preview);
        $this->assertSame(1, $xpath->query('//details[@id="onboarding-migration" and @open]')->length);
        $this->assertSame(1, $xpath->query('//form[contains(@action,"/apply")]//button[@disabled]')->length);
        $this->assertSame(5, $xpath->query('//form/input[@name="_token"]')->length);
        $this->assertSame(1, $xpath->query('//td/ul/li[contains(text(),"Duplicate reference")]')->length);
        $this->assertSame(0, $xpath->query('//script')->length);
    }
}
