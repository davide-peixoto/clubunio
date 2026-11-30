<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\RepresentativeService;
use Filament\Forms\Components\{DatePicker, Hidden, Repeater, Select, TextInput, Toggle};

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
        return $fields;
    }

    public static function office(Tenant $tenant): array
    {
        $fields = [Hidden::make('revision')->default(0), ...self::contact($tenant),
            Select::make('state')->label(trans('representatives.state'))->required()->default('approved')
                ->options(collect(['pending','approved','revoked'])->mapWithKeys(fn ($key) => [$key => trans('representatives.'.$key)])->all())];
        foreach (RepresentativeService::RIGHTS as $right) $fields[] = Toggle::make('right_'.$right)->label(trans('representatives.'.$right))->default($right === 'view');
        return $fields;
    }

    public static function intake(Tenant $tenant): Repeater
    {
        return Repeater::make('representatives')->label(trans('representatives.title'))->schema(self::contact($tenant))
            ->defaultItems(0)->maxItems(20)->addActionLabel(trans('representatives.add'))->columnSpanFull();
    }
}
