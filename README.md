# tool_eportal_xapi — MEXCBT study-log sync for a Moodle 学習eポータル

Moodle 5.3 admin tool that lets a Moodle site acting as a **学習eポータル** (learning
e-portal, ICT CONNECT 21 相互運用標準モデル Ver. 6.00) fetch MEXCBT study logs (xAPI
statements), keep them for reports, and forward them to a Learning Record Store (LRS).

> **Status: alpha, unverified against the real MEXCBT.** It has been built and tested only
> against a mock MEXCBT and an LRS stub. The MEXCBT host names are not public.

Part of the gakushu-e-portal plugin suite (`ltisource_eportal`, `tool_oneroster`, `mod_mexcbt`,
`tool_eportal_xapi`, `report_eportal`, `block_eportal_home`). Every link to the other plugins
is optional:

- with `mod_mexcbt`, the client assertion is signed with the portal's **LTI key pair**, as the
  standard model requires, and the portal ID comes from mod_mexcbt. Without it, the plugin uses
  its own key pair (JWKS at `/admin/tool/eportal_xapi/certs.php`), and the status page warns;
- with `ltisource_eportal`, statements are matched to Moodle users by the user identifier
  (UUID). Without it, statements are kept but not linked to users.

## What it does

1. **Fetch** (scheduled task, every 30 minutes): gets an access token from
   `POST /api/Lti/AccessToken/<portal ID>` (OAuth 2.0 client credentials,
   `client_assertion` = RS256 JWT with `iss` = `sub` = the LTI issuer, `aud` = the token URL),
   then reads `GET /v2/xAPI/statements?since=…` (`since` is inclusive), following the `more`
   URL **unchanged** until it is absent. After 429/5xx errors it waits 2^n × 30 minutes
   (at most 24 hours).
2. **Stage**: each statement is stored once (unique statement id), with the columns reports
   need: actor UUID, verb, object, deliveryId, parent, success, completion, scores, response,
   timestamp.
3. **Check**: validators run on every statement. `actor_uuid` always runs: the actor must be an
   `Agent` identified by `account.name` = UUID, with no `mbox`, `mbox_sha1sum`, `openid` or
   `name`. A statement that fails is never forwarded, and those properties are removed from
   the stored copy.
4. **Forward** (every 10 minutes, if enabled): POSTs batches to the LRS `statements`
   resource with `X-Experience-API-Version: 1.0.3`. OAuth 2.0 client credentials (required by
   the standard model) or HTTP Basic (test stubs). Nothing else is ever written to the LRS.
5. **Question metadata** (daily): `getMetaInfo` for every delivery seen; 406 (not public) is
   remembered.
6. **Purge** (daily): statements older than the retention period are deleted.

## Settings

*Site administration > Plugins > Admin tools > Learning e-portal study-log sync (MEXCBT xAPI)*.
The MEXCBT token URL may contain `{portalid}`. Both OAuth scopes are requested together by
default because the standard model's scope table (p.61) contradicts p.70.

The status page (*Study-log sync status*) shows the last sync, errors, counts and buttons to run
now (capability `tool/eportal_xapi:manage`). Managers can view it
(`tool/eportal_xapi:viewstatus`).

For local testing against the mocks on 127.0.0.1, Moodle's HTTP security settings must allow
those hosts and ports (*Site administration > General > Security > HTTP security*).

## Command line

```
php admin/tool/eportal_xapi/cli/fetch.php [--force] [--forward] [--metainfo=<delivery_id>]
php admin/tool/eportal_xapi/cli/backfill.php --since=2026-04-01T00:00:00.000 [--until=…] [--resume]
```

The backfill uses its own cursor and never changes the live one.

## For developers

Other plugins read the data through `\tool_eportal_xapi\api` (no capability checks inside: the
caller checks). Validators implement `\tool_eportal_xapi\validator\validator_interface`. Tests:
PHPUnit (`tests/`, fixtures from 相互運用標準モデル Ver. 6.00 資料8/9) and Behat
(`tests/behat/monitor.feature`). No test reaches the network.

## Privacy

Statements are personal data about children. Only the UUID identifies a learner; names and
e-mail addresses are never stored or forwarded. The privacy provider exports and deletes a
user's statements by user id and by UUID, and a deleted user's statements are deleted
immediately.

## 日本語

学習eポータル（相互運用標準モデル Ver. 6.00）として動作する Moodle 5.3 サイト向けの管理ツールです。
MEXCBT のスタディ・ログ（学習ログ、xAPI ステートメント）を取得して本サイトに保存し、LRS に転送します。

> **アルファ版・実際の MEXCBT との接続は未検証です。** 模擬 MEXCBT とテスト用 LRS でのみ開発・テストしています。

- **取得**：MEXCBT のトークンエンドポイントから OAuth 2.0 クライアントクレデンシャル（署名付き JWT）で
  アクセストークンを取得し、スタディ・ログ API を `since` 指定で読み込みます。`more` の URL は改変せずにそのまま使います。
  429・5xx エラーの後は間隔を空けて再試行します（最長 24 時間）。
- **署名鍵**：mod_mexcbt がある場合は LTI と同じ鍵ペアで署名します（標準モデルの要件）。ない場合は本プラグイン独自の鍵を使い、状況ページに警告を表示します。
- **保存**：ステートメント ID で重複を除いて保存し、レポート（report_eportal）用の項目を抽出します。
- **チェック**：学習者は利用者識別子（UUID）だけで識別されなければなりません。氏名・メールアドレス等を含むステートメントは転送せず、保存する写しからも削除します。
- **転送**：xAPI 1.0.3 で LRS に一括送信します（OAuth 2.0。テスト用 LRS では Basic 認証も可）。
- **問題メタ情報**：getMetaInfo で取得します（406＝非公開も記録）。
- **状況ページ**：最終取得日時・件数・エラー、「今すぐ実行」ボタン。
- **CLI**：`cli/fetch.php`（1 回取得）、`cli/backfill.php`（過去分の取込。通常の取得位置は変更しません）。
- **プライバシー**：児童生徒の個人データとして扱います。ユーザ削除時には保存済みステートメントも削除します。

設定：サイト管理 > プラグイン > 管理ツール > 学習eポータル スタディ・ログ連携（MEXCBT xAPI）

## Licence

GNU GPL v3 or later. © 2026 Adam Jenkins <adam@wisecat.net>. Parts adapted from Moodle's
`mod_lti` (key generation, JWKS publishing) keep their original authors' copyright lines.
