<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * English strings for tool_eportal_xapi.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['backfillrunning'] = 'Backfill in progress (unfinished)';
$string['backoffuntil'] = 'Paused after errors until';
$string['count'] = 'Count';
$string['enabled'] = 'Enable study-log sync';
$string['enabled_desc'] = 'Master switch for fetching study logs from MEXCBT and forwarding them to the LRS. While it is off, the scheduled tasks do nothing.';
$string['eportal_xapi:manage'] = 'Run and manage the study-log sync';
$string['eportal_xapi:viewstatus'] = 'View the study-log sync status';
$string['error_insecureurl'] = 'The URL in the setting {$a->detail} must use https. Plain http is accepted only for localhost (test mocks).';
$string['error_insecureurlsetting'] = 'This URL must start with https://. Plain http:// is accepted only for localhost (test mocks).';
$string['error_lrs'] = 'The LRS request failed (HTTP {$a->status}): {$a->detail}';
$string['error_lrstoken'] = 'Could not get an LRS access token (HTTP {$a->status}): {$a->detail}';
$string['error_metainfo'] = 'The MEXCBT question metadata request failed (HTTP {$a->status}): {$a->detail}';
$string['error_morehost'] = 'A study-log page URL was refused ({$a->detail}): it must have the same scheme, host and port as the MEXCBT study-log URL, so the access token is never sent anywhere else.';
$string['error_notconfigured'] = 'A required setting is empty: {$a->detail}';
$string['error_opensslkey'] = 'Could not create an RSA key pair. Check the PHP openssl configuration.';
$string['error_responsetoolarge'] = 'The server\'s response was refused because it is larger than {$a->detail} bytes (HTTP {$a->status}). Check the URL settings and the remote service.';
$string['error_secretdecrypt'] = 'The stored secret in the setting {$a->detail} cannot be decrypted (the site\'s encryption key may have changed). Enter it again in the plugin settings.';
$string['error_studylog'] = 'The MEXCBT study-log request failed (HTTP {$a->status}): {$a->detail}';
$string['error_token'] = 'The MEXCBT token request failed (HTTP {$a->status}): {$a->detail}';
$string['event_statements_forwarded'] = 'Statements forwarded to the LRS';
$string['event_sync_completed'] = 'Study-log sync completed';
$string['event_sync_failed'] = 'Study-log sync failed';
$string['failcount'] = 'Consecutive failures';
$string['fallbackkeywarning'] = 'mod_mexcbt is not installed, so this plugin signs MEXCBT requests with its own key pair. The standard model expects the same key pair as the LTI connection; register this key with MEXCBT only if that is agreed. Public key (JWKS):';
$string['forwardbatchsize'] = 'Statements per LRS request';
$string['forwardbatchsize_desc'] = 'How many statements are sent to the LRS in one request (1 to 1000).';
$string['heading_errors'] = 'Reasons for failed and skipped statements';
$string['heading_metainfo'] = 'Question metadata';
$string['heading_mexcbt'] = 'MEXCBT study-log API';
$string['heading_staging'] = 'Stored statements';
$string['initialsince'] = 'Fetch study logs from';
$string['initialsince_desc'] = 'The first <code>since</code> value for MEXCBT, ISO 8601 in UTC to the millisecond (e.g. 2026-04-01T00:00:00.000). Set at install to 30 days earlier. Changing it later has no effect once polling has started; use the backfill CLI for older logs.';
$string['invalidaction'] = 'Unknown action.';
$string['issuer'] = 'Issuer (iss)';
$string['keysource'] = 'Signing key';
$string['keysource_fallback'] = 'This plugin\'s own key (fallback)';
$string['keysource_mexcbt'] = 'mod_mexcbt LTI key (same key pair as LTI)';
$string['lasterror'] = 'Last error';
$string['lastrun'] = 'Last sync';
$string['laststatus'] = 'Last HTTP status';
$string['lrs_authtype'] = 'LRS authentication';
$string['lrs_authtype_basic'] = 'HTTP Basic (test LRS only)';
$string['lrs_authtype_desc'] = 'The standard model requires OAuth 2.0 client credentials between the portal and the LRS. Basic authentication is for test LRS stubs only.';
$string['lrs_authtype_oauth2'] = 'OAuth 2.0 client credentials';
$string['lrs_clientid'] = 'LRS OAuth 2.0 client ID';
$string['lrs_clientid_desc'] = 'Client ID issued by the LRS.';
$string['lrs_clientsecret'] = 'LRS OAuth 2.0 client secret';
$string['lrs_clientsecret_desc'] = 'Client secret issued by the LRS (sent with HTTP Basic to the token URL). Stored encrypted.';
$string['lrs_enabled'] = 'Forward to the LRS';
$string['lrs_enabled_desc'] = 'Send fetched statements to the LRS. Statements fetched while this is off are kept here but marked as not forwarded, and they are not sent if forwarding is switched on later. Statements already waiting when it is switched off stay waiting until it is switched on again.';
$string['lrs_endpoint'] = 'LRS endpoint';
$string['lrs_endpoint_desc'] = 'Base URL of the xAPI 1.0.3 LRS, ending in <code>/xapi/</code>. Statements are sent to this URL + <code>statements</code>.';
$string['lrs_password'] = 'LRS Basic password';
$string['lrs_password_desc'] = 'Password for HTTP Basic authentication. Stored encrypted.';
$string['lrs_scope'] = 'LRS OAuth 2.0 scope';
$string['lrs_scope_desc'] = 'Scope to request from the LRS token URL, if the LRS needs one (space-separated).';
$string['lrs_tokenurl'] = 'LRS token URL';
$string['lrs_tokenurl_desc'] = 'OAuth 2.0 token endpoint of the LRS.';
$string['lrs_username'] = 'LRS Basic user name';
$string['lrs_username_desc'] = 'User name for HTTP Basic authentication.';
$string['lrsbackoffuntil'] = 'Forwarding paused after errors until';
$string['lrsforwarding'] = 'LRS forwarding';
$string['lrslasterror'] = 'Last forwarding error';
$string['lrsoffnote'] = 'LRS forwarding is off. Statements fetched now are kept but marked as not forwarded, and they are not sent if forwarding is switched on later. Statements that were already waiting stay waiting until forwarding is switched on again.';
$string['metafailed'] = 'Fetch failed (will be retried)';
$string['metafetched'] = 'Fetched';
$string['metanotpublic'] = 'Not public (HTTP 406)';
$string['mexcbt_metainfourl'] = 'MEXCBT question metadata URL';
$string['mexcbt_metainfourl_desc'] = 'Full URL of getMetaInfo, ending <code>/mjk/apis/getMetaInfo</code>. Leave empty to skip question metadata.';
$string['mexcbt_studylogurl'] = 'MEXCBT study-log URL';
$string['mexcbt_studylogurl_desc'] = 'Full URL of the study-log API, ending <code>/v2/xAPI/statements</code>.';
$string['mexcbt_tokenurl'] = 'MEXCBT token URL';
$string['mexcbt_tokenurl_desc'] = 'Full URL of the MEXCBT access-token endpoint, ending <code>/api/Lti/AccessToken/&lt;portal ID&gt;</code>. You may write <code>{portalid}</code> instead of the ID; it is replaced with the portal ID from mod_mexcbt, or with the setting below.';
$string['monitor'] = 'Study-log sync status';
$string['morepending'] = 'More pages waiting';
$string['never'] = 'Never';
$string['notconfigured'] = 'The MEXCBT token URL or study-log URL is not set, or the portal ID is missing.';
$string['notenabled'] = 'Study-log sync is turned off. The scheduled tasks do nothing until it is enabled in the settings.';
$string['pagelimit'] = 'Statements per page';
$string['pagelimit_desc'] = 'The <code>limit</code> sent to MEXCBT. 0 means the server maximum; values above 1000 are reduced to 1000.';
$string['pluginname'] = 'Learning e-portal study-log sync (MEXCBT xAPI)';
$string['portalid'] = 'Portal ID';
$string['portalid_desc'] = 'The portal ID issued by MEXCBT. Used only when mod_mexcbt is not installed; otherwise the portal ID from mod_mexcbt is used.';
$string['privacy:metadata:lrs'] = 'Study-log statements are forwarded to the Learning Record Store (LRS) configured by the site administrator. Only the user identifier (UUID) identifies the learner; no name or e-mail address is sent.';
$string['privacy:metadata:lrs:actoruuid'] = 'The user identifier (UUID).';
$string['privacy:metadata:lrs:context'] = 'The statement context: the MEXCBT test (delivery), the parent activity and the platform.';
$string['privacy:metadata:lrs:object'] = 'The test, question or page the statement is about.';
$string['privacy:metadata:lrs:result'] = 'The result: success, completion, score, answer and duration.';
$string['privacy:metadata:lrs:timestamp'] = 'When the activity happened.';
$string['privacy:metadata:lrs:verb'] = 'What the learner did (attempted, answered, completed, viewed).';
$string['privacy:metadata:mexcbt_studylog'] = 'Study logs are fetched from the MEXCBT study-log API. MEXCBT identifies learners there by their user identifier (UUID).';
$string['privacy:metadata:mexcbt_studylog:actoruuid'] = 'The user identifier (UUID) sent by MEXCBT with each statement.';
$string['privacy:metadata:mexcbt_studylog:statement'] = 'The xAPI statement describing the learner\'s activity in a MEXCBT test.';
$string['privacy:metadata:tool_eportal_xapi_cursor'] = 'When a user is deleted or their data is erased, a one-way hash of their user identifier (UUID) is kept with the time, so the same statements are not stored and linked to an account again when MEXCBT sends them again. The hash is linked to no Moodle user and cannot be turned back into the UUID.';
$string['privacy:metadata:tool_eportal_xapi_cursor:lastrun'] = 'When the user was deleted or their data was erased.';
$string['privacy:metadata:tool_eportal_xapi_cursor:source'] = 'The first 18 hexadecimal digits of the SHA-1 hash of the user identifier (UUID).';
$string['privacy:metadata:tool_eportal_xapi_stmt'] = 'MEXCBT study-log statements stored on this site for reports and for forwarding to the LRS.';
$string['privacy:metadata:tool_eportal_xapi_stmt:actorhomepage'] = 'The home page (IRI) of the portal that issued the user identifier.';
$string['privacy:metadata:tool_eportal_xapi_stmt:actoruuid'] = 'The user identifier (UUID) in the statement.';
$string['privacy:metadata:tool_eportal_xapi_stmt:completion'] = 'Whether the activity was completed.';
$string['privacy:metadata:tool_eportal_xapi_stmt:deliveryid'] = 'The MEXCBT delivery (test) ID.';
$string['privacy:metadata:tool_eportal_xapi_stmt:forwardstatus'] = 'Whether the statement was forwarded to the LRS, failed, or was not forwarded.';
$string['privacy:metadata:tool_eportal_xapi_stmt:lasterror'] = 'The last error or note from forwarding the statement.';
$string['privacy:metadata:tool_eportal_xapi_stmt:objectid'] = 'The test, question or page the statement is about.';
$string['privacy:metadata:tool_eportal_xapi_stmt:parentid'] = 'The parent activity (test or question) of the statement.';
$string['privacy:metadata:tool_eportal_xapi_stmt:response'] = 'The learner\'s answer.';
$string['privacy:metadata:tool_eportal_xapi_stmt:scoremax'] = 'The maximum possible score.';
$string['privacy:metadata:tool_eportal_xapi_stmt:scoreraw'] = 'The score.';
$string['privacy:metadata:tool_eportal_xapi_stmt:scorescaled'] = 'The score scaled from 0 to 1.';
$string['privacy:metadata:tool_eportal_xapi_stmt:statement'] = 'The complete statement as received from MEXCBT.';
$string['privacy:metadata:tool_eportal_xapi_stmt:statementid'] = 'The ID of the statement.';
$string['privacy:metadata:tool_eportal_xapi_stmt:stored'] = 'When MEXCBT stored the statement.';
$string['privacy:metadata:tool_eportal_xapi_stmt:success'] = 'Whether the answer or test was successful.';
$string['privacy:metadata:tool_eportal_xapi_stmt:timefetched'] = 'When the statement was fetched from MEXCBT.';
$string['privacy:metadata:tool_eportal_xapi_stmt:timeforwarded'] = 'When the statement was forwarded to the LRS.';
$string['privacy:metadata:tool_eportal_xapi_stmt:timestamp'] = 'When the activity happened.';
$string['privacy:metadata:tool_eportal_xapi_stmt:timestampraw'] = 'The time of the activity as written by MEXCBT.';
$string['privacy:metadata:tool_eportal_xapi_stmt:userid'] = 'The Moodle user matched to the user identifier.';
$string['privacy:metadata:tool_eportal_xapi_stmt:verb'] = 'What the learner did (attempted, answered, completed, viewed).';
$string['privacy:path'] = 'MEXCBT study logs';
$string['reason'] = 'Reason';
$string['requestbothscopes'] = 'Request both scopes together';
$string['requestbothscopes_desc'] = 'Ask for the study-log scope and the question-metadata scope in one token request. The standard model\'s scope table (p.61) pairs them differently from p.70, so this is the safe choice until MEXCBT confirms which is correct.';
$string['retentiondays'] = 'Keep stored statements for (days)';
$string['retentiondays_desc'] = 'Stored statements fetched longer ago than this are deleted every night (the age counts from when this site fetched them, not from the date in the statement). Statements still waiting to be forwarded are kept. 0 keeps everything.';
$string['retryfailed'] = 'Retry failed statements';
$string['retryfaileddone'] = '{$a} failed statements were put back in the queue.';
$string['runfetch'] = 'Fetch study logs now';
$string['runforward'] = 'Forward to the LRS now';
$string['runnowhelp'] = '"Now" queues a background task that runs at the next cron run (normally within a minute). A fetch started here ignores the pause after errors.';
$string['runqueued'] = 'The task has been queued and will run at the next cron run.';
$string['scope_studylog'] = 'Study-log scope';
$string['scope_studylog_desc'] = 'OAuth 2.0 scope for the study-log API.';
$string['scope_testmeta'] = 'Question-metadata scope';
$string['scope_testmeta_desc'] = 'OAuth 2.0 scope for the question-metadata API.';
$string['settings'] = 'Study-log sync settings';
$string['settings_general'] = 'General';
$string['settings_general_desc'] = 'Fetches MEXCBT study logs (xAPI) into this site and forwards them to an LRS. Not yet verified against the real MEXCBT service.';
$string['settings_lrs'] = 'LRS forwarding';
$string['settings_lrs_desc'] = 'Where fetched statements are sent. Only the statements resource is written; the LRS receives no names or e-mail addresses.';
$string['settings_mexcbt'] = 'MEXCBT study-log API';
$string['settings_mexcbt_desc'] = 'Connection to the MEXCBT study-log and question-metadata APIs (OAuth 2.0 client credentials with a signed JWT).';
$string['settings_storage'] = 'Storage and checks';
$string['since'] = 'Next fetch from (since)';
$string['status_failed'] = 'Failed';
$string['status_pending'] = 'Waiting to be forwarded';
$string['status_sent'] = 'Forwarded to the LRS';
$string['status_skipped'] = 'Not forwarded (LRS off or rejected by a check)';
$string['task_fetch_metainfo'] = 'Fetch MEXCBT question metadata';
$string['task_fetch_mexcbt_statements'] = 'Fetch MEXCBT study logs';
$string['task_forward_to_lrs'] = 'Forward study logs to the LRS';
$string['task_purge_staging'] = 'Delete old stored study logs';
$string['task_run_now'] = 'Study-log sync (run now)';
$string['total'] = 'Total';
$string['unlinked'] = 'Not matched to a Moodle user yet';
$string['unverifiednotice'] = 'This plugin has been built and tested against a mock MEXCBT and an LRS stub only. It is unverified against the real MEXCBT.';
$string['validators'] = 'Statement checks';
$string['validators_desc'] = 'Comma-separated list of checks run on every statement before it may be forwarded (short names of classes in <code>\\tool_eportal_xapi\\validator</code>, or full class names from other plugins). <code>actor_uuid</code> always runs: the actor must be identified only by the user identifier (UUID), with no name or e-mail address.';
