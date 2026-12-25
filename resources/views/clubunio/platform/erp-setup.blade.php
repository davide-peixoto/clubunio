@extends('clubunio.platform.layout')
@section('content')
@php
    $step = $state['step'];
    $data = $state['data'];
    $managed = $state['managed'];
    $fields = [1=>['company_abbr','language','street','house_number','postal_code','city'],2=>['mode','cutoff'],3=>['fiscal_year_start','fiscal_year_end','vat'],4=>['bank']];
    $options = ['language'=>['de','en'],'mode'=>$state['provider']==='bexio'?['opening','annual']:['new','opening','annual'],'vat'=>['no','yes'],'bank'=>['later','qr','camt']];
    $url = route('clubunio.platform.erp-setup',$tenant->id);
@endphp
<div class="platform-heading">
    <div><a class="cu-platform-back" href="{{ route('clubunio.platform.show',$tenant->id) }}">{{ $tenant->name }}</a>
    <h1>{{ trans('erp_setup.title') }}</h1><p>{{ trans('erp_setup.hint') }}</p></div>
</div>
@if($managed)
<section class="platform-section cu-platform-card">
    <h2>{{ trans('erp_setup.existing') }}</h2><p>{{ trans('erp_setup.protected') }}</p>
    <a href="{{ route('clubunio.platform.integrations',$tenant->id) }}">{{ trans('integrations.title') }}</a>
</section>
@else
<div class="cu-platform-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,22rem),1fr));gap:1.2rem">
<section class="platform-section cu-platform-card">
    <h2>{{ trans('erp_setup.progress',['step'=>$step]) }}</h2>
    <progress aria-label="{{ trans('erp_setup.title') }}" value="{{ $step-1 }}" max="10" style="width:100%;accent-color:var(--owner-blue)"></progress>
    <ol>
    @foreach($steps as $n=>$key)
        <li style="padding:.6rem" @if($step===$n+1) aria-current="step" @endif>
        @if($step===$n+1)<strong>{{ trans('erp_setup.steps.'.$key) }}</strong>
        @else {{ trans('erp_setup.steps.'.$key) }} @if($n+1<$step) ✓ @endif @endif
        </li>
    @endforeach
    </ol>
</section>
<section class="platform-section cu-platform-card">
    <span class="platform-eyebrow">{{ $tenant->name }} · {{ trans('erp_setup.options.'.$state['provider']) }}</span>
    <h2>{{ trans('erp_setup.steps.'.$steps[$step-1]) }}</h2>
    @foreach($errors->all() as $message)<p role="alert">{{ $message }}</p>@endforeach
    @if($step>=5 && $step<=9)
        <p>{{ trans('erp_setup.pending') }}</p>
        <p>{{ trans('erp_setup.wait.'.$steps[$step-1]) }}</p>
        <p>{{ trans('erp_setup.request') }} <code>{{ $state['request'] }}</code></p>
        <a href="{{ $url }}">{{ trans('erp_setup.refresh') }}</a>
    @else
    <form class="platform-form" action="{{ $url }}" method="post">
        @csrf
        <input type="hidden" name="revision" value="{{ $state['revision'] }}">
        <input type="hidden" name="provider" value="{{ $state['provider'] }}">
        @foreach($fields[$step] ?? [] as $field)
        <label>{{ trans('erp_setup.fields.'.$field) }}
            @if(isset($options[$field]))
            <select name="{{ $field }}" required>
                @foreach($options[$field] as $option)
                <option value="{{ $option }}" @selected(old($field,$data[$field] ?? null)===$option)>{{ trans('erp_setup.options.'.$option) }}</option>
                @endforeach
            </select>
            @else
            <input type="{{ in_array($field,['cutoff','fiscal_year_start','fiscal_year_end'])?'date':'text' }}" name="{{ $field }}" value="{{ old($field,$data[$field] ?? '') }}" @required($field!=='cutoff')>
            @endif
        </label>
        @endforeach
        @if($step===4 || $step===10)
            <dl class="platform-actions">
            @foreach($data as $key=>$value)
                <dt>{{ trans('erp_setup.fields.'.$key) }}</dt><dd>{{ isset($options[$key]) ? trans('erp_setup.options.'.$value) : $value }}</dd>
            @endforeach
            </dl>
            <label class="platform-check platform-actions"><input type="checkbox" name="confirm" value="1" required>{{ trans('erp_setup.'.($step===4?'submit':'switch')) }}</label>
        @endif
        <div class="platform-actions">
            <button class="primary" type="submit">{{ trans('erp_setup.'.match($step){4=>'queue',10=>'activate',default=>'next'}) }}</button>
            @if($step>1)<button name="action" value="back" formnovalidate>{{ trans('erp_setup.'.($step===10?'repeat':'back')) }}</button>@endif
        </div>
    </form>
    @endif
    <p><a href="{{ route('clubunio.platform.onboarding',$tenant->id) }}">{{ trans('erp_setup.leave') }}</a></p>
</section>
</div>
@endif
@endsection
