<?php

namespace Tests\Feature;

use App\ClubUnio\Resources\MemberResource;
use App\ClubUnio\Resources\MemberResource\Pages\ListMembers;
use App\ClubUnio\Resources\MemberResource\Pages\ViewMember;
use Filament\Tables\Table;
use Tests\TestCase;

class MemberInvoiceContactUiTest extends TestCase
{
    public function test_member_list_does_not_offer_separate_parent_billing_contact_assignment(): void
    {
        $table = MemberResource::table(Table::make(new ListMembers));

        $this->assertSame(['view', 'edit'], array_keys($table->getFlatRecordActions()));
    }

    public function test_member_dossier_has_an_erpnext_address_action_without_a_separate_contact_assignment(): void
    {
        $actions = (new \ReflectionMethod(ViewMember::class, 'getHeaderActions'))->invoke(new ViewMember);

        $this->assertSame(
            ['sfvMember', 'timeline', 'bexioMemberContact', 'erpnextMemberSync', 'erpnextRepresentativeAddress', 'edit'],
            array_map(fn ($action) => $action->getName(), $actions),
        );
    }
}
