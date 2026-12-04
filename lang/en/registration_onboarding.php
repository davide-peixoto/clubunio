<?php

return [
    'title' => 'My application status',
    'completed' => 'Completed',
    'historical_completed' => 'Completed: this application was already accepted when the process was migrated. No further steps are required.',
    'club' => 'Club', 'applicant' => 'Applicant', 'status' => 'Status',
    'received_help' => 'We prepare a separate account invitation for tracking your application. For minors, the club office checks the legal representative first. Existing accounts are not changed; please contact the club if an invitation is missing.',
    'status_help' => 'Submitting an application does not confirm admission. This page only shows the current status of applications confirmed for your account.',
    'app_help' => 'Sign in to the ClubUnio app through central ClubUnio sign-in using the same account. Until membership and access rights are approved, access remains limited to application status.',
    'access' => 'Application access in the app',
    'link_existing' => 'Link existing status access', 'account' => 'Existing club account',
    'revoke' => 'Revoke status access',
    'no_invitation' => 'No invitation yet: historical applications or missing personal login addresses do not trigger automatic account creation.',
    'review_hint' => 'Approval only confirms this person\'s access to this application status. It grants no parent, member or club permissions.',
    'approve' => 'Approve status access',
    'invitation' => 'Invitation', 'recipient' => 'Recipient', 'issue' => 'Review note',
    'dispatch_result' => 'Invitations: :sent sent, :attention requiring review.',
    'states' => ['review' => 'Review representative', 'ready' => 'Ready to send', 'provisioning' => 'Creating account; review if stalled', 'provisioned' => 'Account created', 'sending' => 'Sending; review if stalled', 'sent' => 'Invitation sent', 'claimed' => 'Access confirmed', 'attention' => 'Manual review required', 'revoked' => 'Revoked'],
    'issues' => ['audience_changed' => 'Recipient details changed. A new approval is required.', 'existing_account' => 'Existing local account: link separately; never adopted automatically.', 'existing_identity' => 'Existing central identity: review account linking manually.', 'provider_outcome_unknown' => 'Provider outcome unknown. Check account and delivery state before retrying.'],
];
