# Contributing

Issues and pull requests are welcome at
<https://github.com/adamjenkins/moodle-tool_eportal_xapi>.

- Please open an issue first for a larger change, so we can agree on the approach.
- Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle)
  and keep `phpcs --standard=moodle` clean.
- Add or update PHPUnit tests (and Behat tests for page changes). A bug fix should come with a
  test that fails without it.
- Run the checks the CI runs, with [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/)
  on Moodle 5.3: `phplint`, `phpcs`, `phpdoc`, `validate`, `savepoints`, `mustache`, `grunt`,
  `phpunit` and `behat` (see `.github/workflows/ci.yml`).
- English strings live in `lang/en/`. Other languages, Japanese included, are not kept in this
  repository: they are contributed through Moodle's translation tool
  [AMOS](https://lang.moodle.org/).
- Do not put real learners' data in issues, pull requests or test fixtures.

Security problems: please follow [SECURITY.md](SECURITY.md) instead of opening a public issue.

---

# 貢献について

Issue やプルリクエストを歓迎します：<https://github.com/adamjenkins/moodle-tool_eportal_xapi>

- 大きな変更は、進め方を相談するため先に Issue を作成してください。
- [Moodle のコーディングスタイル](https://moodledev.io/general/development/policies/codingstyle) に従い、
  `phpcs --standard=moodle` で警告が出ないようにしてください。
- PHPUnit のテスト（画面の変更には Behat のテスト）を追加・更新してください。不具合の修正には、修正がないと失敗するテストを付けてください。
- CI と同じチェックを [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) で Moodle 5.3 上で実行してください：
  `phplint`・`phpcs`・`phpdoc`・`validate`・`savepoints`・`mustache`・`grunt`・`phpunit`・`behat`（`.github/workflows/ci.yml` 参照）。
- 英語の文字列は `lang/en/` にあります。日本語を含む他の言語はこのリポジトリでは管理せず、Moodle の翻訳ツール
  [AMOS](https://lang.moodle.org/) を通じて提供してください。
- Issue・プルリクエスト・テストデータに実在の児童生徒のデータを含めないでください。

セキュリティ上の問題は、公開の Issue ではなく [SECURITY.md](SECURITY.md) の方法でご報告ください。
