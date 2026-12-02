# AHK website inquiry inbox

This MU plugin records accepted website inquiries in GHL Conversations as **inbound WebChat**, not outbound SMS/email. It neither creates nor edits Contacts or Opportunities. Existing native website workflows retain those responsibilities.

## Installation and private configuration

Deploy `deploy/ahk-ghl-inbox.php` as `wp-content/mu-plugins/ahk-ghl-inbox.php`. Keep the API credential in `/home/ahkllc/.ahk-ghl-inbox.php` outside the document root, mode 0600:

```php
<?php
return array('token' => 'SET_USING_PROTECTED_TRANSFER_ONLY', 'location_id' => 'dxXZxNmnEaDuqgVSIyxr');
```

Use an AHK-location private integration with only:
- contacts.readonly
- conversations.readonly
- conversations.write
- conversations/message.readonly
- conversations/message.write

Never commit the actual configuration or print the token. The API origin is fixed, redirects are disabled, TLS verification is on, and the client identifies itself as `AHK-Website-Inbox/1.0`.

## Processing and retry behavior

- Observe only successful POST responses from the four existing local AHK GHL aliases: step-1, step-2, elementor-contact and elementor-offer. The native relay runs at filter priority 20; this observer runs at 25, before the staff-alert observer at 30.
- Require a validated email and a native GHL forwarding acceptance. Resolve exactly one existing contact by exact email in the fixed AHK location. Missing contacts defer; ambiguous or cross-location results never receive a message.
- Identify each event by route plus inquiry UUID/email, with a canonical-payload fallback. Homepage contact and property steps become distinct messages in the same conversation. Exact webhook retries do not create another message.
- Reconcile an existing conversation's latest 100 messages against a stable reference before POST. Store the returned message ID before independently reading it back; only then mark the queue entry done.
- A timeout or ambiguous server response is reconciliation-only. It never blindly resends. If its marker cannot be found, retain the pending state for operator review rather than claiming delivery.
- Authorization/validation denials and ambiguous identity stop automatically. Other deferred operations use bounded WP-Cron retries. Real WP-Cron availability and public behavior require live verification.
- Each completed inbound record retains its remote IDs. Tools > AHK website inbox shows recent queue states without credentials or submission bodies.

The existing staff-alert plugin stores the submitted email on new queue entries. When the inbox worker has resolved the contact in the same request, the staff SMS uses its verified direct GHL Contact link. If resolution is deferred, the existing safe Contact-list link remains; staff alerts are not withheld by an inbox error. Completed staff alerts are never replayed for this enhancement.

## Tests and acceptance

Run the two standalone PHP test files with networking disabled. Synthetic tests cover strict route boundaries, retries, duplicate callbacks, asynchronous Contact creation, identity isolation, exact inbound type/direction, remote-ID preservation, committed timeouts, unknown delivery holds and authorization stops. They are not live delivery proof.

Before deployment, the scoped key was real-contact-read verified. A controlled inbound API probe returned 201 and the exact message was independently read back with `direction=inbound` and `messageType=TYPE_WEBCHAT`. Although current generated API documentation labels the provider ID required, this actual WebChat call succeeded without inventing a provider ID, using the supported `2021-07-28` API version.

After deployment, test all required public paths, verify exact GHL inbox messages and contact links, retry only controlled original webhooks, independently count messages and CRM objects, read staff/email receipts, and stop QA follow-ups. Do not report the module live from a file hash or API-only probe.

## Rollback

Remove only this new MU plugin from the loaded MU-plugin directory, retain its private config and evidence outside the served root, and restore the verified previous staff-alert PHP if rolling back the direct-link enhancement. Do not delete Contacts, Opportunities, messages, submission history or existing queue state. Pending inbox events may remain scheduled but have no registered handler while the module is disabled.
