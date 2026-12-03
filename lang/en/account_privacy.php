<?php

return json_decode(<<<'JSON'
{
  "deletion_subject": "App account deletion request",
  "deletion_body": "I request deletion of my ClubUnio app account and associated personal data eligible for deletion. This is NOT a club resignation. My membership remains unchanged. Please verify my identity, other club access and retention obligations, coordinate with ClubUnio and inform me about processing and the outcome. No account or membership has been deleted yet.",
  "office_notice": "A personal account deletion request awaits processing. Club membership remains unchanged.",
  "chat_locked": "This chat requires approval from an authorised parent account first.",
  "public_title": "Request deletion of your ClubUnio app account",
  "public_steps": "In the app: Profile → Privacy and chat approvals → Request account deletion. Confirm your request. The club office receives a personal ticket; find replies and the outcome under Help and Support. Without app access, email your club office or info@clubunio.com from your account email address. Include ClubUnio, your club and account email address. Do not email passwords or identity-document copies.",
  "public_scope": "The request concerns your app account and associated personal data, not club resignation. Membership and other club access do not end automatically. The office verifies your identity and coordinates processing with ClubUnio and other clubs where necessary.",
  "public_retention": "Account, profile and communication data eligible for deletion are reviewed during processing. Legally required club, invoice and accounting records, and necessary security evidence, may be retained until applicable retention obligations expire. The office informs you which data was deleted or retained and the applicable periods. Submitting the request does not itself perform deletion.",
  "public_contact": "Request without app access",
  "chat_safety": "Before chatting: Never share passwords, access codes or sensitive data. Report inappropriate messages and ask a trusted adult for help if needed."
}
JSON, true, 512, JSON_THROW_ON_ERROR);
