# Live Chat Reliability & Readiness Audit

**Baseline:** `madina-scale.zip` supplied on 2026-12-05  
**Scope:** Laravel messaging controller/routes, broadcast authorization/event, message models/migrations, Laravel ChatDock, Nuxt storefront chat launcher and Echo client.

## Patch included in this delivery

1. **Idempotent retries survive lifecycle changes.** Customer and staff sends now look up an already-accepted `request_id` before checking whether the conversation is closed or has since been assigned to another agent. A legitimate retry returns the original message (`200`) instead of a misleading conflict. Reuse of the same request ID for a different conversation, sender, or message body still returns `409`.
2. **Lifecycle and assignment checks are serialized with message creation.** New staff and customer messages now lock the conversation row, validate the current open/closed state, and (for website support) claim an unassigned conversation inside the same transaction that stores the message. This closes the check-then-send race where a conversation could be closed or claimed between validation and insert.
3. **Audit-only reads no longer mark customer messages as read.** A privileged audit reader's content access is logged but does not mutate operational read receipts. Normal support and internal-message reads continue to update receipts.
4. **Public read/status polling endpoints are rate-limited.** `POST /api/v1/storefront/support-chat/read` and `GET /api/v1/storefront/support-chat/status` now use `throttle:60,1`, consistent with the existing message polling limit.

## Verified from the uploaded source

- Guest sessions are represented by a random session token; only its SHA-256 hash is stored on the conversation. Public conversation lookups are constrained by that token or the authenticated customer ID.
- Private broadcast authorization checks customer ownership; staff access checks messaging permissions, and internal conversations additionally require participant membership.
- `MessageCreated` broadcasts only conversation/message IDs, not message content or personal data.
- Both staff and storefront chat clients generate UUID request IDs. Storefront Echo subscription stops polling only after successful subscription and restarts polling on subscription/connection failure.
- Staff message history is currently capped at 500 records per request; storefront history is fetched in batches of 100. Cursor-based staff pagination is not implemented.
- The current feature test file named `OrderRiskAndMessagingTest` contains order-risk, SMS, courier, and phone-verification tests; it does **not** contain dedicated Live Chat endpoint/security/lifecycle tests.

## Remaining release gates (not silently marked complete)

1. Add dedicated Laravel feature tests for guest ownership isolation, customer ownership isolation, staff permission boundaries, private-channel authorization, idempotency (same and mismatched payloads), assignment conflicts, close/reopen behavior, read receipts, typing expiry, and audit-read behavior.
2. Add browser-level tests for guest and authenticated-customer chat, staff reply, reconnect/poll fallback, duplicate retry, closed-conversation UI, and two-agent assignment contention.
3. Add cursor pagination for long-running staff conversations before relying on the current 500-message cap operationally.
4. Verify deployed Reverb credentials/origin allow-list, queue worker health, shared cache/session configuration, TLS/WSS, and rate limits at the production edge. Local source inspection cannot prove deployment configuration.
5. Decide and document retention/deletion policy for encrypted message bodies, visitor IP/agent metadata, and privileged-access logs.

## Validation status for this patch

- PHP syntax validation: passed for the modified controller and API routes.
- Full Laravel feature suite / Nuxt production build: not rerun in this isolated patch environment. The supplied prior verification transcript reports 516 Laravel tests passing and a successful Nuxt production build, but that run predates this patch and is not evidence for these new changes.
