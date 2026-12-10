<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\RepresentativeService;
use App\ClubUnio\Services\MemberBillingRecipientService;
use Filament\Forms\Components\{DatePicker, Hidden, Repeater, Select, TextInput, Toggle};
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;

final class RepresentativeFields
{
    public static function contact(Tenant $tenant): array
    {
        $fields = [Select::make('kind')->label(trans('representatives.kind'))->required()->default('person')
            ->options(['person' => trans('representatives.person'), 'organisation' => trans('representatives.organisation')]),
            TextInput::make('name')->label(trans('representatives.name'))->required()->maxLength(255),
            TextInput::make('contact_name')->label(trans('representatives.contact_name'))->maxLength(255),
            Select::make('relation_type_id')->label(trans('representatives.relation_type_id'))->required()
                ->options(fn () => app(RepresentativeService::class)->relationOptions($tenant)),
            TextInput::make('email')->label(trans('representatives.email'))->email()->maxLength(254),
            TextInput::make('login_email')->label(trans('representatives.login_email'))->email()->maxLength(254),
            TextInput::make('mobile')->label(trans('representatives.mobile'))->tel()->maxLength(50),
            Toggle::make('is_legal')->label(trans('representatives.is_legal'))->default(false),
            Toggle::make('login_enabled')->label(trans('representatives.login_enabled'))->default(false),
            DatePicker::make('valid_from')->label(trans('representatives.valid_from')),
            DatePicker::make('valid_until')->label(trans('representatives.valid_until'))];
        foreach ($fields as $field) $field->translateLabel(false);
        return $fields;
    }

    public static function office(Tenant $tenant): array
    {
        $fields = [Hidden::make('revision')->default(0), ...self::contact($tenant),
            Select::make('state')->label(trans('representatives.state'))->required()->default('approved')
                ->options(collect(['pending','approved','revoked'])->mapWithKeys(fn ($key) => [$key => trans('representatives.'.$key)])->all())];
        foreach (RepresentativeService::RIGHTS as $right) $fields[] = Toggle::make('right_'.$right)->label(trans('representatives.'.$right))->default($right === 'view')
            ->helperText($right === 'view' ? trans('representatives.automatic_minor_rights') : null);
        foreach ($fields as $field) $field->translateLabel(false);
        return $fields;
    }

    public static function intake(Tenant $tenant): Repeater
    {
        $fields = self::contact($tenant);
        foreach ($fields as $field) $field->live(onBlur: true);
        return Repeater::make('representatives')->label(trans('representatives.title'))
            ->translateLabel(false)->helperText(trans('representatives.intake_help'))
            ->schema([Hidden::make('client_key')->default(fn () => (string) Str::uuid())->rules(['uuid']), ...$fields])
            ->live()->defaultItems(0)->maxItems(20)->addActionLabel(trans('representatives.add'))->columnSpanFull();
    }

    public static function intakeBilling(Tenant $tenant): Select
    {
        return Select::make('billing_recipient_key')->label(trans('billing_recipients.label'))->default('self')
            ->afterStateHydrated(fn (Select $component) => $component->state($component->getState() ?: 'self'))
            ->translateLabel(false)
            ->placeholder(trans('billing_recipients.choose'))->required()->live()
            ->options(fn (Get $get) => app(MemberBillingRecipientService::class)->intakeOptions($tenant,
                $get('representatives') ?? [], $get('birth_date'), $get('company')));
    }
}
