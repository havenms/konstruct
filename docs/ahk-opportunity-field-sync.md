# AHK Opportunity field sync

## Exact repair

`deploy/ahk-ghl-field-sync.php` is an independent MU plugin observing the existing successful AHK website-to-GHL relay. It uses the existing location-scoped private integration, not a new carrier or credential. It updates only these discovered custom fields:

- Contact Lead Source, SINGLE_OPTIONS, `NfXz1FqiJhcgVYdYyEpQ`.
- Opportunity Property Address, TEXT, `I8N8WxWcsnVapNhHv0O3`.
- Opportunity Lead Source, SINGLE_OPTIONS, `tBXCHjAlRtpftovWm3rj`.
- Address is read from Contact Property Address `0FdwopFLT06FB6d9Z3Gg`, with standard street address as a fallback.

The actual dropdown option `Website` was independently discovered on both entities. Blank Contact attribution is filled with Website only for accepted website intake. Existing Contact attribution is retained and copied into a blank Opportunity Lead Source when supported by its actual options. Nonblank Opportunity attribution is never replaced. Built-in Contact source and Opportunity Source are untouched.

The API client uses version `2021-07-28`, whose custom-field update property is `field_value`. Do not substitute v3's `fieldValue` without migrating and retesting the contract.

## Preservation and race safety

Find exactly one existing Contact by exact email in the AHK location, then exactly one open Opportunity in the existing Lead Pipeline `c6FgdC0G0ltPsNxd42aQ`. No Contact or Opportunity is created here. Missing asynchronous records defer, ambiguous matches stop, and closed Opportunities are not rewritten. Opportunity ID, Contact ID, pipeline, stage, owner, name, built-in Source and value are independently compared before and after a custom-field-only PUT.

A supplied step-two address waits until the native Contact mapping has persisted the same value, then updates the existing Opportunity. A deferred older submission cannot blindly overwrite a newer Contact address. A contact-only request can fill a missing Opportunity address from the existing Contact, but cannot replace a populated Opportunity address. Missing addresses are never fabricated or cleared.

Per-event and per-Contact locks prevent concurrent workers. Exact route/inquiry retries deduplicate; uncertain field writes are safe to reconcile through fresh GETs before another PUT. Authorization/validation failures stop rather than trying other credentials.

## Installation and acceptance

The shared `ahk-ghl-inbox.php` API helper must also be loaded. Add this MU plugin without modifying the working routing, portal, email or staff-alert modules. The protected API config stays outside the web root, mode 0600. Additional permissions are limited to contacts.write, opportunities.readonly, opportunities.write, and locations/customFields.readonly; earlier inbox permissions are retained. No token rotation is needed.

Tools > AHK opportunity fields shows bounded recent worker results without raw payloads or credentials. Synthetic tests run without networking and cover preservation, separate field identities, delayed enrichment, no invented address, attribution retention, duplicate matches, missing/closed Opportunities, committed timeouts and authorization stops.

After deployment, use actual public submissions, verify both Contact and Opportunity custom fields, and read back the exact Opportunity's unchanged core fields. Verify all five public entry paths, original retry behavior, existing inbox/portal/staff/email delivery and final QA follow-up safety. Source bytes, synthetic tests and manual field updates are not E2E acceptance.

Rollback removes only this new MU plugin; keep its scoped evidence and queue records. No historical customer replay or bulk backfill is authorized by this repair.
