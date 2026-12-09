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
        'title' => 'Review member registrations with permission',
        'intro' => 'Registrations is the authorised review view for submitted membership or trial-training requests.',
        'steps' => [
            [
                'title' => 'Open Registrations',
                'body' => 'Open Registrations from the module menu if available. Find the application and check person, status and team.',
            ],
            [
                'title' => 'Review details and attachments',
                'body' => 'Open the detail view and check released information and available attachments. Download only documents needed for your task.',
            ],
            [
                'title' => 'Choose assignment or status action',
                'body' => 'Use offered editing, team assignment or status actions. Check their scope and complete required fields before confirming.',
            ],
            [
                'title' => 'Check the new state',
                'body' => 'Reload the confirmed application and inspect status and assignment. After a conflict or unclear network result, check the current state first.',
            ],
        ],
        'notes' => [
            'Coaches handle only authorised team-related applications; this does not grant general admission or financial rights.',
            'Accepted applications may remain traceable in Registrations even when no longer shown in My Teams.',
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
];
