<?php

return json_decode(<<<'JSON'
{
  "wallet_text": "The digital membership card uses the member and club details approved for the card. Its QR code leads to a server-side check of current validity. If you use a configured wallet feature, the details intended for the pass are passed to Apple Wallet or Google Wallet. Wallet storage is handled through the respective provider and requires the relevant feature to be configured.",
  "wallet_title": "Membership card and wallet",
  "ai_text": "When your club configures and approves AI features, the texts, queries and explicitly included club documents needed for the selected workflow may be sent to OpenAI. The club can use its own project connection or one managed by ClubUnio. Knowledge stores and document approvals are managed for each club. Usage is logged for budget and operational purposes. Chat message translation uses the separately approved translation feature.",
  "ai_title": "Optional AI and club knowledge",
  "privacy_intro": "This policy applies to the ClubUnio website and the ClubUnio app for iOS and Android.",
  "controller_title": "Responsibility and contact",
  "controller_name": "ClubUnio Teixeira Peixoto",
  "controller_owner": "Sole proprietor: Davide Jose Teixeira Peixoto",
  "controller_text": "ClubUnio Teixeira Peixoto, the sole proprietorship of Davide Jose Teixeira Peixoto, operates the website and app. Your club generally determines how membership and club data is processed. ClubUnio processes this data on the club’s behalf and is responsible for its own enquiries and operations.",
  "website_title": "Website and enquiries",
  "website_text": "When you visit, technical access data such as your IP address, access time and requested page may be processed to provide and secure the site. The site uses technical session cookies. Submitting the form temporarily stores your contact and club details and message in encrypted form and records them in the ERPNext CRM operated by ClubUnio so we can respond and prepare a quote. Further inquiries are added to the existing lead as new notes. The local temporary copy is deleted after successful delivery. When spam protection is enabled, Google reCAPTCHA processes technical data such as IP address and browser information when you submit the form. When audience measurement is enabled, the site loads Google Analytics after you consent. Google Analytics measures page views and may set cookies. You can change your choice under Analytics settings.",
  "appdata_title": "Data in the app",
  "appdata_text": "Depending on your club role and the features you use, the app processes account and session data, profile photos, membership and family details, parent links, teams, events and participation, messages, attachments, documents, membership fees and expenses. The backend also handles tasks, assignments, approvals and personal views. This supports sign-in, club administration, communication and club workflows. Access is limited to authorised users. Junior members’ data is handled in the club context with roles for parents and designated staff.",
  "permissions_title": "Camera, files and notifications",
  "permissions_text": "With your permission, the app can use your camera or accept selected photos and files, for example for attachments or receipts. When push is enabled, device push identifiers and notification content may be processed through Google Firebase Cloud Messaging and, on Apple devices, through Apple Push Notification Service. You can manage notifications in your device settings.",
  "hosting_title": "Hosting, backups and recipients",
  "hosting_text": "ClubUnio hosts its platform in the EU. Backups are also kept in the EU. Depending on club settings, documents may be processed in separately selected storage. Approved integrations such as Bexio or SFV process data according to the enabled feature. Push services, external storage and other approved services are subject to their respective processing locations and agreed privacy safeguards.",
  "retention_title": "Retention and deletion",
  "security_title": "Data security",
  "security_text": "We are required to protect personal data through technical and organisational measures appropriate to the risk. Complete security cannot be guaranteed. This notice does not restrict our statutory duties or the rights of data subjects. Contractual liability is governed by the terms validly agreed between the parties and mandatory law.",
  "retention_text": "We retain data while needed for its purpose, legal obligations or the protection of legal claims. Club records may be retained after app access ends. Backup copies are overwritten according to the applicable backup cycle.",
  "rights_title": "Your rights and deletion requests",
  "rights_text": "You can request access, correction or deletion and exercise other rights under applicable law. To request deletion of your app account, email the address below with your club name and account email. We verify your identity and work with your club to determine which data can be deleted and which must be retained. You can also contact your club about club records. You may lodge a complaint with the relevant data protection authority.",
  "stores_title": "Apple App Store and Google Play",
  "stores_text": "Apple and Google independently process data for downloads and store accounts. The privacy notices of the respective stores apply.",
  "updated": "Last updated 22 December 2026"
}
JSON, true, 512, JSON_THROW_ON_ERROR);
