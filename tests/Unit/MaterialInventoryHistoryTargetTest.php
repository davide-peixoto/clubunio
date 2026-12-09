<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class MaterialInventoryHistoryTargetTest extends TestCase
{
    public function test_production_requires_explicit_review_and_exact_identity(): void
    {
        require_once dirname(__DIR__, 2).'/tools/material-inventory-stage-history.php';
        $args=['prod','pgsql','clubunio_prod','clubunio_prod_app','clubunio.tenants','https://app.clubunio.com'];
        foreach ([false, true] as $review) {
            foreach ([null, 2, 3, 5] as $change) {
                $candidate=$args;if($change!==null)$candidate[$change]='wrong';
                try { \MaterialInventoryStageHistory::assertTarget(...[...$candidate,$review]);$accepted=true; }
                catch (\LogicException) { $accepted=false; }
                self::assertSame($review && $change===null,$accepted);
            }
        }
        \MaterialInventoryStageHistory::assertTarget('stage','pgsql','clubunio_stage','clubunio_stage_app','clubunio.tenants','https://stage.clubunio.com');
    }
}
