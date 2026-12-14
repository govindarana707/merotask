# Reward Shop: Backend Requirements

Implemented: [shop backend](shop-backend.md) describes the saved workflow, image storage, transaction guarantees and verification. The preview-only statements below are historical context.

The Reward Shop is a UI-only foundation. Reward records, image files, Loyalty Points, redemptions, and usage changes are not persisted.

Before enabling these flows, implement and review:

- A reward schema with owner, name, description, category, price, availability, image reference, and UTC timestamps.
- Authenticated ownership checks for reward creation, editing, archival, and redemption.
- Secure image upload with server-side type and size validation, generated storage names, image decoding/optimization, and a storage policy that rejects SVG and executable content.
- Safe image replacement and removal, including cleanup of files no longer referenced by rewards or redemption history.
- Atomic point-balance checks and deductions within a database transaction; reject insufficient balances without partial updates.
- Durable redemption history with the reward name, image reference, points spent, status, and balance outcome preserved at redemption time.
- Idempotency or equivalent duplicate-redemption protection for retries and concurrent requests.
- Persisted usage tracking for redeemed rewards, with an audit trail for status changes.

No points are deducted and no action in the current UI claims a successful save or redemption.

Refund rules, reward expiration, and any payment-related behavior remain out of scope and need explicit product decisions before backend implementation.
