<?php

use App\ClubUnio\Models\Member;
use App\ClubUnio\Resources\RepresentativeFields;
use App\ClubUnio\Services\{ParentAccessPolicy, RepresentativeService};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection('clubunio');
$db->beginTransaction();
try {
    $db->statement('SET TRANSACTION READ ONLY');
    $identity = $db->selectOne('SELECT current_database() AS db, current_user AS role');
    if ($identity->db !== 'clubunio_prod' || $identity->role !== 'clubunio_prod_app') {
        throw new LogicException('Unexpected native database or role');
    }
    $policy = app(ParentAccessPolicy::class);
    $rights = [...RepresentativeService::RIGHTS, 'legacy'];
    $synthetic = $db->query()->fromRaw("(VALUES
        (1, (now() AT TIME ZONE 'Europe/Zurich')::date - interval '17 years', true, false),
        (2, (now() AT TIME ZONE 'Europe/Zurich')::date - interval '18 years', true, false),
        (3, (now() AT TIME ZONE 'Europe/Zurich')::date - interval '17 years', false, false),
        (4, (now() AT TIME ZONE 'Europe/Zurich')::date + interval '2 days', true, false),
        (5, NULL, true, false),
        (6, (now() AT TIME ZONE 'Europe/Zurich')::date - interval '30 years', false, true)
    ) AS r(id, birth_date, is_legal, right_view)");
    $policy->scopeRepresentativeRights($synthetic, 'view', 'r.birth_date');
    if ($synthetic->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all() !== [1, 6]) {
        throw new LogicException('Native age or manual-right boundary failed');
    }

    $links = $db->table('clubunio.account_member_links as link')
        ->join('clubunio.members as member', fn ($j) => $j->on('member.id', '=', 'link.member_id')->on('member.tenant_id', '=', 'link.tenant_id'))
        ->join('clubunio.member_representatives as representative', 'representative.id', '=', 'link.representative_id')
        ->where('representative.is_legal', true);
    $minorLinks = (clone $links)->whereRaw("member.birth_date + interval '18 years' > CAST(? AS date)", [now('Europe/Zurich')->toDateString()]);
    $view = clone $minorLinks;
    $policy->scope($view, 'link', 'member', 'view');
    $count = $view->count();
    if ($count < 1) throw new LogicException('No eligible minor links for readback');
    foreach ($rights as $right) {
        $query = clone $minorLinks;
        $policy->scope($query, 'link', 'member', $right);
        if ($query->count() !== $count) throw new LogicException('Bound representative rights differ');
    }
    $row = $view->first(['link.*']);
    $member = Member::where('tenant_id', $row->tenant_id)->findOrFail($row->member_id);
    foreach ($rights as $right) {
        if (! $policy->effective($row, $member, $right)) throw new LogicException('Object policy differs from SQL scope');
    }
    $foreign = clone $row;
    $foreign->tenant_id = -1;
    if ($policy->effective($foreign, $member, 'billing')) throw new LogicException('Foreign dossier accepted');
    $livewire = new class extends Livewire\Component implements Filament\Schemas\Contracts\HasSchemas {
        use Filament\Schemas\Concerns\InteractsWithSchemas;
    };
    foreach (['de', 'en'] as $locale) {
        $app->setLocale($locale);
        $fields = RepresentativeFields::office(new App\ClubUnio\Models\Tenant);
        $firstRight = collect($fields)->first(fn ($field) => $field->getName() === 'right_view');
        if (! $firstRight) throw new LogicException('View right switch missing');
        $schema = Filament\Schemas\Schema::make($livewire)->components([$firstRight]);
        $text = $schema->getComponents()[0]
            ->getChildSchema(Filament\Forms\Components\Toggle::BELOW_CONTENT_SCHEMA_KEY)
            ->getComponents()[0]->getContent();
        if ($text !== trans('representatives.automatic_minor_rights') || $text === 'representatives.automatic_minor_rights') {
            throw new LogicException('Translated form notice missing');
        }
    }
    echo json_encode(['read_only' => true, 'eligible_minor_links' => $count, 'checks' => 17], JSON_THROW_ON_ERROR);
} finally {
    $db->rollBack();
}
