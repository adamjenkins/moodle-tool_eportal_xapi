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
