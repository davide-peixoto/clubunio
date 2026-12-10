@extends('clubunio.planning.layout')
@section('content')
@php
    $workspaceComponents = (bool) request()->attributes->get('clubunioWorkspace');
    $trainingAllows = fn (string $function) => \App\ClubUnio\Resources\ProfileUi::profileAllows($actor, $tenant, 'training', $function);
    $permissions = app(\App\ClubUnio\Services\ModulePermissionService::class);
    $editable = $editable && $trainingAllows('update');
    $canReview = !$row->archived_at && ($canManage || $permissions->allows($actor, $tenant, 'training', 'approve')) && $trainingAllows('approve')
        && app(\App\ClubUnio\Services\TenantAiPolicy::class)->allows($actor,$tenant,'training_plan');
    $archiveFunction = $row->archived_at ? 'restore' : 'deactivate';
    $canArchive = ($canManage || $permissions->allows($actor, $tenant, 'training', $archiveFunction)) && $trainingAllows($archiveFunction)
        && !($row->archived_at && ($row->legacy_quality_pending ?? false));
@endphp
<div class="page-heading"><h1>{{ $row->title }}</h1>@if($trainingAllows('download'))
@if($workspaceComponents)<x-filament::button href="{{ route('clubunio.training.pdf',[$tenant->slug,$row->id]) }}" target="_blank" rel="noopener" icon="heroicon-o-document-arrow-down" tag="a" color="primary">{{ __('PDF') }}</x-filament::button>@else<a class="primary" href="{{ route('clubunio.training.pdf',[$tenant->slug,$row->id]) }}" target="_blank" rel="noopener">@svg('heroicon-o-document-arrow-down') {{ __('PDF') }}</a>@endif @endif</div>
@if($workspaceComponents && app(\App\ClubUnio\Services\ReactUi::class)->enabled())
@include('clubunio.modules.stats', ['metrics' => [
    ['label' => trans('module_ui.duration'), 'value' => $row->input['durationMinutes']],
    ['label' => trans('module_ui.players'), 'value' => $row->input['playerCount']],
    ['label' => trans('module_ui.exercises'), 'value' => count($row->plan['exercises'])],
]])
@endif
<p>{{ $row->input['teamName'] }} · {{ $row->input['durationMinutes'] }} {{ __('Minuten ·') }} {{ $row->input['playerCount'] }} {{ __('Spieler · Revision') }} {{ $row->revision }}</p>
@if($row->archived_at)<p role="status">{{ __('Archiviert') }}</p>@endif
@if($row->legacy_source_id ?? false)<p role="status">{{ __('Übernommener Altplan: Die Spielfeldgrafiken sind schematische Darstellungen, keine Originalgrafiken.') }}</p>@endif
@if($row->legacy_quality_pending ?? false)<p role="status">{{ __('Die aktuelle SV-Sissach-/SFV-Qualitätsprüfung steht aus. Der Plan bleibt privat; vor einer Freigabe ist eine geprüfte Bearbeitung erforderlich.') }}</p>@endif
<div class="toolbar">
@if($trainingAllows('copy'))<form method="post" action="{{ route('clubunio.training.copy',[$tenant->slug,$row->id]) }}">@csrf @include('clubunio.workspace.context')<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="request_key" value="{{ $requestKey }}">
@if($workspaceComponents)<x-filament::button icon="heroicon-o-document-duplicate" type="submit" color="gray">{{ __('Private Kopie') }}</x-filament::button>@else<button>@svg('heroicon-o-document-duplicate') {{ __('Private Kopie') }}</button>@endif</form>@endif
@if($canArchive)<form method="post" action="{{ route('clubunio.training.archive',[$tenant->slug,$row->id]) }}">@csrf @include('clubunio.workspace.context')<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="archived" value="{{ $row->archived_at ? '0' : '1' }}">
@if($workspaceComponents)<x-filament::button icon="heroicon-o-archive-box" type="submit" color="gray">{{ $row->archived_at ? __('Wiederherstellen') : __('Archivieren') }}</x-filament::button>@else<button>@svg('heroicon-o-archive-box') {{ $row->archived_at ? __('Wiederherstellen') : __('Archivieren') }}</button>@endif</form>@endif
</div>
@if($review && $editable && $canReview)
<details open><summary>{{ __('Prüfvorschlag') }}</summary>@include('clubunio.training.content',['content'=>$review['plan']])<form method="post" action="{{ route('clubunio.training.apply',[$tenant->slug,$row->id]) }}">@csrf @include('clubunio.workspace.context')
@if($workspaceComponents)<x-filament::button icon="heroicon-o-check" type="submit" color="primary">{{ __('Vorschlag übernehmen') }}</x-filament::button>@else<button class="primary">@svg('heroicon-o-check') {{ __('Vorschlag übernehmen') }}</button>@endif</form></details>
@endif
@include('clubunio.training.content',['content'=>$row->plan])
@if($editable)
<details @if($errors->any()) open @endif><summary>{{ __('Trainingsplan bearbeiten') }}</summary>
<form method="post" action="{{ route('clubunio.training.save',[$tenant->slug,$row->id]) }}" class="planning-form">@csrf @include('clubunio.workspace.context')<input type="hidden" name="revision" value="{{ $row->revision }}">
<label class="wide">{{ __('Titel') }}
@if($workspaceComponents)<x-filament::input.wrapper><x-filament::input name="plan[title]" value="{{ old('plan.title',$row->plan['title']) }}" maxlength="160" required /></x-filament::input.wrapper>@else<input name="plan[title]" value="{{ old('plan.title',$row->plan['title']) }}" maxlength="160" required>@endif</label>
<label class="wide">{{ __('Schwerpunkt') }}@if($workspaceComponents)<x-filament::input.wrapper><textarea class="fi-input" name="plan[focus]" rows="3" required>{{ old('plan.focus',$row->plan['focus']) }}</textarea></x-filament::input.wrapper>@else<textarea name="plan[focus]" rows="3" required>{{ old('plan.focus',$row->plan['focus']) }}</textarea>@endif</label>
<label class="wide">{{ __('Prinzipien') }}@if($workspaceComponents)<x-filament::input.wrapper><textarea class="fi-input" name="plan[principles]" rows="4" required>{{ old('plan.principles',implode("\n",$row->plan['principles'])) }}</textarea></x-filament::input.wrapper>@else<textarea name="plan[principles]" rows="4" required>{{ old('plan.principles',implode("\n",$row->plan['principles'])) }}</textarea>@endif</label>
@foreach($row->plan['exercises'] as $i=>$exercise)
<h3 class="wide">{{ __('Übung') }} {{ $i+1 }}</h3>
<label>{{ __('Phase') }}
@if($workspaceComponents)<x-filament::input.wrapper><x-filament::input.select name="plan[exercises][{{ $i }}][phase]">@foreach(['Einstieg','Hauptteil','Abschluss'] as $phase)<option value="{{ $phase }}" @selected(old("plan.exercises.$i.phase",$exercise['phase']) === $phase)>{{ __($phase) }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper>@else<select name="plan[exercises][{{ $i }}][phase]">@foreach(['Einstieg','Hauptteil','Abschluss'] as $phase)<option value="{{ $phase }}" @selected(old("plan.exercises.$i.phase",$exercise['phase']) === $phase)>{{ __($phase) }}</option>@endforeach</select>@endif</label>
<label>{{ __('Minuten') }}
@if($workspaceComponents)<x-filament::input.wrapper><x-filament::input type="number" min="1" max="120" name="plan[exercises][{{ $i }}][durationMinutes]" value="{{ old("plan.exercises.$i.durationMinutes",$exercise['durationMinutes']) }}" required /></x-filament::input.wrapper>@else<input type="number" min="1" max="120" name="plan[exercises][{{ $i }}][durationMinutes]" value="{{ old("plan.exercises.$i.durationMinutes",$exercise['durationMinutes']) }}" required>@endif</label>
@foreach(['title'=>__('Titel'),'setup'=>__('Aufbau'),'flow'=>__('Ablauf'),'coachingPoints'=>__('Coaching'),'easier'=>__('Einfacher'),'harder'=>__('Schwieriger'),'diagramDescription'=>__('Spielfeldaufteilung')] as $field=>$label)
<label class="wide">{{ $label }}@if($workspaceComponents)<x-filament::input.wrapper><textarea class="fi-input" rows="3" name="plan[exercises][{{ $i }}][{{ $field }}]" required>{{ old("plan.exercises.$i.$field",is_array($exercise[$field]) ? implode("\n",$exercise[$field]) : $exercise[$field]) }}</textarea></x-filament::input.wrapper>@else<textarea rows="3" name="plan[exercises][{{ $i }}][{{ $field }}]" required>{{ old("plan.exercises.$i.$field",is_array($exercise[$field]) ? implode("\n",$exercise[$field]) : $exercise[$field]) }}</textarea>@endif</label>
@endforeach
@endforeach
<label class="wide">{{ __('Qualitätsprüfung') }}@if($workspaceComponents)<x-filament::input.wrapper><textarea class="fi-input" name="plan[qualityChecks]" rows="4" required>{{ old('plan.qualityChecks',implode("\n",$row->plan['qualityChecks'])) }}</textarea></x-filament::input.wrapper>@else<textarea name="plan[qualityChecks]" rows="4" required>{{ old('plan.qualityChecks',implode("\n",$row->plan['qualityChecks'])) }}</textarea>@endif</label>
@if($trainingAllows('send'))
<label class="wide"><input type="checkbox" name="shared" value="1" @checked(old('shared',$row->shared))> {{ __('Für zuständige Teamverantwortliche freigeben') }}</label>
@else
<input type="hidden" name="shared" value="{{ $row->shared ? '1' : '0' }}">
@endif

@if($workspaceComponents)<x-filament::button type="submit" icon="heroicon-o-check" color="primary">{{ __('Speichern') }}</x-filament::button>@else<button class="primary" type="submit">@svg('heroicon-o-check') {{ __('Speichern') }}</button>@endif</form></details>
@endif
@if($canReview)
<form method="post" action="{{ route('clubunio.training.review',[$tenant->slug,$row->id]) }}" class="training-review">@csrf @include('clubunio.workspace.context')<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="request_key" value="{{ $requestKey }}">
@if($workspaceComponents)<x-filament::button icon="heroicon-o-sparkles" type="submit" color="gray">{{ __('Gespeicherten Plan prüfen lassen') }}</x-filament::button>@else<button>@svg('heroicon-o-sparkles') {{ __('Gespeicherten Plan prüfen lassen') }}</button>@endif</form>
@endif
@endsection
