# Changes

## 0.1.0 (unreleased, alpha)

First version, for Moodle 5.3 only. Built and tested against a mock MEXCBT and an LRS stub;
**unverified against the real MEXCBT**.

- MEXCBT study-log polling: OAuth 2.0 client credentials with a signed JWT client assertion
  (mod_mexcbt's LTI key, or this plugin's fallback key), `since`/`more` paging with `more`
  followed verbatim, back-off after 429/5xx.
- Staging table with de-duplication by statement id; columns for reports (`report_eportal`).
- LRS forwarder: xAPI 1.0.3 batches, OAuth 2.0 or Basic auth, per-statement fallback on 400/409.
- Pluggable statement validators; `actor_uuid` (UUID-only actors, no personal data) always on.
- Question metadata (getMetaInfo) fetch.
- Monitoring page with "run now" and "retry failed"; backfill and fetch CLI scripts.
- Privacy provider; staged statements deleted with the user.

Changes made in the pre-publication review (2026-12-08):

- Deleting a user now also deletes statements staged under their UUID that were never linked
  to the account, and keeps a hash of the UUID: the same statements fetched again later are
  not stored, and they are never linked to another account that gets the same UUID.
- A `more` URL whose scheme, host or port differs from the study-log URL is no longer followed,
  so the access token is never sent to another host. A relative `more` URL is resolved against
  the study-log URL.
- Every MEXCBT and LRS URL must be https (http only for localhost), checked when the setting is
  saved and when it is used.
- LRS forwarding: a failed run (outage, 429, 5xx, 401/403, missing setting) no longer counts
  attempts against the statements, which used to turn them into "failed" after 10 runs. They
  stay waiting, and forwarding pauses (9 minutes, doubling, up to 6 hours, at least the LRS's
  `Retry-After`). "Run now" and `cli/fetch.php --force` ignore the pause. The status page shows
  the pause and the last forwarding error.
- Statements not yet matched to a user are matched newest first, so UUIDs that never resolve
  cannot block the others.
- The fetch, backfill and forward runs take a lock, so they never run twice at once.
- The privacy metadata lists every stored column, and the context and timestamp sent to the LRS.
- The "Reasons for failed and skipped statements" table has sortable columns.
- A network error on the question-metadata API is reported as a metadata error.
- The settings and status page say that statements fetched while LRS forwarding is off are not
  sent later.
- Release archives now include the tests.
