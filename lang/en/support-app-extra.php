<?php

// Public instructions for additional app modules.
return [
    'training' => [
        'title' => 'Plan a training session and share with coaches',
        'intro' => 'Plan training supports authorised preparation, saved plans and suggestions that are explicitly accepted.',
        'steps' => [
            [
                'title' => 'Open the planner',
                'body' => 'Open Plan training from the module menu and select an offered team. Check existing saved sessions before generating a new plan.',
            ],
            [
                'title' => 'Set the parameters',
                'body' => 'Enter the displayed training parameters, including player count, goal and constraints. Review them and deliberately start the available creation action.',
            ],
            [
                'title' => 'Review and edit',
                'body' => 'Wait for the loaded plan and professionally check its setup and sequence. Use offered editing or comparison. Apply a suggestion only with the explicit acceptance action.',
            ],
            [
                'title' => 'Use collaboration and PDF',
                'body' => 'Open offered collaboration for authorised coaches or the PDF preview. Check the current plan before sharing or exporting.',
            ],
        ],
        'notes' => [
            'AI features require club permission and provider configuration. A suggestion is not automatically a reliable training instruction.',
            'After an uncertain creation result, check the existing job rather than repeatedly starting paid requests.',
        ],
    ],
    'facilities' => [
        'title' => 'Check facility status and closures',
        'intro' => 'Facility status shows the club’s configured pitches and their current state.',
        'steps' => [
            [
                'title' => 'Open facility status',
                'body' => 'Open Facility status from the module menu or the offered status view in pitch occupancy. Check the selected club.',
            ],
            [
                'title' => 'Read the facility card',
                'body' => 'Read the relevant facility card, current status and notes. Another facility can have a different status.',
            ],
            [
                'title' => 'Change status with permission',
                'body' => 'If a status action is offered, choose the appropriate configured status and review other details. Deliberately confirm the change and check the refreshed state.',
            ],
            [
                'title' => 'Clarify conflicting information',
                'body' => 'Reload if information differs. Clarify an unexplained closure with the responsible club office instead of bypassing it through another booking.',
            ],
        ],
        'notes' => [
            'Status changes require specific permissions. Seeing a facility does not grant permission to release it.',
            'Facility status and an approved reservation are separate information. Follow the club’s requirements for actual use.',
        ],
    ],
    'challenge' => [
        'title' => 'Play the club challenge and view rankings',
        'intro' => 'The club challenge offers shooting and goalkeeping. Availability depends on club release.',
        'steps' => [
            [
                'title' => 'Open the challenge',
                'body' => 'Open Club challenge from the module menu if enabled. Check the displayed club and game options.',
            ],
            [
                'title' => 'Choose discipline and round',
                'body' => 'Choose penalty shooting or saving. Start a club round for possible ranking or unranked training.',
            ],
            [
                'title' => 'Play ten attempts',
                'body' => 'When shooting, choose a corner to match the power bar. When saving, watch the flight direction and react in time. Follow the on-screen instructions until the round ends.',
            ],
            [
                'title' => 'Check the result',
                'body' => 'Read the round result and ranking-transfer confirmation. Open rankings and select the offered discipline. If transfer fails, use only the offered result retry.',
            ],
        ],
        'notes' => [
            'A local practice round is not automatically a saved club-ranking entry. The displayed saving status remains authoritative.',
            'Starting a new challenge or resetting rankings is a separate administrative action with significant consequences.',
        ],
    ],
    'sponsor_run' => [
        'title' => 'Participate in a sponsored run and follow pledges',
        'intro' => 'Sponsored run brings together enabled events, participants and sponsor pledges.',
        'steps' => [
            [
                'title' => 'Select an event',
                'body' => 'Open Sponsored run and select an enabled event. Check season, date and the offered personal, team or helper view.',
            ],
            [
                'title' => 'Check participants',
                'body' => 'Open yourself or someone you may represent. Review tasks and existing pledges. Parents deliberately select the correct child.',
            ],
            [
                'title' => 'Create a sponsor link deliberately',
                'body' => 'Open the offered QR/sharing view. Read the name-sharing consent and create the link only after explicit confirmation. Check it before forwarding.',
            ],
            [
                'title' => 'Review laps and results',
                'body' => 'Authorised helpers record laps or check-in using offered actions. Review draft and preview before a binding release. Invoice status can be viewed with permission.',
            ],
        ],
        'notes' => [
            'Seeing an event does not grant helper, release or administration rights.',
            'A public sponsor link shares released details. It does not enable private invoicing or payment actions.',
        ],
    ],
    'registrations' => [
        'title' => 'Search applications and check admission progress',
        'intro' => 'The app module shows authorised membership and trial-training requests; admission, licensing and contribution remain separate.',
        'steps' => [
            [
                'title' => 'Open Applications',
                'body' => 'Open Applications in the correct club and check team and filters. Completed applications are hidden by default; include them through the offered search option when needed.',
            ],
            [
                'title' => 'Review details',
                'body' => 'Open the request and check released details, evidence and admission progress. A saved application or positive coach feedback is not final club admission.',
            ],
            [
                'title' => 'Use an authorised action',
                'body' => 'Use only offered editing, assignment and process actions. Use web administration for the full guided admission workflow where needed. Reload the current state after conflicts.',
            ],
        ],
        'notes' => [
            'Coaches see only permitted team-related details. This grants no private representative, identity-document or financial data.',
            'The search switch deletes no completed applications and requires a compatible app build. General status changes do not bypass admission or licence permissions.',
        ],
    ],
    'approvals' => [
        'title' => 'Handle pending work and approvals in the app',
        'intro' => 'Authorised administration roles see server-enabled pending-work tiles on Today.',
        'steps' => [
            [
                'title' => 'Review Today’s pending work',
                'body' => 'Open Today and review offered tiles and counts for change requests, registrations, pitch requests, expenses, bus and documents.',
            ],
            [
                'title' => 'Open a category',
                'body' => 'Tap the required category. Check list and filters because a count is an overview, not an individual application.',
            ],
            [
                'title' => 'Review the request and evidence',
                'body' => 'Open the item and check person or resource, period and available evidence. For expenses, inspect line items and transfer status.',
            ],
            [
                'title' => 'Confirm a decision deliberately',
                'body' => 'Choose the offered approval, rejection or change action and complete required details. Then check the current item status. After an unclear result, reload first.',
            ],
        ],
        'notes' => [
            'Tiles and actions depend on specific permissions, not just a role label. Missing tiles do not grant indirect administrative access.',
            'An approval does not execute an actual bank payment. Check consequences before each binding decision.',
        ],
    ],
    'getting_started' => [
        'title' => 'Find your way around Today and the menus',
        'intro' => 'The start screen shows relevant modules, upcoming events and authorised work without repeating every function.',
        'steps' => [
            [
                'title' => 'Check account and club',
                'body' => 'Read the club name in the header and inspect Profile if needed. Switch to the intended club before editing.',
            ],
            [
                'title' => 'Open key modules',
                'body' => 'Use Expenses, Members, the centre chat button and Events in the bottom navigation where enabled. The menu contains additional modules.',
            ],
            [
                'title' => 'Review upcoming events',
                'body' => 'Open an upcoming event on Today and check yourself or the person you represent. Respond within the event itself.',
            ],
            [
                'title' => 'Use getting started and help',
                'body' => 'Use offered getting-started tasks for your role. If an action is unclear, open Help & Support and find its guide.',
            ],
        ],
        'notes' => [
            'Accounts do not all see the same modules or tasks. The server decides from club configuration and personal permissions.',
            'An introduction does not grant permission or make business changes without your explicit action.',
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
            'Recipient selection alone grants no login. Legal U18 representatives with an approved valid relationship and enabled, verified personal access receive the five child dossier permissions; from age 18, individual permissions and consent apply.',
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
    'sports_facility_sections' => [
        'title' => 'Sports facility: use status and pitch reservations separately',
        'intro' => 'Sports facility combines two independently released sections.',
        'steps' => [
            [
                'title' => 'Open Sports facility',
                'body' => 'Open Sports facility in the module menu. Check whether facility status, pitch reservations or both are available to you.',
            ],
            [
                'title' => 'Read the status',
                'body' => 'Select facility status for current closures and notices. An available status does not replace a reservation; also check the calendar before booking.',
            ],
            [
                'title' => 'Check a reservation',
                'body' => 'Open pitch reservations and check the calendar or list. Distinguish pending requests from approved bookings. The pending-items entry opens outstanding requests directly.',
            ],
        ],
        'notes' => [
            'An error in the status section does not necessarily affect reservations. Check the other section separately.',
            'If both sections are missing, ask your club administrator about profile and release. The combined navigation requires a compatible app build.',
        ],
    ],
    'support_updates' => [
        'title' => 'Use support diagnostics and the app update notice',
        'intro' => 'New app versions can attach technical diagnostics to a ticket and display an available update notice.',
        'steps' => [
            [
                'title' => 'Search help',
                'body' => 'Open Help and Support and search for the feature or error first. Select App or Web administration to match the affected workflow.',
            ],
            [
                'title' => 'Review ticket diagnostics',
                'body' => 'Describe the club, time, steps and expected result. Before submitting, review the available diagnostics option; it is enabled by default and can be deselected.',
            ],
            [
                'title' => 'Open an update deliberately',
                'body' => 'If an update banner appears, open the offered store or TestFlight link deliberately and check the correct app. After installation, repeat the affected workflow.',
            ],
        ],
        'notes' => [
            'Diagnostics contain sanitised technical events and device/version details, not passwords or message content. Do not add credentials to the ticket either.',
            'No banner appears without an actual published release in the catalogue. Updates are optional; the form and banner require a compatible native build.',
        ],
    ],
    'registration_access' => [
        'title' => 'Register a personal account and return to the app',
        'intro' => 'Account registration, club assignment and a membership application are separate workflows.',
        'steps' => [
            [
                'title' => 'Open registration',
                'body' => 'Use the registration entry offered by the app and check the club. Enter your own email and correct personal details. If you already have an account, sign in normally.',
            ],
            [
                'title' => 'Verify your email',
                'body' => 'Open the verification link in the received message. Use Open app on the continuation page. If the browser blocks the switch, open the app yourself and start sign-in.',
            ],
            [
                'title' => 'Check access',
                'body' => 'After sign-in, check the account, club and available modules. Automatic assignment requires a unique verified identity and an enabled club matching process; ask the club office about ambiguous cases.',
            ],
        ],
        'notes' => [
            'A registered or locally activated account is not yet membership, an invitation or general administrative permission. Coaching and technical leadership roles are checked against current assignments.',
            'Automatic return to the app requires a compatible native build. Do not use another parent’s email or create repeated accounts to resolve an uncertain assignment.',
        ],
    ],
    'representative_access' => [
        'title' => 'Check effective parent and representative permissions',
        'intro' => 'Contact details, verified personal access and permissions for a child are managed separately.',
        'steps' => [
            [
                'title' => 'Check the child and relationship',
                'body' => 'Open the authorised child or representative view. Check the confirmed current relationship. An additional mother or father contact alone does not grant personal access.',
            ],
            [
                'title' => 'Review effective permissions',
                'body' => 'Approved valid legal representatives with enabled, verified access receive viewing, events, documents, invoices and change requests until the child’s eighteenth birthday. Check the effective permissions shown in Profile.',
            ],
            [
                'title' => 'Resolve a specific difference',
                'body' => 'From age 18, stored individual permissions and required consent apply. If data or actions are missing, tell the club office the child and module. Available representative actions may also be offered with a single functional permission.',
            ],
        ],
        'notes' => [
            'App entry and web portal entry have separate requirements. Entry grants no additional module permissions; blocks, expiry and revocation are checked afresh.',
            'Invoice receipt and chat consent for a child’s own account under 13 are separate decisions. Do not interpret existing contact details as login approval.',
        ],
    ],
    'privacy_requests' => [
        'title' => 'Request account deletion and follow its progress',
        'intro' => 'An account deletion request starts a personal privacy review and does not automatically end membership.',
        'steps' => [
            [
                'title' => 'Open privacy settings',
                'body' => 'In Profile, open Privacy and chat permissions and check the account and club. Choose Request account deletion if available.',
            ],
            [
                'title' => 'Confirm deliberately',
                'body' => 'Read the confirmation dialog and explicitly confirm the intended request. The existing support area must be enabled. If the outcome is uncertain, check the displayed request status first.',
            ],
            [
                'title' => 'Answer follow-up questions',
                'body' => 'Follow the personal case in Help and Support. Clarify identity, scope, other club access and required retention with the club office. A closed case alone does not mean technical deletion has been performed.',
            ],
        ],
        'notes' => [
            'Membership, invoices, documents and the shared sign-in account are not automatically deleted. Leaving the club is a separate matter.',
            'The profile feature requires a compatible app build. Actual deletion of data or access is reviewed and documented separately.',
        ],
    ],
    'child_chat_consent' => [
        'title' => 'Approve chat for a child’s own account under 13',
        'intro' => 'Chat consent is separate from parent access to the child’s dossier and from the club module release.',
        'steps' => [
            [
                'title' => 'Use an authorised parent account',
                'body' => 'Open Privacy and chat permissions in Profile with your own authorised parent account. Select the correct child. A contact entry or unconfirmed relationship does not authorise a decision.',
            ],
            [
                'title' => 'Review the decision',
                'body' => 'Read the safety notice and confirm legal authority in the dialog. Complete the requested fresh authentication, then deliberately grant or revoke consent.',
            ],
            [
                'title' => 'Check current status',
                'body' => 'Check the saved decision. If another change occurred, reload the current state. Changes to the relationship or verification may require fresh consent.',
            ],
        ],
        'notes' => [
            'From the thirteenth birthday, this child consent is no longer required. Club release, module, team and contact permissions still apply; consent does not open a restricted chat pilot.',
            'Clarify unknown dates of birth with the club office first. Revocation does not instantly remove previously read content from every device.',
        ],
    ],
    'expense_match_rules' => [
        'title' => 'Assign referee and kit laundry expenses to an SFV match',
        'intro' => 'For each regular SFV match, the club may have only one active line per category: referee or kit laundry.',
        'steps' => [
            [
                'title' => 'Select a match in the club context',
                'body' => 'Open the expense line and select the offered match for the team and season. Check match number and category. A name or date alone does not replace a confirmed SFV match assignment.',
            ],
            [
                'title' => 'Resolve duplicates',
                'body' => 'If the category is already claimed, clarify the existing case with the responsible person. Open, submitted, approved and paid expenses still hold the claim; using another account does not bypass it.',
            ],
            [
                'title' => 'Document an exception',
                'body' => 'For a tournament or other event, use only the explicit exception option. Enter the event name and a meaningful reason of at least ten characters. Review the line again before submission.',
            ],
        ],
        'notes' => [
            'The two categories are independent. Existing lines are not assigned retrospectively; material changes and submission require the appropriate assignment.',
            'Final rejection or deactivation may release a claim. Reopening checks it again; do not duplicate receipts to bypass the check.',
        ],
    ],
    'invoice_history' => [
        'title' => 'Check invoice history, original PDFs and payment balances',
        'intro' => 'Imported original invoices and newly created club invoices may have different evidence and editing options.',
        'steps' => [
            [
                'title' => 'Open an authorised invoice',
                'body' => 'Open invoices for the correct person and check season or period and filters. For representatives, effective invoice permission and app module release also apply.',
            ],
            [
                'title' => 'Compare the original and display',
                'body' => 'Open the offered original PDF and compare recipient, positions, amount and current payment balance. Historical mixed services or missing periods are not replaced with an invented season.',
            ],
            [
                'title' => 'Report a difference',
                'body' => 'Tell the club office the invoice reference and affected field. If an original is temporarily unavailable, reload before creating a new invoice.',
            ],
        ],
        'notes' => [
            'An imported historical invoice is not a new claim or an instruction to pay again. Check its displayed balance separately.',
            'An accounting connection grants no general editing, delivery or payment permission. Do not overwrite historical originals to make corrections.',
        ],
    ],
    'ai_features' => [
        'title' => 'Use AI suggestions deliberately and check their limits',
        'intro' => 'AI features require the relevant platform release, club policy, functional permission and configured connection.',
        'steps' => [
            [
                'title' => 'Check feature and context',
                'body' => 'Check the correct club and specific offered action, such as receipt analysis, training planning or chat editing. App language and chat translation remain separate.',
            ],
            [
                'title' => 'Start deliberately',
                'body' => 'Read the processing and cost notice. Start only the intended job and, if processing takes longer, check its existing status before requesting it again.',
            ],
            [
                'title' => 'Review the result',
                'body' => 'Compare suggestions with the original. Correct names, amounts, allergens and dates using reliable information. Applying, saving, submitting and publishing remain separate actions where offered.',
            ],
        ],
        'notes' => [
            'AI approval grants no new functional permission. Budget, privacy approval, role policy and emergency stops may further restrict an offered feature.',
            'Uncertain jobs may retain reserved costs. Do not assume automatic retries and never enter keys in support requests.',
        ],
    ],
    'shared_expense_receipts' => [
        'title' => 'Share email content, PDFs and images as expense evidence',
        'intro' => 'A compatible app build provides a sharing wizard for explicitly supplied content; it does not read a mailbox.',
        'steps' => [
            [
                'title' => 'Share content to ClubUnio',
                'body' => 'Share a PDF, image or available email text to the app. On iOS the extension stages the delivery; then open the main app yourself. If Apple Mail does not share text, copy it or use Print → PDF preview → Share.',
            ],
            [
                'title' => 'Select club and expense',
                'body' => 'Check account and club before uploading. Select an existing open expense or create a new one. When switching context, do not reuse sources from another account or club.',
            ],
            [
                'title' => 'Review suggestions and files',
                'body' => 'Check amount, date, match and every file. Assign each source explicitly to a line; referee and laundry lines require a match or a reasoned exception. After saving, check the existing expense before retrying.',
            ],
        ],
        'notes' => [
            'Shared sender details and analysis values are unverified suggestions. An email without an attachment can become a PDF from visible text; shared URLs are not fetched.',
            'AI analysis requires separate approval and budget. Sharing prepares or saves evidence but grants no approval or payout. iOS signing and device acceptance are separate prerequisites.',
        ],
    ],
    'invoice_payment_tests' => [
        'title' => 'Understand payment notices and enabled test checkouts',
        'intro' => 'An offered payment action depends on the invoice, outstanding amount, club release and specific provider binding.',
        'steps' => [
            [
                'title' => 'Check the invoice',
                'body' => 'Open the correct invoice and check recipient and outstanding amount. If a payment action is missing, do not substitute unrelated links or payment routes.',
            ],
            [
                'title' => 'Read the test label',
                'body' => 'Before an enabled test, read whether it is a simulation or sandbox. Use only the explicitly intended test data. A simulation performs no real payment or invoice posting.',
            ],
            [
                'title' => 'Check return and status',
                'body' => 'Return to the app after the test and reload the current status. A browser return alone is not proof of payment. If the result is uncertain, check the existing attempt before starting another.',
            ],
        ],
        'notes' => [
            'Sandbox and simulation workflows do not authorise real payments. Existing test implementation does not automatically enable PROD online payments.',
            'A running attempt does not silently switch provider. App build, module permission and account release are additional requirements.',
        ],
    ],
    'federation_status' => [
        'title' => 'Check SFV status and automatic match adoption',
        'intro' => 'Known association matches can be adopted through the active season when team automation is enabled.',
        'steps' => [
            [
                'title' => 'Open the team and SFV status',
                'body' => 'Open team planning and the offered SFV status tab. Check team and season and select All if needed.',
            ],
            [
                'title' => 'Read the adoption state',
                'body' => 'Distinguish adopted, removed, awaiting automation, manual workflow and review required. Pending does not mean a session has been created. Missing definitive kick-off times require clarification.',
            ],
            [
                'title' => 'Use manual actions deliberately',
                'body' => 'For teams without automation, use only the offered manual adoption step. With automation enabled, do not create parallel manual events for pending rows. Check the event actually created in the calendar.',
            ],
        ],
        'notes' => [
            'Known matches through season end do not guarantee association matches that have not been supplied yet. Training retains its separate planning horizon.',
            'The new status tab requires a compatible app build. Manual changes and removed events remain protected; a review notice is not a pitch reservation.',
        ],
    ],
    'expense_review_accounting' => [
        'title' => 'Review expense approval and accounting transfer',
        'intro' => 'Receipt review, payment approval and confirmed payment are separate steps.',
        'steps' => [
            [
                'title' => 'Check receipt and match',
                'body' => 'Compare detected SFV match number, date, team and amount with the original. Review added kit laundry. Your own pending referee upload may allow this step in the same expense; pending uploads must complete before approval.',
            ],
            [
                'title' => 'Confirm the status',
                'body' => 'Check positions, recipient and active member bank account. Rejection requires a reason of 10 to 500 characters. Unchanged imported historical lines may qualify for a narrow exception; new or modified positions require normal match checks.',
            ],
            [
                'title' => 'Read transfer status',
                'body' => 'With integration enabled, payment approval creates an accounting job. Bexio receives a supplier invoice draft with checked attachments and applicable IBAN/recipient address. ERPNext sends positions but does not yet upload files. Review transfer notices and the subsequently reconciled payment state.',
            ],
        ],
        'notes' => [
            'ClubUnio creates no payment orders. Full payment is adopted only when amount and currency match. Have uncertain existing jobs checked first. Activation does not automatically transfer previously approved expenses; older apps may still ask for review notes.',
        ],
    ],
    'team_push_delivery' => [
        'title' => 'Understand team push notifications and invitations',
        'intro' => 'Team changes, cancellation and existing reminders may generate additional mobile notifications.',
        'steps' => [
            [
                'title' => 'Check the event',
                'body' => 'Open the affected event and check club, your account or represented child and current status.',
            ],
            [
                'title' => 'Check the device',
                'body' => 'Review app sign-in, active device session and operating system notification permission. Without an active app/device binding, no device job is created.',
            ],
            [
                'title' => 'Identify the invitation',
                'body' => 'A selected club dossier may receive an invitation for its account and representatives with event permission. Freely entered guest names have no automatic account assignment.',
            ],
        ],
        'notes' => [
            'A provider job does not prove display on the device. Cancelled events receive no reminder; silent background adoption sends no creation or change messages.',
        ],
    ],
];
