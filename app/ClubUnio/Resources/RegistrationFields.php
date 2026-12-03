<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\BillingRecipient;
use App\ClubUnio\Models\Country;
use App\ClubUnio\Models\DocumentType;
use App\ClubUnio\Models\Gender;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\MemberType;
use App\ClubUnio\Models\Registration;
use App\ClubUnio\Services\MemberService;
use App\ClubUnio\Services\RegistrationDataService;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;

class RegistrationFields
{
    public static function applicant(): array
    {
        $tenant = Filament::getTenant();
        $canonicalBilling = $tenant && app(\App\ClubUnio\Services\MemberBillingRecipientService::class)->enabled($tenant);
        $fields = [Hidden::make('revision')];
        foreach (['first_name' => 'Vorname', 'last_name' => 'Nachname', 'street' => 'Strasse', 'house_number' => 'Hausnummer',
            'postal_code' => 'PLZ', 'city' => 'Ort', 'email' => 'E-Mail', 'mobile' => 'Mobile', 'phone_private' => 'Telefon',
            'mother_name' => 'Mutter', 'mother_email' => 'E-Mail Mutter', 'mother_mobile' => 'Mobile Mutter',
            'father_name' => 'Vater', 'father_email' => 'E-Mail Vater', 'father_mobile' => 'Mobile Vater',
            'birth_place' => 'Geburtsort', 'previous_club' => 'Vorverein'] as $name => $label) {
            if ($canonicalBilling && (str_starts_with($name, 'mother_') || str_starts_with($name, 'father_'))) continue;
            $field = TextInput::make($name)->label($label)->maxLength(255);
            if (str_contains($name, 'email')) {
                $field->email();
            }
            if (in_array($name, ['first_name', 'last_name', 'street', 'postal_code', 'city', 'email'], true)) {
                $field->required($name !== 'email' || ! $canonicalBilling);
            }
            if ($name === 'email') $field->live(onBlur: true);
            $fields[] = $field;
        }
        $fields[] = DatePicker::make('birth_date')->label('Geburtsdatum')->required()->maxDate(now())->live();
        foreach (['country_id' => ['Land', Country::class], 'nationality_id' => ['Nationalität', Country::class],
            'gender_id' => ['Geschlecht', Gender::class], 'billing_recipient_id' => ['Rechnung an', BillingRecipient::class]] as $field => [$label, $model]) {
            if ($canonicalBilling && $field === 'billing_recipient_id') continue;
            $fields[] = Select::make($field)->label(__($label))->searchable()->preload()->optionsLimit(1000)->required()
                ->options(fn (?Model $record) => MemberResource::lookupOptions($model, self::storedLookup($record, $field)))
                ->afterStateHydrated(function (Select $component, $state) {
                    // Imported encrypted details can still reference a removed catalogue ID.
                    // Require an explicit choice rather than guessing the applicant's country.
                    if (filled($state) && ! array_key_exists($state, $component->getOptions())) {
                        $component->state(null);
                    }
                })
                ->helperText(function (Select $component, ?Model $record) use ($field) {
                    $stored = self::storedLookup($record, $field);

                    return $stored !== null && ! array_key_exists($stored, $component->getOptions())
                        ? __('Die gespeicherte Auswahl ist nicht mehr im Katalog vorhanden. Bitte erneut auswählen; es wurden keine Daten automatisch geändert.')
                        : null;
                });
        }
        $fields[] = Textarea::make('notes')->label('Bemerkung')->maxLength(10000)->columnSpanFull();
        if (Filament::getTenant() && app(\App\ClubUnio\Services\RepresentativeService::class)->enabled(Filament::getTenant())) {
            $fields[] = RepresentativeFields::intake(Filament::getTenant());
        }
        if ($canonicalBilling) $fields[] = RepresentativeFields::intakeBilling($tenant);

        return $fields;
    }

    private static function storedLookup(?Model $record, string $field): ?int
    {
        if (! $record instanceof Registration || (int) $record->tenant_id !== (int) Filament::getTenant()?->id) {
            return null;
        }

        $value = app(RegistrationDataService::class)->values($record)[$field] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    public static function acceptance(): array
    {
        $fields = [
            MemberResource::memberSelect('member_id')->label('Bestehendes Mitglied')->placeholder(__('Neues Mitglied'))->live()
                ->afterStateUpdated(function ($state, Set $set) {
                    $member = Member::where('tenant_id', Filament::getTenant()->id)->whereNull('archived_at')->find($state);
                    $set('member_version', $member ? MemberService::version($member) : null);
                    if ($member) {
                        $set('member_type_id', $member->type_id);
                    }
                }),
            Hidden::make('member_version'),
            TextEntry::make('member_comparison')->label('Ausgewähltes Mitglied')->state(function (Get $get) {
                $m = Member::where('tenant_id', Filament::getTenant()->id)->whereNull('archived_at')->find($get('member_id'));

                return $m ? implode(' · ', array_filter([$m->display_name, $m->birth_date?->format('d.m.Y'), trim($m->street.' '.$m->house_number), trim($m->postal_code.' '.$m->city), $m->status ? app(\App\ClubUnio\Services\LookupTranslations::class)->label($m->status->getTable(), $m->status) : null])) : __('Neues Mitglied');
            }),
            Select::make('member_type_id')->label('Mitgliederart')->searchable()->options(fn () => MemberType::where('tenant_id', Filament::getTenant()->id)->where('active', true)->localizedPluck('name', 'id')),
            Select::make('document_type_id')->label('Dokumententyp Ausweise')->searchable()->options(fn () => DocumentType::where('tenant_id', Filament::getTenant()->id)->where('active', true)->localizedPluck('name', 'id')),
        ];
        $tenant = Filament::getTenant();
        if ($tenant && app(\App\ClubUnio\Services\MemberBillingRecipientService::class)->enabled($tenant)) {
            $fields[] = Select::make('billing_recipient_key')->label(trans('billing_recipients.label'))->default('self')
                ->placeholder(trans('billing_recipients.choose'))->required()
                ->visible(fn (Get $get) => \App\ClubUnio\Models\RegistrationStatus::where('tenant_id', $tenant->id)->find($get('status_id'))?->workflow_key === 'accepted')
                ->options(function (\App\ClubUnio\Models\Registration $record) use ($tenant) {
                    $values = app(\App\ClubUnio\Services\RegistrationDataService::class)->values($record);
                    return app(\App\ClubUnio\Services\MemberBillingRecipientService::class)->intakeOptions($tenant,
                        $values['representatives'] ?? [], $values['birth_date'] ?? null);
                })->afterStateHydrated(function (Select $component, \App\ClubUnio\Models\Registration $record) {
                    $component->state((app(\App\ClubUnio\Services\RegistrationDataService::class)->values($record)['billing_recipient_key'] ?? null) ?: 'self');
                });
        }
        return $fields;
    }
}
