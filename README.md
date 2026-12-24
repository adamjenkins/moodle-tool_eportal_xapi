# Learning e-portal study-log sync (tool_eportal_xapi)

Moodle 5.3 admin tool that lets a Moodle site acting as a **学習eポータル** (learning
e-portal, as defined by 相互運用標準モデル Ver. 6.00, ICT CONNECT 21, March 2026) fetch MEXCBT
study logs (xAPI statements), keep them for reports, and forward them to a Learning Record
Store (LRS).

It is part of the 学習eポータル suite for Moodle:

- [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal): identity layer (user identifier UUIDs, profile values)
- [moodle-tool_oneroster](https://github.com/adamjenkins/moodle-tool_oneroster): OneRoster 1.2 Japan Profile roster import
- [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt): MEXCBT tests as Moodle activities (LTI 1.3)
- [moodle-tool_eportal_xapi](https://github.com/adamjenkins/moodle-tool_eportal_xapi): this plugin, the MEXCBT study-log sync
- [moodle-report_eportal](https://github.com/adamjenkins/moodle-report_eportal): learning-data reports
- [moodle-block_eportal_home](https://github.com/adamjenkins/moodle-block_eportal_home): learner home block
- [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures): test data
- [eportal-mock-mexcbt](https://github.com/adamjenkins/eportal-mock-mexcbt): mock MEXCBT for testing
- [eportal-mock-lrs](https://github.com/adamjenkins/eportal-mock-lrs): mock LRS for testing

## Status

**ALPHA.** Built and tested only against the suite's mock MEXCBT, mock LRS and generated test
data. It has **not** been verified against the real MEXCBT service (whose host names are not
public) or a real LRS, and it is not conformance-certified. Do not use it with real learners'
data until it has been tested against the real services.

## What it does

1. **Fetch** (scheduled task, every 30 minutes): gets an access token from
   `POST /api/Lti/AccessToken/<portal ID>` (OAuth 2.0 client credentials,
   `client_assertion` = RS256 JWT with `iss` = `sub` = the LTI issuer, `aud` = the token URL;
   V6 p.60-64), then reads `GET /v2/xAPI/statements?since=…` (`since` is inclusive), following
   the `more` URL **unchanged** until it is absent (V6 p.65-69). A `more` URL on another scheme,
   host or port than the configured study-log URL is refused, so the token is never sent
   elsewhere. After 429/5xx errors it waits 2^n × 30 minutes (at most 24 hours).
2. **Stage**: each statement is stored once (unique statement id), with the columns reports
   need: actor UUID, verb, object, deliveryId, parent, success, completion, scores, response,
   timestamp.
3. **Check**: validators run on every statement. `actor_uuid` always runs: the actor must be an
   `Agent` identified by `account.name` = UUID (V6 p.85), with no `mbox`, `mbox_sha1sum`,
   `openid` or `name` (V6 p.104). A statement that fails is never forwarded, and those
   properties are removed from the stored copy.
4. **Forward** (every 10 minutes, if enabled): POSTs batches to the LRS `statements` resource
   with `X-Experience-API-Version: 1.0.3`, using OAuth 2.0 client credentials (required by the
   standard model, V6 p.102) or HTTP Basic (test LRS only). Nothing else is ever written to the
   LRS. A statement the LRS refuses on its own is marked failed. A failure of the whole run
   (network, 429, 5xx, 401/403, a missing setting) leaves the statements waiting and pauses
   forwarding for 9 minutes, doubling after each further failure up to 6 hours, and never
   shorter than the LRS's `Retry-After`.
5. **Question metadata** (daily): `getMetaInfo` for every delivery seen (V6 p.70-77); 406 (not
   public) is remembered.
6. **Purge** (daily): statements fetched longer ago than the retention period are deleted,
   except those still waiting to be forwarded. The age counts from when this site fetched a
   statement, not from the date in it.

## Requirements

- Moodle 5.3 (`$plugin->requires = 2026100500`); no other Moodle version is supported.
- PHP 8.3 or 8.4, with the `openssl` extension (key generation and JWT signing).
- Optional: [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt). With it, the
  client assertion is signed with the portal's LTI key pair, as the standard model requires
  (V6 p.60-61), and the portal ID comes from mod_mexcbt. Without it, the plugin uses its own key
  pair (JWKS at `/admin/tool/eportal_xapi/certs.php`), and the status page warns.
- Optional: [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal).
  With it, statements are matched to Moodle users by the user identifier (UUID). Without it,
  statements are kept but not linked to users.

## Installation

1. Put the plugin in `public/admin/tool/eportal_xapi` of your Moodle 5.3 code (for example
   `git clone https://github.com/adamjenkins/moodle-tool_eportal_xapi.git public/admin/tool/eportal_xapi`).
2. Visit *Site administration > Notifications* (or run `php admin/cli/upgrade.php`) to install it.
3. Configure it (below). It does nothing until it is enabled.

## Configuration

*Site administration > Plugins > Admin tools > Learning e-portal study-log sync (MEXCBT xAPI) >
Study-log sync settings*:

1. **MEXCBT token URL**: the full token endpoint, ending `/api/Lti/AccessToken/<portal ID>`.
   You may write `{portalid}` for the ID.
2. **Portal ID**: only when mod_mexcbt is not installed.
3. **MEXCBT study-log URL** (ending `/v2/xAPI/statements`) and, optionally, the **question
   metadata URL** (ending `/mjk/apis/getMetaInfo`).
4. **Scopes**: the defaults are the scope strings on V6 p.70. Both are requested together by
   default, because the scope table on V6 p.61 pairs them the other way round.
5. **Fetch study logs from**: the first `since` value (set at install to 30 days earlier).
6. For LRS forwarding: **Forward to the LRS**, the **LRS endpoint** (ending `/xapi/`), and the
   OAuth 2.0 token URL, client ID and secret (or a Basic user name and password for a test LRS).
7. **Enable study-log sync**.

Every URL must be https. Plain http is accepted only for `localhost`, `127.0.0.1` and `::1`
(the mocks). The rule is checked when a setting is saved and again when a URL is used. To test
against the mocks on 127.0.0.1, Moodle's HTTP security settings must also allow those hosts and
ports (*Site administration > General > Security > HTTP security*).

The status page, *Site administration > Plugins > Admin tools > Learning e-portal study-log
sync (MEXCBT xAPI) > Study-log sync status*, shows the last sync, errors, counts and buttons to
run now.

### Command line

```
php admin/tool/eportal_xapi/cli/fetch.php [--force] [--forward] [--metainfo=<delivery_id>]
php admin/tool/eportal_xapi/cli/backfill.php --since=2026-04-01T00:00:00.000 [--until=…] [--resume]
```

The backfill uses its own cursor and never changes the live one. Each fetch source and the
forwarder run under a lock, so the scheduled tasks, "run now" and the CLI never run the same
work twice at once.

## Capabilities

| Capability | Default | What it allows |
|---|---|---|
| `tool/eportal_xapi:viewstatus` | Manager | See the status page (counts and errors only, no statements). |
| `tool/eportal_xapi:manage` | nobody (admins have it) | Run the fetch or forward now, and retry failed statements. |

The settings themselves need `moodle/site:config`.

## Known limitations

- Unverified against the real MEXCBT and a real LRS (see Status). Open questions that only the
  real service can answer: whether `since` must carry a `Z` suffix (it is sent without one, as
  in the V6 p.66 example), and which statement time `since` filters on. After a complete page
  chain, `since` moves to the newest statement time seen (capped by
  `X-Experience-API-Consistent-Through`) minus 6 hours, which also covers the hours-long delay
  before MEXCBT makes logs available (V6 p.60).
- Statements fetched while **Forward to the LRS** is off are kept but marked "not forwarded",
  and they are **not** sent if forwarding is switched on later. Statements that were waiting
  when forwarding was switched off stay waiting (and are not purged) until it is switched on
  again.
- No key-management user interface: the fallback key pair is generated at install, and only its
  JWKS is shown.
- Forwarding Moodle's own activity to the LRS (for example with `logstore_xapi`, using the same
  UUID actors) is not implemented.
- Statements are de-duplicated by statement id only.

## Security notes

- The LRS password and client secret are stored encrypted with Moodle's site encryption key
  (`\core\encryption`); the upgrade to 2026122400 encrypts values saved by earlier builds. A
  value set in `config.php` is used as it is. If the site's encryption key changes, enter the
  secrets again.
- Responses are size-capped: a study-log page or metadata response over 50 MB, or a token or
  LRS response over 1 MB, is refused with an error instead of being read into memory.
- The fallback RSA private key (used only without mod_mexcbt) is also stored in the plugin
  configuration, as mod_lti stores its own key. With mod_mexcbt, this plugin never holds a key.
- Tokens are kept in memory for one task run only.
- All URLs must be https (see Configuration). Moodle's blocked-hosts and allowed-ports settings
  apply to every request.

## Privacy

Statements are personal data about children. Only the UUID identifies a learner; names and
e-mail addresses are never stored or forwarded. The privacy provider exports and deletes a
user's statements by user id and, when ltisource_eportal is installed, by UUID. When a Moodle
user is deleted, or their data is erased through a data request, their statements are deleted
whether or not they were linked to the account, and a hash of their UUID is kept so that the
same statements are not stored again by a later fetch and are never linked to another account.
That hash (in `tool_eportal_xapi_cursor`) is declared in the privacy metadata. Statements already forwarded to the LRS must be
deleted in the LRS.

## For developers

Other plugins read the data through `\tool_eportal_xapi\api` (no capability checks inside: the
caller checks). Validators implement `\tool_eportal_xapi\validator\validator_interface`. Tests:
PHPUnit (`tests/`, fixtures from 相互運用標準モデル Ver. 6.00 資料8/9, see
`tests/fixtures/README.md`; the tests that need them are skipped in a release package, which
leaves them out) and Behat (`tests/behat/monitor.feature`). No test reaches the network.
See [CONTRIBUTING.md](CONTRIBUTING.md).

## Support

Report bugs and ask questions at
<https://github.com/adamjenkins/moodle-tool_eportal_xapi/issues>. Report security problems
privately as described in [SECURITY.md](SECURITY.md), not in a public issue.

## Licence

GNU GPL v3 or later. © 2026 Adam Jenkins <adam@wisecat.net>. Parts adapted from Moodle's
`mod_lti` (key generation, JWKS publishing) keep their original authors' copyright lines. The
test fixtures `tests/fixtures/v6-*.json` in the git repository are sample statements copied
from 相互運用標準モデル Ver. 6.00 (© ICT CONNECT 21) and are not covered by the GPL; they are left
out of release packages (`.gitattributes` export-ignore), so the package is GPL only. See
`tests/fixtures/README.md`.

---

# 学習eポータル スタディ・ログ連携（tool_eportal_xapi）

学習eポータル（相互運用標準モデル Ver. 6.00、ICT CONNECT 21、2026 年 3 月）として動作する
Moodle 5.3 サイト向けの管理ツールです。MEXCBT のスタディ・ログ（学習ログ、xAPI ステートメント）を
取得して本サイトに保存し、レポートに使えるようにし、LRS（学習記録ストア）に転送します。

Moodle 用 学習eポータル プラグイン群の一つです。

- [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal)：利用者識別子（UUID）とプロファイル情報
- [moodle-tool_oneroster](https://github.com/adamjenkins/moodle-tool_oneroster)：OneRoster 1.2 Japan Profile 名簿の取込
- [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt)：MEXCBT のテストを Moodle の活動として利用（LTI 1.3）
- [moodle-tool_eportal_xapi](https://github.com/adamjenkins/moodle-tool_eportal_xapi)：本プラグイン（MEXCBT スタディ・ログ連携）
- [moodle-report_eportal](https://github.com/adamjenkins/moodle-report_eportal)：学習データのレポート
- [moodle-block_eportal_home](https://github.com/adamjenkins/moodle-block_eportal_home)：学習者向けホームのブロック
- [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures)：テストデータ
- [eportal-mock-mexcbt](https://github.com/adamjenkins/eportal-mock-mexcbt)：テスト用の模擬 MEXCBT
- [eportal-mock-lrs](https://github.com/adamjenkins/eportal-mock-lrs)：テスト用の模擬 LRS

## 開発状況

**アルファ版です。** 本プラグイン群の模擬 MEXCBT・模擬 LRS・生成したテストデータでのみ開発・テストしています。
実際の MEXCBT（ホスト名は非公開）や実際の LRS との接続は**未検証**で、適合性の認証も受けていません。
実際の環境で検証するまで、実在の児童生徒のデータには使用しないでください。

## 機能

1. **取得**（定期タスク、30 分ごと）：トークンエンドポイント `POST /api/Lti/AccessToken/<学習eポータル識別子>` から
   OAuth 2.0 クライアントクレデンシャル（署名付き JWT、`iss` = `sub` = LTI の issuer、`aud` = トークン URL。V6 p.60-64）で
   アクセストークンを取得し、`GET /v2/xAPI/statements?since=…`（`since` は指定日時を含む）を読み込みます。
   `more` の URL は改変せずにそのまま使い、なくなるまで続けます（V6 p.65-69）。設定したスタディ・ログ URL と
   スキーム・ホスト・ポートが異なる `more` の URL は拒否し、トークンを他の宛先に送りません。
   429・5xx エラーの後は 2^n × 30 分（最長 24 時間）待ちます。
2. **保存**：ステートメント ID で重複を除いて 1 回だけ保存し、レポート用の項目（UUID、動詞、対象、deliveryId、
   親アクティビティ、成否、完了、得点、解答、日時）を抽出します。
3. **チェック**：すべてのステートメントに検証を行います。`actor_uuid` は常に有効で、学習者は `Agent` として
   `account.name` = 利用者識別子（UUID）だけで識別されなければなりません（V6 p.85）。`mbox`・`mbox_sha1sum`・`openid`・`name`
   は認めません（V6 p.104）。不合格のステートメントは転送せず、保存する写しからもそれらの項目を削除します。
4. **転送**（10 分ごと、有効な場合）：LRS の `statements` リソースに `X-Experience-API-Version: 1.0.3` で一括送信します。
   認証は OAuth 2.0 クライアントクレデンシャル（標準モデルの要件、V6 p.102）、またはテスト用 LRS 向けの Basic 認証です。
   LRS にはステートメント以外を書き込みません。LRS が個別に拒否したステートメントは「失敗」になります。
   通信障害・429・5xx・401/403・設定不足など実行全体が失敗した場合は、ステートメントを転送待ちのまま残し、
   転送を 9 分間停止します（失敗が続くたびに倍、最長 6 時間。LRS の `Retry-After` より短くはしません）。
5. **問題メタ情報**（毎日）：取得したテストごとに getMetaInfo を呼び出します（V6 p.70-77）。406（非公開）も記録します。
6. **削除**（毎日）：取得してから保存期間を過ぎたステートメントを削除します（転送待ちのものは残します）。
   期間はステートメント内の日時ではなく、このサイトが取得した時点から数えます。

## 動作要件

- Moodle 5.3（`$plugin->requires = 2026100500`）。他のバージョンには対応していません。
- PHP 8.3 または 8.4、`openssl` 拡張（鍵の生成と JWT 署名）。
- 任意：[moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt)。導入すると、標準モデルの要件どおり
  LTI と同じ鍵ペアでクライアントアサーションに署名し（V6 p.60-61）、学習eポータル識別子も mod_mexcbt から取得します。
  ない場合は本プラグイン独自の鍵ペア（JWKS は `/admin/tool/eportal_xapi/certs.php`）を使い、状況ページに警告を表示します。
- 任意：[moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal)。導入すると、
  利用者識別子（UUID）でステートメントを Moodle のユーザに結び付けます。ない場合は保存のみ行います。

## インストール

1. プラグインを Moodle 5.3 の `public/admin/tool/eportal_xapi` に置きます（例：
   `git clone https://github.com/adamjenkins/moodle-tool_eportal_xapi.git public/admin/tool/eportal_xapi`）。
2. 「サイト管理 > 通知」を開く（または `php admin/cli/upgrade.php` を実行する）とインストールされます。
3. 以下のとおり設定します。有効にするまでは何も行いません。

## 設定

「サイト管理 > プラグイン > 管理ツール > 学習eポータル スタディ・ログ連携（MEXCBT xAPI） > スタディ・ログ連携の設定」：

1. **MEXCBT トークン URL**：`/api/Lti/AccessToken/<学習eポータル識別子>` で終わる完全な URL。識別子の代わりに `{portalid}` と書けます。
2. **学習eポータル識別子**：mod_mexcbt がない場合のみ。
3. **MEXCBT スタディ・ログ URL**（`/v2/xAPI/statements` で終わる）と、必要に応じて**問題メタ情報 URL**（`/mjk/apis/getMetaInfo` で終わる）。
4. **スコープ**：既定値は V6 p.70 のスコープ文字列です。V6 p.61 の表では対応が逆になっているため、既定では両方を同時に要求します。
5. **取得開始日時**：最初の `since` の値（インストール時に 30 日前に設定）。
6. LRS へ転送する場合：**LRS に転送する**、**LRS エンドポイント**（`/xapi/` で終わる）、OAuth 2.0 のトークン URL・クライアント ID・
   シークレット（テスト用 LRS では Basic 認証のユーザ名とパスワード）。
7. **スタディ・ログ連携を有効にする**。

URL はすべて https でなければなりません。http は `localhost`・`127.0.0.1`・`::1`（模擬サーバ）に限り使用できます。
設定の保存時と、URL の使用時の両方で確認します。127.0.0.1 の模擬サーバでテストする場合は、Moodle の HTTP セキュリティ設定
（「サイト管理 > 一般 > セキュリティ > HTTP セキュリティ」）でそのホストとポートを許可する必要があります。

状況ページ（「サイト管理 > プラグイン > 管理ツール > 学習eポータル スタディ・ログ連携（MEXCBT xAPI） > スタディ・ログ連携の状況」）
に最終取得日時・エラー・件数と「今すぐ実行」ボタンがあります。

### コマンドライン

```
php admin/tool/eportal_xapi/cli/fetch.php [--force] [--forward] [--metainfo=<delivery_id>]
php admin/tool/eportal_xapi/cli/backfill.php --since=2026-04-01T00:00:00.000 [--until=…] [--resume]
```

過去分の取込（backfill）は専用のカーソルを使い、通常の取得位置は変更しません。取得と転送はそれぞれロックの下で動くため、
定期タスク・「今すぐ実行」・CLI が同じ処理を同時に実行することはありません。

## 権限

| 権限 | 既定 | 内容 |
|---|---|---|
| `tool/eportal_xapi:viewstatus` | マネージャ | 状況ページの閲覧（件数とエラーのみ。ステートメントは表示しません）。 |
| `tool/eportal_xapi:manage` | なし（サイト管理者は可） | 取得・転送の即時実行、失敗したステートメントの再試行。 |

設定の変更には `moodle/site:config` が必要です。

## 既知の制限

- 実際の MEXCBT と LRS では未検証です（「開発状況」参照）。実環境でしか確認できない点：`since` に `Z` を付ける必要があるか
  （V6 p.66 の例どおり付けずに送信しています）、`since` がどの日時で絞り込むか。ページをすべて読み終えると、`since` を
  取得した最新の日時（`X-Experience-API-Consistent-Through` を上限）から 6 時間前に進めます。これは MEXCBT がログを
  提供するまでの数時間の遅れ（V6 p.60）にも対応するためです。
- 「LRS に転送する」がオフの間に取得したステートメントは保存されますが「転送対象外」となり、後でオンにしても**送信されません**。
  オフにした時点で転送待ちだったものは、再びオンにするまで待機します（削除もされません）。
- 鍵管理の画面はありません。独自の鍵ペアはインストール時に生成し、JWKS のみを表示します。
- Moodle 自体の活動を同じ UUID で LRS に送る機能（`logstore_xapi` など）は未実装です。
- 重複の判定はステートメント ID のみで行います。

## セキュリティ上の注意

- LRS のパスワードとクライアントシークレットは、Moodle のサイト暗号鍵（`\core\encryption`）で暗号化して保存します。
  2026122400 へのアップグレードで、以前のビルドが保存した値も暗号化します。`config.php` で設定した値はそのまま使います。
  サイトの暗号鍵が変わった場合は、シークレットを入力し直してください。
- 応答の大きさに上限があります。学習ログのページや問題メタ情報が 50 MB、トークンや LRS の応答が 1 MB を超える場合は、
  メモリに読み込まずにエラーとします。
- 独自の RSA 秘密鍵（mod_mexcbt がない場合のみ使用）も、mod_lti と同様にプラグイン設定に保存されます。mod_mexcbt がある場合、本プラグインは鍵を保持しません。
- トークンは 1 回のタスク実行の間だけメモリに保持します。
- URL はすべて https です（「設定」参照）。すべての通信に Moodle の「ブロックするホスト」「許可するポート」設定が適用されます。

## プライバシー

ステートメントは児童生徒の個人データとして扱います。学習者を識別するのは UUID だけで、氏名やメールアドレスは保存も転送もしません。
プライバシー API では、ユーザ ID と（ltisource_eportal がある場合は）UUID でステートメントをエクスポート・削除します。
Moodle のユーザを削除したとき、またはデータ削除要求でデータを消去したときは、アカウントに結び付いているかどうかにかかわらず
そのユーザのステートメントを削除し、UUID のハッシュを残して、後の取得で同じステートメントを再保存しないよう、また別のアカウントに
結び付けないようにします。このハッシュ（`tool_eportal_xapi_cursor`）はプライバシーのメタデータに記載しています。
LRS に転送済みのステートメントは LRS 側で削除する必要があります。

## 開発者向け

他のプラグインは `\tool_eportal_xapi\api` でデータを読み込みます（内部では権限を確認しません。呼び出し側で確認してください）。
検証クラスは `\tool_eportal_xapi\validator\validator_interface` を実装します。テスト：PHPUnit（`tests/`、相互運用標準モデル
Ver. 6.00 資料8・9 のサンプルを使用。`tests/fixtures/README.md` 参照。リリースパッケージにはサンプルを含めないため、
それを使うテストはスキップされます）と Behat（`tests/behat/monitor.feature`）。
ネットワークには接続しません。[CONTRIBUTING.md](CONTRIBUTING.md) を参照してください。

## サポート

不具合の報告や質問は <https://github.com/adamjenkins/moodle-tool_eportal_xapi/issues> へお寄せください。
セキュリティ上の問題は公開の Issue ではなく、[SECURITY.md](SECURITY.md) の方法で非公開でご報告ください。

## ライセンス

GNU GPL v3 以降。© 2026 Adam Jenkins <adam@wisecat.net>。Moodle の `mod_lti` から取り入れた部分（鍵の生成、JWKS の公開）は
元の著作者の著作権表示を保持しています。git リポジトリの `tests/fixtures/v6-*.json` は相互運用標準モデル Ver. 6.00
（© ICT CONNECT 21）のサンプルステートメントの写しで、GPL の対象外です。リリースパッケージには含めません（`.gitattributes` の
export-ignore）。そのためパッケージはすべて GPL です（`tests/fixtures/README.md` 参照）。
