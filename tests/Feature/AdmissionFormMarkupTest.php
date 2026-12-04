<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Tenant;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdmissionFormMarkupTest extends TestCase
{
    public static function languages(): array { return [['de'], ['en']]; }

    #[DataProvider('languages')]
    public function test_trial_form_keeps_native_mobile_inputs_revisions_timezone_and_escaped_notes(string $locale): void
    {
        app()->setLocale($locale);
        $html=view('clubunio.portal.registration-trial-form',[
            'tenant'=>(new Tenant)->forceFill(['id'=>1,'slug'=>'synthetic']),
            'facts'=>['registration_id'=>42,'registration_revision'=>8,'process'=>['revision'=>5],
                'options'=>['trial'=>['attended'=>trans('registration_process.trial.attended')]]],
            'trial'=>['id'=>17,'revision'=>3,'team_event_id'=>null,'starts_at'=>'2026-12-02T17:00:00Z',
                'ends_at'=>'2026-12-02T18:00:00Z','state'=>'attended','notes'=>'</textarea><script>unsafe()</script>'],
        ])->render();
        $dom=new DOMDocument;
        $previous=libxml_use_internal_errors(true);
        try { $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html); }
        finally { libxml_clear_errors();libxml_use_internal_errors($previous); }
        $xpath=new DOMXPath($dom);
        $this->assertSame(0,$xpath->query('//script')->length);
        $this->assertSame('post',$xpath->query('//form')->item(0)->getAttribute('method'));
        foreach (['revision'=>'5','registration_revision'=>'8','trial_id'=>'17','trial_revision'=>'3'] as $name=>$value) {
            $input=$xpath->query('//input[@name="'.$name.'"]')->item(0);
            $this->assertSame('hidden',$input->getAttribute('type'));
            $this->assertSame($value,$input->getAttribute('value'));
        }
        foreach (['starts_at'=>'2026-12-02T18:00:00','ends_at'=>'2026-12-02T19:00:00'] as $name=>$value) {
            $input=$xpath->query('//input[@name="'.$name.'"]')->item(0);
            $this->assertSame('datetime-local',$input->getAttribute('type'));
            $this->assertTrue($input->hasAttribute('required'));
            $this->assertSame($value,$input->getAttribute('value'));
        }
        $this->assertSame('</textarea><script>unsafe()</script>',$xpath->query('//textarea[@name="notes"]')->item(0)->textContent);
        $this->assertSame(trans('Speichern'),trim($xpath->query('//button[@type="submit"]')->item(0)->textContent));
        $this->assertStringNotContainsString('registration_process.',$html);
    }
}
