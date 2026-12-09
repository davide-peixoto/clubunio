<div class="cu-workflow">
<p>{{ trans('registration_onboarding.review_hint') }}</p>
<div class="table-scroll"><table><thead><tr><th>{{ trans('registration_onboarding.recipient') }}</th><th>{{ trans('registration_onboarding.status') }}</th><th>{{ trans('registration_onboarding.issue') }}</th></tr></thead><tbody>
@forelse($invitations as $invitation)
    @php($recipient = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($invitation->payload_encrypted), true, 32, JSON_THROW_ON_ERROR))
    <tr><td>{{ $recipient['name'] }}<br>{{ $recipient['email'] }}</td><td>{{ trans('registration_onboarding.states.'.$invitation->state) }}</td><td>{{ $invitation->issue ? trans('registration_onboarding.issues.'.$invitation->issue) : '—' }}</td></tr>
@empty<tr><td colspan="3">{{ trans('registration_onboarding.no_invitation') }}</td></tr>@endforelse
</tbody></table></div></div>
