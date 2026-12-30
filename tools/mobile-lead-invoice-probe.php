<?php
// Read-only native regression for an existing club with active lead assignments.
// Run from the Laravel root, passing the tenant slug as the first argument.
use App\ClubUnio\Mobile\{MobileAccess, MobileMemberData, MobileInvoiceController, MobileSeasonScope};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{MemberAccessService, InvoiceAccessService};
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = DB::connection('clubunio');
$db->beginTransaction();
$db->statement('SET TRANSACTION READ ONLY');
function ensureLeadCheck($condition, $reason) {
    if (! $condition) throw new RuntimeException($reason);
}
try {
    $tenant = Tenant::where('slug', $argv[1] ?? 'sv-sissach')->firstOrFail();
    request()->attributes->set('mobile.season_scope', true);
    $season = app(MobileSeasonScope::class)->current($tenant)->id;
    $access = app(MobileAccess::class);
    $members = app(MemberAccessService::class);
    $ids = $db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)
        ->where('role', 'technical_lead')->select('account_id');
    $checks = [];
    foreach (Account::whereIn('id', $ids)->where('active', true)->get() as $actor) {
        if (! $access->canEnter($actor, $tenant) || $access->canViewAllInvoices($actor, $tenant)) continue;
        $teams = $members->responsibleTeams($actor, $tenant);
        $players = $db->table('clubora.team_players as p')
            ->join('clubora.team_seasons as ts','ts.id','=','p.team_season_id')
            ->where('p.tenant_id',$tenant->id)->where('ts.tenant_id',$tenant->id)
            ->where('p.active',true)->where('ts.season_id',$season)->whereIn('ts.id',$teams);
        $own = $members->represented($actor,$tenant,false,'billing')->select('clubora.members.id');
        $eligible = app(InvoiceAccessService::class)->visible($actor,$tenant)->where('season_id',$season)
            ->whereIn('member_id',(clone $players)->select('p.member_id'))->whereNotIn('member_id',$own);
        $row = (clone $eligible)->orderByRaw('bexio_invoice_id is null')->first();
        if (! $row) continue;
        $id = (int) $row->member_id;
        $team = (int) (clone $players)->where('p.member_id',$id)->value('p.team_season_id');
        $detail = app(MobileMemberData::class)->details($actor,$tenant,$id,$team);
        ensureLeadCheck($detail['CanReadInvoices'] && !$detail['ContactOnly'] && !$detail['CanEdit']
            && !$detail['CanReadIdCard'] && !$detail['CanReadDocuments'] && !isset($detail['Representatives']), 'card');
        $list = function ($member, $history) use ($actor,$tenant) {
            $request = Illuminate\Http\Request::create('/','GET',['member_id'=>$member,'history'=>$history]);
            $request->attributes->add(['mobile.actor'=>$actor,'mobile.tenant'=>$tenant]);
            return app(MobileInvoiceController::class)->index($request)->getData(true)['data'];
        };
        foreach ([0,1] as $history) {
            $page = $list($id,$history);
            ensureLeadCheck($page['total'] > 0 && count($page['rows']) > 0, 'empty');
            foreach ($page['rows'] as $item) {
                ensureLeadCheck($item['member_id']===$id && (int)$item['season_id']===(int)$season
                    && $item['payment']['available']===false && $item['payment']['eligible']===false, 'scope');
            }
        }
        ensureLeadCheck($access->pdfInvoice($actor,$tenant,$row->id)->id===$row->id, 'pdf');
        try {
            $access->invoice($actor,$tenant,$row->id);
            throw new RuntimeException('payment allowed');
        } catch (ModelNotFoundException) {}
        $foreign = $db->table('clubora.invoices')->where('tenant_id',$tenant->id)->where('season_id',$season)
            ->where('active',true)->whereNotNull('member_id')->whereNotIn('member_id',$own)
            ->whereNotIn('member_id',(clone $players)->select('p.member_id'))->first();
        ensureLeadCheck($foreign && $list($foreign->member_id,1)['total']===0, 'foreign list');
        $old = $db->table('clubora.invoices')->where('tenant_id',$tenant->id)->where('member_id',$id)
            ->where('season_id','<>',$season)->where('active',true)->first();
        foreach (array_filter([$foreign,$old]) as $denied) {
            try {
                $access->pdfInvoice($actor,$tenant,$denied->id);
                throw new RuntimeException('foreign or historical PDF allowed');
            } catch (ModelNotFoundException) {}
        }
        $checks[] = ['teams'=>count($teams),'eligible'=>$eligible->count(),'old_pdf_checked'=>(bool)$old];
    }
    ensureLeadCheck(count($checks)>0,'no eligible sample');
    echo json_encode(['status'=>'ok','checks'=>$checks]);
} finally {
    $db->rollBack();
}
