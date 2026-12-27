# CMS Release Candidate

Run python integrations/website-embeds/build.py OUTPUT --production for the app.clubunio.com candidates.
The default build retains the separate DEV target. Never distribute the default build for production.
The server feature stays disabled. No tenant publication, customer data or source migration is included.
Require independent production approval, a reviewed tenant-specific origin allowlist and native CMS acceptance
before distribution. Source components selected from ClubUnio commit 3c43b9e4c34ffee876b3ef987340eb1b6e477fec.
