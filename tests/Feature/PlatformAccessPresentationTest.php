<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\OwnerSupport;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\{MessageBag, ViewErrorBag};
use Tests\TestCase;

class PlatformAccessPresentationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['clubunio-support.enabled' => false]);
        $session = app('session')->driver();
        $session->start();
        $session->put('_token', 'synthetic-presentation-token');
        request()->setLaravelSession($session);
        app('view')->share('errors', new ViewErrorBag);
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try { $document->loadHTML('<?xml encoding="utf-8" ?>'.$html); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        return new \DOMXPath($document);
    }

    private function support(int $id = 11): string
    {
        return view('clubunio.support.owner-launch', ['tenant' => (new Tenant)->forceFill(['id' => $id, 'name' => 'Synthetic club']),
            'accounts' => collect([(object) ['id' => 7, 'active' => true, 'display_name' => 'Synthetic <script>target</script>'],
                (object) ['id' => 8, 'active' => false, 'display_name' => 'Inactive target']])])->render();
    }

    public function test_support_fields_are_in_a_closed_native_dialog_with_accessible_launch_and_preserved_post(): void
    {
        foreach (['de','en'] as $locale) {
            app()->setLocale($locale);
            $html = $this->support();
            $xpath = $this->xpath($html);
            $this->assertSame(1, $xpath->query('//button[@data-platform-dialog-open="cu-support-dialog-11" and @aria-controls="cu-support-dialog-11" and @aria-haspopup="dialog"]')->length);
            $this->assertSame(1, $xpath->query('//dialog[@id="cu-support-dialog-11" and @aria-labelledby="cu-support-11-title" and not(@open)]')->length);
            $this->assertSame(0, $xpath->query('//textarea[@name="reason" and not(ancestor::dialog)]')->length);
            $this->assertSame(1, $xpath->query('//dialog//textarea[@name="reason" and @minlength="10" and @maxlength="500" and @required and @autofocus]')->length);
            $this->assertSame(1, $xpath->query('//dialog//form[@method="post"]//input[@name="_token" and @value="synthetic-presentation-token"]')->length);
            $this->assertSame(2, $xpath->query('//dialog//button[@type="button" and @data-platform-dialog-close]')->length);
            $this->assertStringContainsString(route('clubunio.platform.owner-support.start', ['id' => 11]), $html);
            $this->assertStringContainsString(trans('owner_support.start'), $html);
            $this->assertStringNotContainsString('Inactive target', $html);
            $this->assertStringNotContainsString('<script>target</script>', $html);
            $this->assertStringNotContainsString('data-platform-dialog-auto-open', $html);
        }
    }

    public function test_validation_reopens_only_the_submitted_club_dialog_and_restores_safe_input(): void
    {
        session()->flashInput(['support_tenant_id' => '11', 'reason' => 'Synthetic <script>reason</script>', 'target_id' => '7']);
        app('view')->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['reason' => 'Synthetic validation error'])));
        $html = $this->support(11).$this->support(12);
        $xpath = $this->xpath($html);
        $this->assertSame(1, $xpath->query('//dialog[@id="cu-support-dialog-11" and @data-platform-dialog-auto-open]')->length);
        $this->assertSame(0, $xpath->query('//dialog[@id="cu-support-dialog-12" and @data-platform-dialog-auto-open]')->length);
        $this->assertSame(1, $xpath->query('//dialog[@id="cu-support-dialog-11"]//option[@value="7" and @selected]')->length);
        $this->assertSame(1, $xpath->query('//textarea[@id="cu-support-11-reason" and @aria-invalid="true"]')->length);
        $ids = [];
        foreach ($xpath->query('//*[@id]') as $element) $ids[] = $element->getAttribute('id');
        $this->assertSame($ids, array_values(array_unique($ids)), 'Dialogs for separate clubs must never repeat form or ARIA target IDs');
        $this->assertStringNotContainsString('<script>reason</script>', $html);
    }

    public function test_active_support_offers_only_its_existing_stop_action(): void
    {
        session()->put(OwnerSupport::KEY, ['id' => 'synthetic-session']);
        $html = $this->support();
        $xpath = $this->xpath($html);
        $this->assertSame(0, $xpath->query('//dialog')->length);
        $this->assertSame(0, $xpath->query('//textarea[@name="reason"]')->length);
        $this->assertSame(1, $xpath->query('//form[@method="post"]//button[@type="submit"]')->length);
        $this->assertStringContainsString(route('clubunio.platform.owner-support.stop'), $html);
    }

    private function accounts(): string
    {
        $rows = collect([
            (object) ['id' => 1, 'display_name' => 'Synthetic Owner', 'username' => 'owner@example.test', 'active' => true, 'platform_active' => true],
            (object) ['id' => 2, 'display_name' => 'Synthetic <script>Other</script>', 'username' => 'OTHER@example.test', 'active' => true, 'platform_active' => true],
            (object) ['id' => 3, 'display_name' => 'Synthetic inactive', 'username' => 'inactive@example.test', 'active' => false, 'platform_active' => false],
        ]);
        return view('clubunio.platform.users', ['actor' => (new Account)->forceFill(['id' => 1, 'display_name' => 'Synthetic Owner']),
            'rows' => new LengthAwarePaginator($rows, 3, 30, 1, ['path' => '/platform/users']), 'invites' => collect(),
            'mappedIds' => [1], 'invitesEnabled' => true])->render();
    }

    public function test_account_cards_preserve_self_protection_invitation_and_destructive_action_conditions(): void
    {
        foreach (['de','en'] as $locale) {
            app()->setLocale($locale);
            $html = $this->accounts();
            $xpath = $this->xpath($html);
            $this->assertSame(3, $xpath->query('//article[contains(@class,"owner-account-card")]')->length);
            $this->assertSame(0, $xpath->query('//article[@aria-labelledby="cu-platform-account-1-name"]//input[@name="operation" and (@value="remove" or @value="revoke")]')->length);
            $this->assertSame(1, $xpath->query('//article[@aria-labelledby="cu-platform-account-2-name"]//input[@name="operation" and @value="revoke"]')->length);
            $this->assertSame(1, $xpath->query('//article[@aria-labelledby="cu-platform-account-3-name"]//input[@name="operation" and @value="remove"]')->length);
            $this->assertSame(0, $xpath->query('//article[@aria-labelledby="cu-platform-account-3-name"]//input[@name="operation" and @value="rename"]')->length);
            $this->assertSame(1, $xpath->query('//input[@name="email" and @value="other@example.test"]')->length);
            $this->assertSame(1, $xpath->query('//input[@name="confirmed" and @required]')->length);
            $this->assertStringNotContainsString('<script>Other</script>', $html);
            $this->assertStringContainsString(trans('platform_accounts_ui.your_account'), $html);
            $this->assertSame(0, $xpath->query('//dialog[@id="cu-platform-account-create" and @open]')->length);
            foreach ($xpath->query('//form[@method="post"]') as $form) {
                $this->assertSame(1, (new \DOMXPath($form->ownerDocument))->query('.//input[@name="_token"]', $form)->length);
            }
        }
    }

    public function test_create_account_error_opens_dialog_without_repeating_passwords(): void
    {
        session()->flashInput(['username' => 'synthetic@example.test', 'display_name' => 'New account', 'reason' => 'Synthetic reason',
            'password' => 'must-never-render', 'password_confirmation' => 'must-never-render']);
        app('view')->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['username' => 'Synthetic validation error'])));
        $html = $this->accounts();
        $xpath = $this->xpath($html);
        $this->assertSame(1, $xpath->query('//dialog[@id="cu-platform-account-create" and @data-platform-dialog-auto-open]')->length);
        $this->assertSame(2, $xpath->query('//dialog//input[@type="password" and not(@value) and @autocomplete="new-password"]')->length);
        $this->assertStringNotContainsString('must-never-render', $html);
        $this->assertStringContainsString('synthetic@example.test', $html);
    }

    public function test_account_change_validation_reopens_only_the_target_card_and_operation_with_old_input(): void
    {
        foreach (['rename','revoke','remove'] as $operation) {
            session()->flashInput(['account_id' => '2', 'operation' => $operation, 'reason' => 'Synthetic <script>reason</script>',
                'display_name' => 'Corrected <script>name</script>']);
            app('view')->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['reason' => 'Synthetic reason validation error'])));
            $html = $this->accounts();
            $xpath = $this->xpath($html);
            $this->assertSame(1, $xpath->query('//article[@id="cu-platform-account-2"]//details[@open]')->length);
            $this->assertSame(0, $xpath->query('//article[@id="cu-platform-account-1" or @id="cu-platform-account-3"]//details[@open]')->length);
            $form = $xpath->query('//article[@id="cu-platform-account-2"]//form[input[@name="operation" and @value="'.$operation.'"]]')->item(0);
            $this->assertNotNull($form);
            $this->assertSame(1, $xpath->query('.//input[@name="reason"]', $form)->length);
            $this->assertSame('Synthetic <script>reason</script>', $xpath->query('.//input[@name="reason"]', $form)->item(0)->getAttribute('value'));
            $this->assertSame(1, $xpath->query('.//input[@name="account_id" and @value="2"]', $form)->length);
            $this->assertSame(1, $xpath->query('.//input[@name="reason" and @aria-invalid="true"]', $form)->length);
            $this->assertStringNotContainsString('<script>reason</script>', $html);
            if ($operation === 'rename') {
                $this->assertSame('Corrected <script>name</script>', $xpath->query('.//input[@name="display_name"]', $form)->item(0)->getAttribute('value'));
                $this->assertStringNotContainsString('<script>name</script>', $html);
            }
        }
    }

    public function test_invitation_validation_opens_only_its_target_and_keeps_explicit_recipient_confirmation(): void
    {
        session()->flashInput(['account_id' => '2', 'operation' => 'invite', 'email' => 'other@example.test', 'confirmed' => '0']);
        app('view')->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['confirmed' => 'Synthetic confirmation required'])));
        $xpath = $this->xpath($this->accounts());
        $this->assertSame(1, $xpath->query('//article[@id="cu-platform-account-2"]//details[@open]')->length);
        $this->assertSame(0, $xpath->query('//article[@id="cu-platform-account-1" or @id="cu-platform-account-3"]//details[@open]')->length);
        $form = $xpath->query('//article[@id="cu-platform-account-2"]//form[input[@name="operation" and @value="invite"]]')->item(0);
        $this->assertNotNull($form);
        $this->assertSame(1, $xpath->query('.//input[@name="confirmed" and @required and @aria-invalid="true" and not(@checked)]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="email" and @value="other@example.test"]', $form)->length);
    }
}
