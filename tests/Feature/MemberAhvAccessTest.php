<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Member;
use App\ClubUnio\Services\MemberAhvAccess;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class MemberAhvAccessTest extends TestCase
{
    public function test_full_number_is_formatted_without_masking(): void
    {
        $this->assertSame('756.0000.0000.02', MemberAhvAccess::decrypt(Crypt::encryptString('7560000000002')));
        $this->assertSame('756.0000.0000.02', MemberAhvAccess::decrypt(Crypt::encryptString('756.0000.0000.02')));
    }

    public function test_missing_and_unreadable_values_are_distinct_in_both_languages(): void
    {
        $this->assertNull(MemberAhvAccess::decrypt(null));$this->assertNull(MemberAhvAccess::decrypt(''));
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertSame(trans('association.unreadable'), MemberAhvAccess::decrypt('invalid-ciphertext'));
            $this->assertStringNotContainsString('association.', MemberAhvAccess::decrypt('invalid-ciphertext'));
        }
    }

    public function test_plaintext_is_not_added_to_normal_member_serialization(): void
    {
        $m=(new Member)->forceFill(['ahv_encrypted'=>Crypt::encryptString('7560000000002')]);
        $this->assertArrayNotHasKey('ahv_encrypted',$m->toArray());$this->assertArrayNotHasKey('AHVNummer',$m->toArray());
    }

    public function test_null_actor_or_tenant_fails_closed_without_querying(): void
    {
        $query=app(MemberAhvAccess::class)->scope(null,null);
        $this->assertStringContainsString('1=0',$query->toSql());
    }
}
