<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Country;
use App\ClubUnio\Models\Expense;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\MemberBankAccount;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioPayloadBuilder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BexioExpensePaymentTest extends TestCase
{
    public function test_only_the_approved_export_includes_the_selected_expense_bank_account(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->statement('CREATE TABLE clubora.tenant_settings (tenant_id INTEGER, area TEXT, key TEXT, encrypted_value TEXT)');
        foreach (['BEXIO_BANK_ACCOUNT_ID' => '11', 'BEXIO_BILL_CONTACT_PARTNER_ID' => '2', 'BEXIO_BILL_DUE_DAYS' => '30'] as $key => $value) {
            $db->table('clubora.tenant_settings')->insert(['tenant_id' => 1, 'area' => 'bexio', 'key' => $key,
                'encrypted_value' => Crypt::encryptString($value)]);
        }

        $tenant = (new Tenant)->forceFill(['id' => 1]);
        $expense = (new Expense)->forceFill(['id' => 941, 'tenant_id' => 1, 'member_id' => 8, 'bank_account_id' => 5,
            'payment_released_on' => '2026-12-18']);
        $member = (new Member)->forceFill(['id' => 8, 'tenant_id' => 1, 'bexio_contact_id' => 123, 'first_name' => 'Test',
            'last_name' => 'Recipient', 'street' => 'Teststrasse', 'house_number' => '2a', 'postal_code' => '4450', 'city' => 'Sissach']);
        $member->setRelation('country', (new Country)->forceFill(['tenant_id' => 1, 'active' => true, 'code' => 'CH']));
        $expense->setRelation('member', $member);
        $account = (new MemberBankAccount)->forceFill(['id' => 5, 'tenant_id' => 1, 'member_id' => 8, 'active' => true,
            'iban_encrypted' => Crypt::encryptString('ch93 0076 2011 6238 5295 7')]);
        $expense->setRelation('bankAccount', $account);

        Http::preventStrayRequests();
        $this->travelTo(now('Europe/Zurich')->setDate(2026, 12, 19));
        $builder = app(BexioPayloadBuilder::class);
        $positions = [['description' => 'Fixture', 'account' => 4000, 'net' => 12900]];
        $request = $builder->build($tenant, $expense, $positions, 12900, approvalHandoff: true);
        $this->assertSame('/4.0/purchase/bills', $request['path']);
        $this->assertSame([
            'type' => 'IBAN', 'iban' => 'CH9300762011623852957', 'bank_account_id' => 11,
            'execution_date' => '2026-12-21', 'amount' => 129, 'salary_payment' => false,
            'name' => 'Test Recipient', 'street' => 'Teststrasse', 'house_no' => '2a', 'postcode' => '4450',
            'city' => 'Sissach', 'country_code' => 'CH',
        ], $request['payload']['payment']);
        $this->assertArrayNotHasKey('payment', $builder->build($tenant, $expense, $positions, 12900)['payload']);
        $this->travelBack();

        $account->member_id = 9;
        $this->expectException(ValidationException::class);
        $builder->build($tenant, $expense, $positions, 12900, approvalHandoff: true);
    }
}
