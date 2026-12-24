# Test fixtures

Copied byte-for-byte (same file names) from the suite's spec samples, which are extracted from
相互運用標準モデル Ver. 6.00 (ICT CONNECT 21, 2026-03-27), 付録 資料 8 and 資料 9.

| File | Source |
|---|---|
| `v6-appx8_*.json` (6 files) | 資料 8 MEXCBT が提供する xAPI ステートメントのサンプル, pp.147–155 |
| `v6-appx9_p156-160_mexcbt-metainfo-api-response.json` | 資料 9 MEXCBT 問題メタ情報 API データサンプル, pp.156–160 |

Copied on 2026-10-07. The same files are published in the
[eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures) repository under `spec/v6/`.
The plugin never reads that repository at runtime.

Quirks kept on purpose: the `completed` sample's `actor.account.homePage` has a trailing space,
and the statements say `"version": "1.0.0"`. Do not "fix" them: the tests check that the
plugin copes with them.

SHA-256 at copy time:

```
d59de303ab56d60f72863d012c224abd61c3ce067a76b92955ea66b611a820d3  v6-appx8_p147-148_xapi_attempted.json
181eda19a61953191be9e755da3fb8ee12671d1ad9c7d0baf2386b390143af4b  v6-appx8_p148-149_xapi_completed.json
ee40485e7e7e5b6ebf86c43214720d5b5799138122d8d8efe17fe2a4477406b1  v6-appx8_p149-151_xapi_answered_type1-item.json
a13398c204a0c363baf3a13076293fed0a0ccc420ae0aa0eb20c32086a82bd39  v6-appx8_p151-152_xapi_answered_type2-item.json
130e4ffe5be68ce898178b47cfc20a8eeb8a91b8a2d347b9638090810b571d9b  v6-appx8_p152-154_xapi_answered_type2-interaction.json
5459857f73d5ee6a052e666e4d6b3ff17d7e817077d0c3057eb9b907baa30bf1  v6-appx8_p154-155_xapi_viewed.json
d89f4775321c3fd30f03197d5ba48d7f770465a4e5688cdddfcbd909f167e8ae  v6-appx9_p156-160_mexcbt-metainfo-api-response.json
```

## Source and licence

The `v6-*` files are copied from 初等中等教育におけるシステム間連携のための相互運用標準モデル Ver. 6.00
(一般社団法人 ICT CONNECT 21, 2026-03-27), prepared under contract to 文部科学省 and published on its
教育データ標準 page: <https://www.mext.go.jp/a_menu/other/data_00001.htm>. PDF:
<https://ictconnect21.jp/ict/wp-content/uploads/2026/03/PSE_interoperability_standard_V6p00.pdf>.
They are used here as conformance-test data and are not covered by this repository's GPL licence.

Because of that, the seven `v6-*` files are listed as `export-ignore` in `.gitattributes`: release
archives (`git archive`, the Moodle Plugins directory ZIP) leave them out, so everything in a
release package is GPL. The tests that read them call `markTestSkipped()` when they are missing,
so run those tests from a git clone.
