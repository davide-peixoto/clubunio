<fieldset data-representative-row>
    <legend>{{ trans('representatives.title') }}</legend>
    <input type="hidden" name="representatives[{{ $index }}][client_key]" value="{{ $representative['client_key'] ?? '' }}">
    <div class="form-grid">
        <label>{{ trans('representatives.kind') }}<select name="representatives[{{ $index }}][kind]" required>
            @foreach(['person','organisation'] as $kind)<option value="{{ $kind }}" @selected(($representative['kind'] ?? 'person') === $kind)>{{ trans('representatives.'.$kind) }}</option>@endforeach
        </select></label>
        <label>{{ trans('representatives.relation_type_id') }}<select name="representatives[{{ $index }}][relation_type_id]" required>
            <option value="">{{ trans('representatives.choose') }}</option>
            @foreach($representativeRelations as $id => $label)<option value="{{ $id }}" @selected((string)($representative['relation_type_id'] ?? '') === (string)$id)>{{ $label }}</option>@endforeach
        </select></label>
        @foreach(['name', 'contact_name', 'email', 'login_email', 'mobile', 'valid_from', 'valid_until'] as $field)
            <label>{{ trans('representatives.'.$field) }}<input name="representatives[{{ $index }}][{{ $field }}]" value="{{ $representative[$field] ?? '' }}"
                type="{{ in_array($field, ['email','login_email']) ? 'email' : (in_array($field,['valid_from','valid_until']) ? 'date' : 'text') }}"
                maxlength="{{ $field === 'mobile' ? 50 : (str_contains($field,'email') ? 254 : 255) }}" @required($field === 'name')></label>
        @endforeach
    </div>
    @foreach(['is_legal', 'login_enabled'] as $field)
        <input type="hidden" name="representatives[{{ $index }}][{{ $field }}]" value="0">
        <label class="consent"><input type="checkbox" name="representatives[{{ $index }}][{{ $field }}]" value="1" @checked($representative[$field] ?? false)>{{ trans('representatives.'.$field) }}</label>
    @endforeach
    <button type="button" data-remove-representative>{{ trans('representatives.remove') }}</button>
</fieldset>
