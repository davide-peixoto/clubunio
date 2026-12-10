<?php
namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\{MobileModuleRelease,Account};
use App\ClubUnio\Services\{MobileModuleReleases,MobileModuleSettings,AccountAdministrationService};
use Filament\Facades\Filament;
use Filament\Forms\Components\{Select,Textarea,Hidden,DateTimePicker};
use Filament\Actions\{CreateAction,EditAction,Action};
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class MobileModuleReleaseResource extends CatalogResource
{
    protected static ?string $model=MobileModuleRelease::class;
    protected static ?string $modelLabel='app-modules.singular';
    protected static ?string $pluralModelLabel='app-modules.title';
    protected static ?string $tenantRelationshipName='mobileModuleReleases';
    protected static ?string $recordTitleAttribute='module_key';
    public static function getNavigationGroup(): ?string {return trans('app-modules.navigation');}
    public static function canViewAny(): bool {
        $a=Filament::auth()->user();$t=Filament::getTenant();
        return $a&&$t&&app(MobileModuleReleases::class)->enabled()&&app(MobileModuleReleases::class)->ready()&&app(AccountAdministrationService::class)->allowed($a,$t);
    }
    public static function canCreate(): bool {return static::canViewAny();}
    public static function canEdit(Model $record): bool {return static::canViewAny()&&(int)$record->tenant_id===(int)Filament::getTenant()->id;}
    private static function accounts(string $search='', ?array $ids=null): array {
        return DB::connection('clubunio')->table('clubora.accounts as a')->join('clubora.tenant_accounts as m','m.account_id','=','a.id')
            ->where('m.tenant_id',Filament::getTenant()->id)->where('a.active',true)->where('a.api_only',false)
            ->when($search!=='',fn($q)=>$q->where(fn($q)=>$q->where('a.display_name','like','%'.$search.'%')->orWhere('a.username','like','%'.$search.'%')))
            ->when($ids!==null,fn($q)=>$q->whereIn('a.id',$ids))
            ->orderBy('a.display_name')->limit($ids===null?50:200)->get(['a.id','a.display_name','a.username'])
            ->mapWithKeys(fn($a)=>[$a->id=>$a->display_name.' · '.$a->username])->all();
    }
    private static function userSelect(string $name): Select {
        return Select::make($name)->label(trans('app-modules.'.($name==='account_ids'?'accounts':'user')))->searchable()
            ->getSearchResultsUsing(fn(string $search)=>static::accounts($search))
            ->getOptionLabelUsing(fn($value)=>static::accounts('',[$value])[$value]??null)
            ->getOptionLabelsUsing(fn(array $values)=>static::accounts('',$values));
    }
    public static function form(Schema $schema): Schema {
        $scheduled = fn (Get $get) => $get('module_key') === 'Penalty' && in_array($get('mode'), ['all', 'pilot'], true);
        return $schema->components([
            Select::make('module_key')->label(trans('app-modules.module'))->options(array_map(fn($name)=>__($name),MobileModuleReleases::MODULES))->required()->live(),
            Select::make('mode')->label(trans('app-modules.mode'))->options(['off'=>trans('app-modules.off'),'pilot'=>trans('app-modules.pilot'),'all'=>trans('app-modules.all')])->default('off')->required()->live(),
            DateTimePicker::make('starts_at')->label(trans('app-modules.starts_at'))
                ->timezone('Europe/Zurich')->seconds(false)->visible($scheduled)->required($scheduled),
            DateTimePicker::make('ends_at')->label(trans('app-modules.ends_at'))
                ->timezone('Europe/Zurich')->seconds(false)->visible($scheduled)->required($scheduled)->after('starts_at'),
            Select::make('roles')->label(trans('app-modules.roles'))->multiple()->default([])->options(collect(['admin','office','technical_lead','trainer','member','parent','player','profile'])->mapWithKeys(fn($role)=>[$role=>trans('app-modules.'.$role)])->all()),
            Select::make('profile_ids')->label(trans('app-modules.profiles'))->multiple()->default([])->options(fn()=>DB::connection('clubunio')->table('clubora.access_profiles')->where('tenant_id',Filament::getTenant()->id)->where('active',true)->pluck('name','id')->all()),
            static::userSelect('account_ids')->multiple()->default([]),
            Textarea::make('reason')->label(trans('app-modules.reason'))->required()->minLength(10)->maxLength(500),
            Hidden::make('revision')->default(0),
        ]);
    }
    public static function table(Table $table): Table {
        $save=fn($record,$data,$livewire)=>FormMutation::run($livewire,fn()=>app(MobileModuleReleases::class)->save(Filament::auth()->user(),Filament::getTenant(),$record?->id,$data));
        return $table->columns([
            TextColumn::make('module_key')->label(trans('app-modules.module'))->formatStateUsing(fn($state)=>__(MobileModuleReleases::MODULES[$state]??$state)),
            TextColumn::make('mode')->label(trans('app-modules.mode'))->formatStateUsing(fn($state)=>trans('app-modules.'.$state)),
            TextColumn::make('ends_at')->label(trans('app-modules.ends_at'))->dateTime('d.m.Y H:i', 'Europe/Zurich'),
            TextColumn::make('revision')->label(trans('app-modules.revision')),
        ])->headerActions([CreateAction::make()->using(fn($data,$livewire)=>$save(null,$data,$livewire))])->recordActions([
            EditAction::make()->using(fn($record,$data,$livewire)=>$save($record,$data,$livewire)),
            Action::make('preview')->label(trans('app-modules.preview'))->schema([static::userSelect('account')->required()])
                ->action(function($record,$data){
                    abort_unless(static::canEdit($record),403);
                    $t=Filament::getTenant();$a=Account::whereKey($data['account'])->where('active',true)->firstOrFail();
                    abort_unless(DB::connection('clubunio')->table('clubora.tenant_accounts')->where('tenant_id',$t->id)->where('account_id',$a->id)->exists(),403);
                    $visible=in_array($record->module_key,app(MobileModuleSettings::class)->visibleKeys($a,$t),true);
                    \Filament\Notifications\Notification::make()->title(trans('app-modules.'.($visible?'visible':'hidden')))->body(trans('app-modules.preview_note'))->send();
                }),
        ]);
    }
    public static function getPages(): array {return ['index'=>MobileModuleReleaseResource\Pages\ManageRecords::route('/')];}
}
