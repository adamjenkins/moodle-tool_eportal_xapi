# Changelog

All notable changes to this plugin are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this plugin
uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-12-24

### Added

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

Changes made in the release review (2026-12-24):

- Erasing a user's data through a data request now also keeps a hash of their UUID, as deleting
  the user does: the erased statements are no longer stored again (and linked back to the user)
  by the next fetch or a backfill. Activity after the erasure is still stored.
- The privacy metadata now lists the hashes of deleted or erased learners' UUIDs that are kept
  for this purpose.
- The LRS password and the LRS OAuth 2.0 client secret are now stored encrypted. Values saved
  before are encrypted by the upgrade.
- Responses from MEXCBT and the LRS have a size limit (50 MB for a study-log page or question
  metadata, 1 MB for token and LRS responses). A larger response is refused with an error
  instead of filling the memory of the cron process.
- Stored statements are now deleted after the retention period counted from when this site
  fetched them, not from the date in the statement, so a statement dated in the future is no
  longer kept for ever.
- A statement dated in the future no longer moves the fetch position past the present, which
  could make later statements be skipped.
- The ICT CONNECT 21 sample statements used by the tests are not GPL, so they are no longer in
  the release package; the tests that need them are skipped there.

[0.1.0]: https://github.com/adamjenkins/moodle-tool_eportal_xapi/releases/tag/v0.1.0
