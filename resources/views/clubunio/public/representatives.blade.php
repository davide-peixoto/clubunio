<fieldset data-representatives>
    <legend>{{ trans('representatives.title') }}</legend>
    <p>{{ trans('representatives.intake_help') }}</p>
    <div data-representative-rows>
        @foreach(old('representatives', []) as $index => $representative)
            @include('clubunio.public.representative-row', ['index' => $index, 'representative' => $representative])
        @endforeach
    </div>
    <template data-representative-template>
        @include('clubunio.public.representative-row', ['index' => '__INDEX__', 'representative' => []])
    </template>
    <button type="button" data-add-representative>{{ trans('representatives.add') }}</button>
</fieldset>
<script src="{{ asset('js/clubunio-representatives.js') }}?v=billing-self-v3" defer></script>
