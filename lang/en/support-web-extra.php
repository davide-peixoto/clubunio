<?php

return [
    'access' => [
        'title' => 'Manage users, roles and module profiles',
        'intro' => 'Account assignment and module profile determine club access.',
        'steps' => [
            [
                'title' => 'Choose the user',
                'body' => 'Open Settings and the permitted user area. Find the personal account and check club and account status.',
            ],
            [
                'title' => 'Review role and profile',
                'body' => 'Check the assigned club role and any module profile. Review viewing, editing, approving and downloading separately.',
            ],
            [
                'title' => 'Review member links',
                'body' => 'For personal member or parent access also check the relevant account link. Grant only the permissions needed for the task.',
            ],
            [
                'title' => 'Check access',
                'body' => 'Save the authorised change and ask the person to reopen the affected area. For an access error, check role and specific action separately.',
            ],
        ],
        'notes' => [
            'API accounts are not personal user accounts. Platform administration and club administration are separate.',
            'Do not grant extra administrator rights merely to expose one missing menu item.',
        ],
    ],
    'season' => [
        'title' => 'Plan and complete a season',
        'intro' => 'The season-planning wizard separates saved drafts from final completion.',
        'steps' => [
            [
                'title' => 'Open a draft',
                'body' => 'Under Sport, open the season area and season planning. Choose a saved draft or the offered new-plan action.',
            ],
            [
                'title' => 'Check teams and contributions',
                'body' => 'Work through team and contribution steps. Check template, season and team labels before applying them.',
            ],
            [
                'title' => 'Assign people and training times',
                'body' => 'Assign players, staff and technical leads. Add training times with summer or winter plan, facility, start and end.',
            ],
            [
                'title' => 'Review completion',
                'body' => 'Check all steps and the offered completion overview. Finalise a real club plan only after business review.',
            ],
        ],
        'notes' => [
            'A saved draft is not a completed season. Discarding is a separate action.',
            'The current club season also affects visibility in the coach web portal.',
        ],
    ],
    'training' => [
        'title' => 'Create and apply training plans',
        'intro' => 'Training plans are separate from calendar events and pitch reservations.',
        'steps' => [
            [
                'title' => 'Open planning',
                'body' => 'Open Plan training or the offered training-plan area and select a team you may manage.',
            ],
            [
                'title' => 'Prepare the plan',
                'body' => 'Use an existing plan or the offered create action. Complete the required training details and check team and period.',
            ],
            [
                'title' => 'Review content',
                'body' => 'Read generated or edited content and adapt exercises to age, ability and available equipment. Review guidance before applying it.',
            ],
            [
                'title' => 'Save and apply',
                'body' => 'Save the plan and use the offered review, apply or PDF action. Check the target assignment when applying.',
            ],
        ],
        'notes' => [
            'AI suggestions do not replace sporting or health-related professional judgement.',
            'A training description does not book a pitch or approve a reservation.',
        ],
    ],
    'contributions' => [
        'title' => 'Review membership contributions before invoicing',
        'intro' => 'Contribution prices and rules provide the basis for the contribution preview.',
        'steps' => [
            [
                'title' => 'Check reference data',
                'body' => 'Open permitted contribution prices and rules. Check season, validity and assignment before creating a preview.',
            ],
            [
                'title' => 'Load an individual preview',
                'body' => 'Open Contribution preview and choose member and season. Compare calculated lines, assignments and exceptions.',
            ],
            [
                'title' => 'Review the season run',
                'body' => 'Use Review season run if needed and check the preview and notes for each member. Resolve unclear assignments first.',
            ],
            [
                'title' => 'Apply the result deliberately',
                'body' => 'Only after review, use the offered draft-creation or processing action. Check the resulting invoice references.',
            ],
        ],
        'notes' => [
            'A preview is not a sent invoice and does not trigger a bank payment.',
            'Changes to contribution rules can affect many members; check the impact before a batch run.',
        ],
    ],
    'billing' => [
        'title' => 'Distinguish invoices, credits and payments',
        'intro' => 'Use the finance area and the action released for your task.',
        'steps' => [
            [
                'title' => 'Find the invoice',
                'body' => 'Open Invoices and search by member, status or invoice reference. Check billing recipient and season.',
            ],
            [
                'title' => 'Review lines and documents',
                'body' => 'Open the record and check lines, amount and available PDF or provider references.',
            ],
            [
                'title' => 'Use the appropriate correction',
                'body' => 'For corrections, use the offered credit-note or customer-credit workflow rather than overwriting settled payment details without review.',
            ],
            [
                'title' => 'Check processing status',
                'body' => 'After an allowed processing action, check the stored status and any feedback from the configured accounting service.',
            ],
        ],
        'notes' => [
            'Creating, sending, receiving payment and refunding an invoice are separate processes.',
            'A guide does not authorise real bank payments or a production finance run.',
        ],
    ],
    'announcements' => [
        'title' => 'Prepare announcements and circular messages',
        'intro' => 'Review content and recipients before publication or delivery.',
        'steps' => [
            [
                'title' => 'Open the area',
                'body' => 'Open Announcements and circular messages. Find an existing entry or use the offered create action.',
            ],
            [
                'title' => 'Prepare content',
                'body' => 'Complete subject, message and the offered time details. Use clear content without unnecessary personal data.',
            ],
            [
                'title' => 'Review recipients',
                'body' => 'Check the selected audience, teams and roles plus any offered recipient preview. Check the correct club scope.',
            ],
            [
                'title' => 'Check release and result',
                'body' => 'Only use the offered release or delivery action after review. Afterwards check stored status and available feedback.',
            ],
        ],
        'notes' => [
            'Read status is separate from successful push or email delivery.',
            'Later editing and redelivery can be different actions; do not send repeatedly without review.',
        ],
    ],
    'document_series' => [
        'title' => 'Create document series and review returns',
        'intro' => 'A series connects a template, recipients and personal documents.',
        'steps' => [
            [
                'title' => 'Choose template and series',
                'body' => 'Open Document series. Choose the appropriate template and check purpose, club and version.',
            ],
            [
                'title' => 'Review recipients',
                'body' => 'Check offered recipients and personal assignments. Review the preview before final creation.',
            ],
            [
                'title' => 'Provide originals',
                'body' => 'Use the designated issuance or publication action and check generated originals and status.',
            ],
            [
                'title' => 'Assign returns',
                'body' => 'Open the correct person and assign a checked signed return to its original. Check the recorded return status.',
            ],
        ],
        'notes' => [
            'Private originals and returns are not public files.',
            'An edited template draft does not replace an issued original; historical evidence remains available.',
        ],
    ],
    'social' => [
        'title' => 'Prepare social-media graphics and posts',
        'intro' => 'Approval and external delivery are separate steps.',
        'steps' => [
            [
                'title' => 'Open Social Media',
                'body' => 'Under Facilities and communication, open Social Media. Choose match overview, results or a free-form post.',
            ],
            [
                'title' => 'Review template and media',
                'body' => 'Choose a layout and edit text, fields and images. Use your own photos only with appropriate publication permission.',
            ],
            [
                'title' => 'Approve the preview',
                'body' => 'Check graphic, date, fixture and score. Review the JPEG preview before using the allowed approval action.',
            ],
            [
                'title' => 'Check delivery destination',
                'body' => 'If delivery is configured, check account, channel and offered delivery status. After edits, check whether the post has returned to draft.',
            ],
        ],
        'notes' => [
            'An approved draft is not yet a published post. Do not confuse test destinations with production channels.',
            'Private player details, call-ups and internal notes do not automatically belong in public graphics.',
        ],
    ],
    'campaigns' => [
        'title' => 'Understand campaign previews and feedback',
        'intro' => 'The extended campaign delivery workflow may be restricted to authorised test operation.',
        'steps' => [
            [
                'title' => 'Open the draft',
                'body' => 'Open Campaigns and the intended draft. Check type, club and available operating release.',
            ],
            [
                'title' => 'Review template and language',
                'body' => 'Choose the appropriate template and check German and English texts plus the offered output language for each recipient.',
            ],
            [
                'title' => 'Review recipients',
                'body' => 'Check preview and full recipient list. In designated test operation, use only the permitted synthetic addresses.',
            ],
            [
                'title' => 'Distinguish feedback',
                'body' => 'Review queued, accepted, delivery report, bounce and explicit confirmation separately. Retry uncertain attempts only using the reasoned restart action.',
            ],
        ],
        'notes' => [
            'Restricted test operation does not send real SMTP messages; a test status is not proof of production email delivery.',
            'Opening a link, printing and explicit confirmation are different events.',
        ],
    ],
    'integrations' => [
        'title' => 'Manage integrations and API access safely',
        'intro' => 'Technical access is managed separately from personal user accounts.',
        'steps' => [
            [
                'title' => 'Choose the area',
                'body' => 'Open Settings and the permitted API integrations or Parameters and integrations area. Check club and environment before changes.',
            ],
            [
                'title' => 'Define purpose and permissions',
                'body' => 'Choose the intended service and limit access to required functions. Review read, write and export permissions separately.',
            ],
            [
                'title' => 'Store access securely',
                'body' => 'Only use the designated protected input fields. Do not copy keys into notes, chat, screenshots or help articles.',
            ],
            [
                'title' => 'Check results',
                'body' => 'Use the offered connection or job check and review its result and reference. Revoke access that is no longer required.',
            ],
        ],
        'notes' => [
            'Saved configuration is not proof of a successful provider call.',
            'Production delivery, payments and provider changes require the designated business approvals.',
        ],
    ],
    'facilities' => [
        'title' => 'Maintain facility status and availability',
        'intro' => 'Facility status describes current usage conditions; pitch requests have a separate approval workflow.',
        'steps' => [
            [
                'title' => 'Find the facility',
                'body' => 'Open Facility status and find the affected facility. Check whether the club uses pitches or sport-neutral bookable facilities.',
            ],
            [
                'title' => 'Edit status',
                'body' => 'Choose an allowed status and add a factual note. Check whether that status blocks training.',
            ],
            [
                'title' => 'Check the saved result',
                'body' => 'Save and check facility, status and active state. If necessary, review the effect in the occupancy view.',
            ],
            [
                'title' => 'Review planning separately',
                'body' => 'Assess future requests separately in pitch occupancy. A current closure alone does not describe all future planning.',
            ],
        ],
        'notes' => [
            'Status reference values and the status of a specific facility are different records.',
            'Unauthorised users must not bypass a closure through unrelated reference data.',
        ],
    ],
    'material_returns' => [
        'title' => 'Track material issue and returns',
        'intro' => 'Material receipts and return bookings document physical issue and return. Once the club has switched, use shared equipment management for this workflow.',
        'steps' => [
            [
                'title' => 'Open the receipt',
                'body' => 'For a club that has switched, open Equipment and the linked issue receipt. Otherwise use the available Material receipts or Material returns. Select the correct member and supporting record.',
            ],
            [
                'title' => 'Check the line',
                'body' => 'Check issued quantity, already returned quantity and outstanding quantity for the specific line.',
            ],
            [
                'title' => 'Book the return',
                'body' => 'Record only physically returned material with quantity, date and condition. Check the line before confirming.',
            ],
            [
                'title' => 'Check the remainder',
                'body' => 'Review outstanding quantity and return history. If needed, maintain the offered due date and filter for overdue returns.',
            ],
        ],
        'notes' => [
            'Partial returns are possible. Total returns must not exceed the issued quantity.',
            'The original receipt is preserved. In shared equipment management, a recorded return changes the affected stock with an audit trail; do not record a second return in the old workflow.',
        ],
    ],
    'sponsor_runs' => [
        'title' => 'Organise a sponsor run',
        'intro' => 'Event, participants, pledges and billing are separate work steps.',
        'steps' => [
            [
                'title' => 'Open the event',
                'body' => 'Open Sponsor run and choose the correct event. Check season, date, place and registration deadline.',
            ],
            [
                'title' => 'Review participants',
                'body' => 'Check team and member assignments. Open authorised participant details and review existing pledges.',
            ],
            [
                'title' => 'Record performance',
                'body' => 'Enter the designated performance or lap data only after review. Check amounts and pledges in the offered overview.',
            ],
            [
                'title' => 'Prepare billing',
                'body' => 'Use the released billing preview and check billing recipients and results. Process external invoices only through the authorised workflow.',
            ],
        ],
        'notes' => [
            'Public sponsor links and internal member data are separate. Share only the designated public links.',
            'A pledge or created invoice is not a received payment.',
        ],
    ],
    'veo' => [
        'title' => 'Review a weekly Veo recording plan',
        'intro' => 'The plan uses SFV matches and confirmed pitch assignments.',
        'steps' => [
            [
                'title' => 'Choose the week',
                'body' => 'Open Veo recording planning and choose the start date or navigate to the required week.',
            ],
            [
                'title' => 'Check cameras',
                'body' => 'Review the camera name for each facility. Change it only to reflect the camera actually available there.',
            ],
            [
                'title' => 'Enable teams',
                'body' => 'Review which season teams are enabled for recording planning. Change this selection only within your responsibility.',
            ],
            [
                'title' => 'Review the plan',
                'body' => 'Compare proposed recording times with matches and confirmed pitch occupancy. Resolve missing or conflicting data before recording.',
            ],
        ],
        'notes' => [
            'A displayed plan is not proof that a camera has actually started or saved a recording.',
            'Planning does not replace informing the people involved or obtaining required recording permissions.',
        ],
    ],
    'challenge' => [
        'title' => 'Understand the club challenge and penalty game',
        'intro' => 'The penalty game is an app feature with a club-scoped leaderboard.',
        'steps' => [
            [
                'title' => 'Have release checked',
                'body' => 'If the challenge is missing in the app, ask administration to check club release and the app module profile.',
            ],
            [
                'title' => 'Open it in the app',
                'body' => 'Sign in to the correct club with an authorised account and open the offered club challenge. There is no equivalent standalone web game area.',
            ],
            [
                'title' => 'Finish a round',
                'body' => 'Choose an offered mode and complete the round in the app. Check the confirmed result and current leaderboard.',
            ],
            [
                'title' => 'Manage the leaderboard deliberately',
                'body' => 'Resetting is a special authorised action. Use only its designated confirmation workflow after understanding the effects.',
            ],
        ],
        'notes' => [
            'Challenge points are game scores, not expenses, payments or disciplinary penalties.',
            'An expired or incomplete round cannot be scored normally.',
        ],
    ],
    'staff_functions' => [
        'title' => 'Assign staff and club functions',
        'intro' => 'Personal records, team staff and club functions serve different purposes.',
        'steps' => [
            [
                'title' => 'Clarify the task',
                'body' => 'Check whether the person needs a team-staff assignment, technical-lead assignment or general club function.',
            ],
            [
                'title' => 'Open the appropriate area',
                'body' => 'Open team assignments in the season area or the authorised member record and its functions. Check season and person.',
            ],
            [
                'title' => 'Record the assignment',
                'body' => 'Choose the intended function and offered validity details. Avoid duplicate or historically incorrect assignments.',
            ],
            [
                'title' => 'Review its effect',
                'body' => 'Check the saved assignment and review technical access separately in the user area. A function must not be confused with unrestricted administrator rights.',
            ],
        ],
        'notes' => [
            'A standalone volunteer shift planner is not part of this described workflow.',
            'A club function and user role are different assignments.',
        ],
    ],
    'website' => [
        'title' => 'Provide public club data to a website',
        'intro' => 'Read-only website API access is separate from personal business access.',
        'steps' => [
            [
                'title' => 'Clarify publication needs',
                'body' => 'Identify which released club information the website needs. Do not publish personal dossiers through general website access.',
            ],
            [
                'title' => 'Check API access',
                'body' => 'Ask the responsible administrator to check the designated read-only website access and correct club.',
            ],
            [
                'title' => 'Review output',
                'body' => 'Compare visible website content with club data and release settings. Distinguish public information from internal notes.',
            ],
            [
                'title' => 'Track changes',
                'body' => 'Maintain data in its responsible ClubUnio module and check the website after updates. Report stale output with source and time.',
            ],
        ],
        'notes' => [
            'Public website output and editing internal club data are separate workflows.',
            'API keys must not be copied into public scripts, images or help articles.',
        ],
    ],
    'reports' => [
        'title' => 'Filter and export reports deliberately',
        'intro' => 'Reports use existing business and export permissions.',
        'steps' => [
            [
                'title' => 'Choose the report',
                'body' => 'Open Reports and the appropriate report, such as members, players, staff, open invoices or bank accounts.',
            ],
            [
                'title' => 'Set filters',
                'body' => 'Set the offered club, season and business filters. Check that the selection matches the intended purpose.',
            ],
            [
                'title' => 'Review results',
                'body' => 'Check samples and status details. An empty list can result from filters or missing permission.',
            ],
            [
                'title' => 'Use export deliberately',
                'body' => 'Use an offered export only when needed and permitted. Share the file only with intended recipients.',
            ],
        ],
        'notes' => [
            'View permission does not automatically include download or export permission.',
            'Reports can contain personal data. Avoid public storage and unchecked sharing.',
        ],
    ],
    'families' => [
        'title' => 'Review family assignments',
        'intro' => 'Family grouping and verified parent login are separate matters.',
        'steps' => [
            [
                'title' => 'Find the family',
                'body' => 'Open the permitted Families area and find the correct group. Check name and address details.',
            ],
            [
                'title' => 'Review members',
                'body' => 'Check assigned people and compare the grouping with the intended family relationships.',
            ],
            [
                'title' => 'Edit assignments',
                'body' => 'Use the offered edit actions and check each person before saving. Change personal contacts in the relevant member record.',
            ],
            [
                'title' => 'Check parent login separately',
                'body' => 'If a parent account cannot see a child, review the verified account link and age-based consent in the designated area.',
            ],
        ],
        'notes' => [
            'A family group alone does not grant parent access to protected member data.',
            'Adults require explicit consent independently of a shared address.',
        ],
    ],
    'competitions' => [
        'title' => 'Import SFV matches carefully',
        'intro' => 'External match information and internal team events are separate records.',
        'steps' => [
            [
                'title' => 'Choose the period',
                'body' => 'Open SFV matches or the SFV area of Team planning. Choose period and intended match.',
            ],
            [
                'title' => 'Check assignment',
                'body' => 'Review fixture, date, venue and target team. Check whether an internal event or link already exists.',
            ],
            [
                'title' => 'Review the preview',
                'body' => 'Use the offered preview for individual or multiple matches. Resolve missing teams and conflicts before import.',
            ],
            [
                'title' => 'Check results',
                'body' => 'Perform the allowed import and check resulting internal events. Review later external changes separately.',
            ],
        ],
        'notes' => [
            'External match information is not evidence of internal pitch approval.',
            'Avoid importing the same match twice.',
        ],
    ],
    'signage' => [
        'title' => 'Prepare signage messages',
        'intro' => 'Signage content is intended for the designated display surfaces.',
        'steps' => [
            [
                'title' => 'Create the message',
                'body' => 'Open Signage messages and create an entry using the offered action.',
            ],
            [
                'title' => 'Review date and content',
                'body' => 'Complete display date, subject and message. Check readability and omit confidential member data.',
            ],
            [
                'title' => 'Check active state',
                'body' => 'Save the intended active state. Use search and filters to review messages for the correct period.',
            ],
            [
                'title' => 'Check the preview',
                'body' => 'Open the offered signage preview and review output. Also check the actual display on site.',
            ],
        ],
        'notes' => [
            'A saved entry does not prove that a physical screen is online.',
            'Past messages may be hidden by the From today filter.',
        ],
    ],
    'sponsors' => [
        'title' => 'Maintain sponsorship in the member dossier',
        'intro' => 'Sponsorship entries record agreement, amount and term.',
        'steps' => [
            [
                'title' => 'Choose the dossier',
                'body' => 'Open the authorised member record and Sponsorship area. Check that you are editing the correct person or organisation.',
            ],
            [
                'title' => 'Create an entry',
                'body' => 'Use the offered create action and complete sponsor, amount in CHF, expiry date and necessary notes.',
            ],
            [
                'title' => 'Review details',
                'body' => 'Compare amount and term with the approved agreement. Save only factually necessary notes.',
            ],
            [
                'title' => 'Maintain history',
                'body' => 'Review existing entries before adding another. Record changes using the available edit action.',
            ],
        ],
        'notes' => [
            'A dossier entry is not an automatically sent sponsor invoice or a received payment.',
            'Dossier sponsorship and sponsor-run pledges are different areas.',
        ],
    ],
    'synchronisation' => [
        'title' => 'Review synchronisation jobs and errors',
        'intro' => 'The log describes individual jobs and does not replace checking the destination system.',
        'steps' => [
            [
                'title' => 'Filter jobs',
                'body' => 'Open Synchronisation and choose status or provider. Find the job associated with the incident.',
            ],
            [
                'title' => 'Review details',
                'body' => 'Check object, operation, time and available history. Distinguish open, successful and attention-required states.',
            ],
            [
                'title' => 'Resolve the cause',
                'body' => 'Review the displayed guidance and business data. Ask an authorised administrator to correct missing provider configuration.',
            ],
            [
                'title' => 'Restart deliberately',
                'body' => 'Use only the offered restart action with the required reason. Check result and target record rather than repeatedly triggering the same processing.',
            ],
        ],
        'notes' => [
            'For uncertain external results, check whether the action already happened in the destination before restarting.',
            'Logs can contain confidential references; do not attach credentials to support text.',
        ],
    ],
    'work_inbox' => [
        'title' => 'Handle pending work in the work inbox',
        'intro' => 'Overview counters link to business areas with their own permission checks.',
        'steps' => [
            [
                'title' => 'Open the overview',
                'body' => 'Open Dashboard or the offered Work inbox in the correct club. Check visible categories and counters.',
            ],
            [
                'title' => 'Open the business record',
                'body' => 'Choose, for example, an expense awaiting approval or a job requiring attention. Open the underlying record.',
            ],
            [
                'title' => 'Review content',
                'body' => 'Check request, documents, status and responsibility in the module. A counter alone is not a basis for a decision.',
            ],
            [
                'title' => 'Follow the result',
                'body' => 'Perform the allowed action in the module, then check stored status and overview.',
            ],
        ],
        'notes' => [
            'A category appears only with the required permissions and module releases.',
            'Pending business work, inbox messages and technical synchronisation errors are different task types.',
        ],
    ],
    'catalogs' => [
        'title' => 'Maintain reference data and language variants',
        'intro' => 'Reference data defines selectable values; changes can affect several workflows.',
        'steps' => [
            [
                'title' => 'Choose the catalog',
                'body' => 'Open Settings and the relevant area, such as Members and club, Sport and facilities or Finance.',
            ],
            [
                'title' => 'Review the entry',
                'body' => 'Find the existing value. Check code, label, order and active state before creating a similar entry.',
            ],
            [
                'title' => 'Maintain language variants',
                'body' => 'Use the offered lookup translations for released languages. Internal codes and existing user input remain unchanged.',
            ],
            [
                'title' => 'Check the effect',
                'body' => 'Check affected forms after saving. Deactivate old values only after reviewing existing usage.',
            ],
        ],
        'notes' => [
            'Translating a label does not release a new interface language. Language availability is centrally managed.',
            'Do not change status codes to bypass a business workflow.',
        ],
    ],
    'message_templates' => [
        'title' => 'Maintain message templates with placeholders',
        'intro' => 'Templates are managed by event, channel and language.',
        'steps' => [
            [
                'title' => 'Choose the template',
                'body' => 'Open Message templates and check event, email or push channel and language. Choose an existing template or an allowed create action.',
            ],
            [
                'title' => 'Edit text',
                'body' => 'Complete subject or title and message. Use only placeholders offered for that event.',
            ],
            [
                'title' => 'Review the preview',
                'body' => 'Check the sample-data preview and resolve invalid placeholders or unsupported formatting. Maintain each required language variant separately.',
            ],
            [
                'title' => 'Check activation',
                'body' => 'Save the authorised variant with the intended active state. Use an offered test action only with its permitted recipient.',
            ],
        ],
        'notes' => [
            'Saving a template does not itself send a circular message.',
            'Sample-data previews do not replace checking actual recipients.',
        ],
    ],

    // Feature guidance updated 2026-12-03; availability remains permission- and release-dependent.
    'material_inventory' => [
        'title' => 'Receive, confirm and return equipment',
        'intro' => 'Shared equipment management connects personal issues, team stock and handover receipts.',
        'steps' => [
            [
                'title' => 'Select stock',
                'body' => 'Open Equipment and select your personal stock or an authorised team. Check the item, size, quantity and, where applicable, shirt number and kit set.',
            ],
            [
                'title' => 'Review the handover',
                'body' => 'Open the linked receipt and check the items and prints actually received. Confirm receipt only after checking; report differences to the equipment manager.',
            ],
            [
                'title' => 'Arrange a return',
                'body' => 'Discuss partial returns, condition and missing items with the responsible person. Authorised managers record the return; then check the remaining stock and receipt.',
            ],
        ],
        'notes' => [
            'Receipt confirmation is not a handwritten signature. Coaches cannot automatically confirm on behalf of players.',
            'The new equipment module requires club release and a compatible app build. Historical documents remain available; a new season does not automatically settle outstanding issues.',
        ],
    ],
    'clubhouse_requests' => [
        'title' => 'Clubhouse: menus, enquiries and reservations',
        'intro' => 'The clubhouse combines published information with personal enquiries and enabled reservation options.',
        'steps' => [
            [
                'title' => 'Check the offer',
                'body' => 'Open Clubhouse and check the published menu and its validity. Ask the clubhouse team about missing allergen information or prices.',
            ],
            [
                'title' => 'Create an enquiry',
                'body' => 'Open the available enquiry area and describe your request. For a reservation, select a resource, start, end and required details; check the date and time zone before submitting.',
            ],
            [
                'title' => 'Follow the response',
                'body' => 'Reopen your enquiry and check its status and requests for information. Add requested details to the existing conversation. Only a confirmed reservation occupies the resource.',
            ],
        ],
        'notes' => [
            'Acknowledgement of an enquiry is not a reservation confirmation. General enquiries do not reserve capacity even when confirmed.',
            'Visibility and actions depend on club release, permission and app version. If submission is uncertain, check existing enquiries first.',
        ],
    ],
    'training_changes' => [
        'title' => 'Cancel and restore individual training sessions',
        'intro' => 'Dated training changes apply to the selected session. Check the team, date and current state before each action.',
        'steps' => [
            [
                'title' => 'Open the session',
                'body' => 'Open team planning and the affected training session. Distinguish the individual date from the recurring weekly schedule and check the occupied area.',
            ],
            [
                'title' => 'Confirm cancellation',
                'body' => 'Use the available cancellation action and provide the required details. Then check the session status. Linked training releases its corresponding dated pitch occupancy.',
            ],
            [
                'title' => 'Check restoration',
                'body' => 'Choose restoration on the cancelled session if available. The system checks new bookings and closures again. If there is a conflict, agree another time or area with the planning team.',
            ],
        ],
        'notes' => [
            'Cancelling an individual session preserves the weekly schedule. Unrelated bookings are not removed.',
            'Restoration requires its own permissions and an available feature version; the app entry may require a new build. Reload after a conflict or stale state.',
        ],
    ],
    'representatives_billing' => [
        'title' => 'Distinguish legal representatives from invoice recipients',
        'intro' => 'Contact details, invoice receipt and access to a child profile are checked separately.',
        'steps' => [
            [
                'title' => 'Select the person',
                'body' => 'Open the correct member or membership application. For families, check each child separately and review the existing legal representatives.',
            ],
            [
                'title' => 'Check the recipient',
                'body' => 'In the available form, explicitly select the member or the appropriate representative as invoice recipient. Check names and usable contact details; clarify missing information first.',
            ],
            [
                'title' => 'Save and verify',
                'body' => 'Save only confirmed information, then check the stored selection. If you cannot edit it, ask the club office for the specific correction.',
            ],
        ],
        'notes' => [
            'An invoice recipient does not automatically receive a login or access to the child profile. Parent access also depends on verified links and the applicable age policy.',
            'Selecting a contact does not automatically correct or resend existing invoices. Do not guess unknown dates of birth or contact details.',
        ],
    ],
    'event_checkin' => [
        'title' => 'Use an event QR code to confirm attendance',
        'intro' => 'Registering for an event and confirming attendance are separate actions.',
        'steps' => [
            [
                'title' => 'Check the event',
                'body' => 'Open the correct event and check the date and your registration. Authorised organisers check the check-in window and use the corresponding QR poster.',
            ],
            [
                'title' => 'Open the QR code',
                'body' => 'Scan the event QR code with your device and open the offered app entry. Check the club and event. Sign in with your own account if required.',
            ],
            [
                'title' => 'Confirm attendance',
                'body' => 'Explicitly confirm your own attendance within the enabled time window. Check the saved status after the response; if a request times out, reload first.',
            ],
        ],
        'notes' => [
            'Scanning alone does not confirm attendance or replace event registration. Do not use another person’s account to check in.',
            'The app entry requires a compatible native build and configured app links. Contact the organiser on site if the entry is unavailable.',
        ],
    ],
    'module_availability' => [
        'title' => 'Understand missing modules and pilot access',
        'intro' => 'Menu entries depend on the club, module release, app profile and your functional permission.',
        'steps' => [
            [
                'title' => 'Check the club context',
                'body' => 'Check the selected club and account. Reopen the app to load current releases. Do not compare views from different clubs.',
            ],
            [
                'title' => 'Clarify the release',
                'body' => 'Ask your club administrator whether the module is off, in pilot mode or enabled for everyone eligible. A pilot can include selected roles, profiles or test accounts only.',
            ],
            [
                'title' => 'Report the specific access issue',
                'body' => 'Tell support the module, club, app version and action performed. An old app build may still show a blocked icon; that does not grant access to its data.',
            ],
        ],
        'notes' => [
            'A module release does not replace data or administrative permissions. App releases do not disable all corresponding web modules.',
            'Chat translation, facility status and pitch reservations can be released separately. An available help article is not proof of release.',
        ],
    ],
    'account_security' => [
        'title' => 'Sign-in, additional verification and session expiry',
        'intro' => 'Web and app use club sign-in; an additional verification step may be required by your role and enabled security policy.',
        'steps' => [
            [
                'title' => 'Use the correct entry',
                'body' => 'Open the official entry for the intended club and environment. Use your existing account. Disabled invitations for new accounts do not mean you should create a second account.',
            ],
            [
                'title' => 'Complete the security prompt',
                'body' => 'Follow the sign-in prompts and any additional verification. Never put passwords, one-time codes or recovery codes into a support ticket or chat.',
            ],
            [
                'title' => 'Sign in after expiry',
                'body' => 'Sign in again after a session expires and reload the affected view. Check the saved state before repeating an action whose outcome was unclear.',
            ],
        ],
        'notes' => [
            'Web sessions end after one hour of inactivity; the separate overall SSO limit still applies. This web rule does not promise identical native app session duration.',
            'Additional verification depends on role and enabled policy. If a second factor is lost, contact the responsible administrator through the established recovery process.',
        ],
    ],
    'module_management' => [
        'title' => 'Manage app module releases as a club administrator',
        'intro' => 'App → App module releases controls availability for each club without replacing functional permissions.',
        'steps' => [
            [
                'title' => 'Select club and module',
                'body' => 'Switch to the intended club and open App → App module releases. Check the active module option and intended app profiles.',
            ],
            [
                'title' => 'Define the audience',
                'body' => 'Choose Off, Pilot or On. For a pilot, select roles, active profiles or explicit test accounts; these selection types are combined with OR. Review the user preview.',
            ],
            [
                'title' => 'Save with a reason',
                'body' => 'Enter the reason and save. If a version conflict occurs, reload the current state and review your selection again. Verify with an intended account and an excluded account.',
            ],
        ],
        'notes' => [
            'Sports facility requires the overall release and the relevant section release. Chat translation can be disabled independently of chat.',
            'Only club administrators change these releases. Pilot access grants no new data permissions; Off does not delete historical chats.',
        ],
    ],
    'material_stocktaking' => [
        'title' => 'Manage equipment stock, stocktaking and season closure',
        'intro' => 'Shared equipment management tracks warehouse stock, teams, personal issues and repairs with an auditable history.',
        'steps' => [
            [
                'title' => 'Check items and origin',
                'body' => 'Open Equipment and check items, quantity or individual tracking, sizes and kit sets. Review historical evidence before accepting opening balances.',
            ],
            [
                'title' => 'Record a movement or count',
                'body' => 'Select the source and destination of a handover and check the quantity and responsible person. For stocktaking, enter the actual count and a reason; differences are recorded as movements.',
            ],
            [
                'title' => 'Close the season deliberately',
                'body' => 'Review remaining seasonal issues. Record actual returns or confirm an offered transfer. Then check outstanding personal stock and movement records.',
            ],
        ],
        'notes' => [
            'Kit sets are summaries, not additional stock. Changing catalogue prints does not alter historical receipts.',
            'Disposal, stocktaking and season closure require separate permissions. The new system must be released for the club; do not resume old parallel recording workflows.',
        ],
    ],
    'clubhouse_menu_import' => [
        'title' => 'Import, review and publish clubhouse menus',
        'intro' => 'A document import creates a reviewable working copy. Only the separate publishing action makes content visible.',
        'steps' => [
            [
                'title' => 'Prepare the document',
                'body' => 'Open Clubhouse → Menus. Select PDF, DOCX, JPEG or PNG up to 10 MiB. Save old DOC files as DOCX or PDF first and check that AI processing is enabled.',
            ],
            [
                'title' => 'Review the result',
                'body' => 'Start the import explicitly and open the result for review. Check sections, dishes, prices and declared allergens. Correct uncertain values manually; a missing price or allergen entry is not a reliable zero value.',
            ],
            [
                'title' => 'Apply and publish',
                'body' => 'Apply the reviewed content to the working copy. Check language version, channel and validity, then publish separately with the required permission. Check the public view afterwards.',
            ],
        ],
        'notes' => [
            'Document content is not translated automatically. Maintain required language versions explicitly and check the offered content fallback.',
            'AI processing may incur costs. If the job status is uncertain, check the existing import before starting again. Importing or applying content does not publish it.',
        ],
    ],
    'contribution_decisions' => [
        'title' => 'Compare season contributions and make an explicit decision',
        'intro' => 'Where this feature version is available, the decision dialog compares calculated contributions with existing positions.',
        'steps' => [
            [
                'title' => 'Open the calculation',
                'body' => 'Open the individual calculation or a season-run row. Check the member, season and calculation mode. If several teams exist without a valid default, select the correct team explicitly.',
            ],
            [
                'title' => 'Review the comparison',
                'body' => 'Compare tariff, gross amount, discount, net amount, existing amount and difference. Read the stated editability reason. Resolve missing tariffs or ambiguous invoices first.',
            ],
            [
                'title' => 'Confirm the decision',
                'body' => 'Choose a new draft, keep the existing contribution or make a permitted adjustment as offered. If underlying data changes, load a fresh preview and check the saved invoice afterwards.',
            ],
        ],
        'notes' => [
            'Keeping the existing contribution is the default. Selecting a team changes neither player assignments nor the club-wide season strategy.',
            'A Bexio invoice is not editable solely because of its local status. Do not bypass blocked external adjustments by cancellation; this decision sends and pays nothing.',
        ],
    ],
    'migration_reviews' => [
        'title' => 'Resolve member and application migration review cases',
        'intro' => 'The worklist shows outstanding business reviews and links to the existing editing forms.',
        'steps' => [
            [
                'title' => 'Find the review case',
                'body' => 'Open the available migration review list for members or applications. Use search and processing state and read the specific review reason.',
            ],
            [
                'title' => 'Add verified details',
                'body' => 'Open the linked record. Clarify missing birth dates, representatives or invoice recipients using reliable information. For applications, check country, nationality and gender in the offered selection lists.',
            ],
            [
                'title' => 'Verify the result',
                'body' => 'Save the correction and reload the worklist. Check the current reason and processing state. Leave unresolved information open and refer it to the responsible person.',
            ],
        ],
        'notes' => [
            'Unknown historical selection values require an explicit new selection. Do not guess personal details or automatically replace existing free text.',
            'The list does not authorise a new import. Existing manual corrections and historical evidence remain preserved.',
        ],
    ],
    'approval_context' => [
        'title' => 'Review business context in the approval centre',
        'intro' => 'Lists and previews show relevant details such as person, team, season, amount, creator and dates.',
        'steps' => [
            [
                'title' => 'Select the item',
                'body' => 'Open the approval centre and the appropriate queue. Check the business context rather than relying on a technical number alone.',
            ],
            [
                'title' => 'Compare the preview',
                'body' => 'Open the item and compare amounts, positions and affected people with the supporting evidence. Note explicit gaps in history, positions or creator information.',
            ],
            [
                'title' => 'Make a reasoned decision',
                'body' => 'Use the offered decision only after review and provide the required details. If the item has changed in the meantime, reload and review the current version.',
            ],
        ],
        'notes' => [
            'A missing historical creator is not guessed. Clarify incomplete evidence before approving it.',
            'Additional context grants no extra decision permissions and does not trigger an automatic payment.',
        ],
    ],
    'team_automation' => [
        'title' => 'Check automatic team scheduling',
        'intro' => 'Automatic planning adds sessions only according to enabled club and team settings.',
        'steps' => [
            [
                'title' => 'Check the foundations',
                'body' => 'Open season and team planning. Check the active schedule, team assignment and regular or indoor training times.',
            ],
            [
                'title' => 'Configure automation deliberately',
                'body' => 'Review the offered automatic scheduling setting for each team. Enable only the intended scope, then check the dated sessions.',
            ],
            [
                'title' => 'Resolve conflicts',
                'body' => 'Check the calendar, existing manual sessions and pitch conflicts. Resolve differences through the provided editing actions; do not start a second planning run to bypass uncertain results.',
            ],
        ],
        'notes' => [
            'Configured automation does not mean a scheduled background process is active on every environment. Ask the administrator about operational status.',
            'Association synchronisation and scheduling are separate workflows. Synchronisation does not authorise overwriting existing manual data.',
        ],
    ],
    'provider_settings' => [
        'title' => 'Configure integrations, delivery and language variants',
        'intro' => 'Stored credentials, a successful connection and functional release are separate steps.',
        'steps' => [
            [
                'title' => 'Check the club and connection',
                'body' => 'Open the authorised club or integration settings and select the correct provider. Check the displayed connection state and, where relevant, the connected company.',
            ],
            [
                'title' => 'Enable the specific function',
                'body' => 'For SMTP, check delivery status; for AI, budget and feature release; for social media, the specific account connection. Use only the offered checks and consider their possible effects.',
            ],
            [
                'title' => 'Check language and result',
                'body' => 'Maintain required German and English versions of dynamic templates and lookups and check the documented fallback. Verify the displayed state after saving.',
            ],
        ],
        'notes' => [
            'A stored key enables neither delivery nor publishing nor automatic follow-up imports. Additional OAuth authorisation may be required.',
            'Free text and imported originals are not translated automatically. Never copy keys or credentials into help content or support tickets.',
        ],
    ],
    'owner_workspace' => [
        'title' => 'Use the platform workspace and club-specific support',
        'intro' => 'The platform workspace combines authorised club management, setup, migration and operational overviews.',
        'steps' => [
            [
                'title' => 'Select the club deliberately',
                'body' => 'Open the platform workspace with an authorised account. Select the club card and check the target club before setup, diagnostics or support access.',
            ],
            [
                'title' => 'Check the workspace',
                'body' => 'Open the appropriate setup, migration, billing or SMTP area. Review summaries and details; import previews and invoice previews are not yet committed execution.',
            ],
            [
                'title' => 'Check the support context',
                'body' => 'If needed, start the designated club-specific support mode. Observe the visible context indicator and end the mode after the task. Read-only user diagnostics grant no write permission.',
            ],
        ],
        'notes' => [
            'Platform functions require separate permissions. Support access is personally audited and is not a general club role.',
            'Billing previews are not automatic invoicing or real bank payments. Review provider access, domain activation and publication separately.',
        ],
    ],
];
