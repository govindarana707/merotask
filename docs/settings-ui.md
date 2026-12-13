# Settings UI preview

The Settings route is linked from the shared profile dropdown. Its section navigation is local to the page; the header/footer and other application pages are unchanged. The nine sections are Profile, General, Task Preferences, Loyalty Points, Notifications, Appearance, Security, Data & Backup and About.

Editable sections track a temporary baseline independently, indicate unsaved changes even when another section is selected, validate fields and support Save Changes and Discard. Save Changes only updates the page-memory baseline. It does not change an account or global application settings. Reload or navigation discards the preview. The profile photo uses a local object URL for a readable JPG, PNG or WebP up to 2 MB; no upload or persistent browser storage is used. The demo email is a placeholder. No application release version has been assigned.

Security password fields and data export, backup and restore controls are disabled because the corresponding backend operations do not exist. Notification preferences never schedule reminders, and appearance and general selections do not change the shared theme or UTC/Kathmandu rules. Default task and LP preferences do not affect other pages or transactions.

Future integration requires authenticated ownership, CSRF verification, authoritative validation and the shared API contract. Do not send credentials, personal settings or backup files to an unimplemented endpoint.
