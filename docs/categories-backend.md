# Saved categories

Categories use the existing page/dialogs with same-origin `GET categories/list`, `POST categories/save` and `POST categories/delete`. Mutations require CSRF and a verified session, validate names/icons, ignore client ownership fields and emit `category:updated` only after server confirmation. Duplicate names are rejected per owner, case-insensitively.

The category table has UUID ownership, an ownership index, least-privilege CRUD grants and owner-specific SELECT/INSERT/UPDATE/DELETE RLS policies with both update conditions. A composite foreign key prevents tasks from referencing another user's category. Deletion preserves tasks and clears only their category reference.

The versioned category migration was applied locally and to the exact linked hosted MeroTask project after a hosted dry-run. PHP Data API mutations request JSON row representations so the transport can verify successful responses without accepting malformed bodies. Selectors now load the account's saved categories on each SSR request; empty accounts start without fabricated defaults. Fixed icon choices remain available when no categories exist.

Verified locally: create, rename, list, delete, cross-user list isolation and delete rejection, dashboard category join and preservation of tasks after category deletion. Auth, CSRF, transport tests and changed PHP/JavaScript syntax checks passed. Unrelated auth layout work was preserved.
