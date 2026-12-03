<?php
namespace Tests\Unit;

use App\ClubUnio\Mobile\MobileAdmissionDocumentation;
use PHPUnit\Framework\TestCase;

class MobileAdmissionDocumentationTest extends TestCase
{
    public function test_personal_contract_documents_all_process_operations_and_guards(): void
    {
        $spec=(new MobileAdmissionDocumentation)->specification();
        self::assertSame('3.0.3',$spec['openapi']);
        self::assertCount(6,$spec['paths']);
        self::assertSame([['personalBearer'=>[]]],$spec['security']);
        foreach($spec['paths'] as $methods)foreach($methods as $operation) {
            self::assertSame(['tenant','registration'],array_slice(array_column($operation['parameters'],'name'),0,2));
            foreach(['401','403','404','422','503'] as $status)self::assertArrayHasKey($status,$operation['responses']);
        }
        self::assertFalse($spec['components']['schemas']['Transition']['additionalProperties']);
        self::assertContains('registration_revision',$spec['components']['schemas']['Feedback']['required']);
        self::assertContains('trial_revision',$spec['components']['schemas']['Feedback']['required']);
        self::assertContains('process_revision',$spec['components']['schemas']['Contribution']['required']);
        self::assertStringContainsString('manual',$spec['info']['description']);
    }
}
