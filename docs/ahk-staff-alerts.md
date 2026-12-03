# AHK staff alerts through CommSync

This delta adds staff SMS only. It does not replace GHL contact capture, Opportunity routing, portal delivery, email ownership, payment code, or native follow-up sequences.

## Configuration

Install the two `deploy/ahk-staff-alert*` files as MU-plugin files. The private, mode-0600 file `/home/ahkllc/.ahk-commsync.php` must return an array with `token` and `phone_number_id`. It belongs outside the served document root and must never be committed. Use a dedicated CommSync key scoped to the one existing Skyetel sender, with security details redacted. Do not copy Skyetel's carrier credential into WordPress.

Recipients are fixed server-side to Bill and Tony's requested numbers. Forms cannot choose recipients or the sending line. TLS validation is required; redirects are disabled. CommSync owns actual dispatch, suppression and carrier pacing.

## Behavior

Only successful native GHL forwarding for homepage contact capture and Elementor inquiry routes can queue an alert. Property-step enrichment deliberately does not emit another new-lead SMS. Existing responses and email/portal destinations are unchanged.

Homepage retries use the existing submission UUID. The added browser script gives each Elementor inquiry a UUID retained through retries and reset on success. Older cached clients without this field fall back to exact normalized payload deduplication, which intentionally suppresses identical legacy inquiries; remove stale fallback entries only after reconciling their receipts. No historical inquiry is replayed.

The WordPress queue saves progress per recipient and uses stable CommSync idempotency keys. A timeout or retry cannot intentionally create a new provider message. A shutdown dispatch attempts immediate delivery, with native WordPress scheduled retries as a fallback. Eight attempts are bounded; accepted/dispatching is not proof of handset delivery. Cron throughput still depends on the site's existing WordPress scheduler.

Partial contact steps explicitly say the address was not provided yet; they do not invent an address. The original Glenda submission contains only four contact fields and is saved at step 1, so it cannot establish loss of a submitted property address.

## Verification

Standalone, network-isolated PHP tests exercise 23 assertions for acceptance gating, preserving native responses, exact-replay deduplication, no second-step alert, address labeling, per-recipient retries, stable idempotency keys, explicit sender, TLS and redirect restrictions. A synthetic fixture is clearly marked and cannot authenticate.

Before production acceptance, verify the dedicated key's accessible sender set; freeze live baselines; retain verified backups; deploy the reviewed exact delta; exercise actual public forms; read each resulting queue entry and the exact CommSync messages; verify real GHL/portal records and stop only QA follow-ups. Provider-recorded DELIVERED and independently confirmed receipt must remain separate claims.

## Rollback

Remove only these two new MU-plugin files and disable the dedicated AHK CommSync key. Preserve inquiry records and native GHL/portal/email configuration. Reconcile any accepted outbound message before retrying or clearing queue entries.
