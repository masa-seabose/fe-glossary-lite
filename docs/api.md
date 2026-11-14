# APIと開発方針

## API

全APIのレスポンスはJSONです。クライアントは `Accept: application/json` を指定します。

| メソッド | パス | 内容 |
|---|---|---|
| GET | /api/health | Laravelの応答確認（DB・意味検索の稼働保証ではない） |
| GET | /api/categories | 公開対象の分野一覧 |
| GET | /api/terms | 公開対象の用語一覧 |
| GET | /api/terms/{slug} | 解説と関連用語。未登録は404 |
| POST | /api/search | `{"query":"COTS"}`。空白のみ・500文字超は422 |

検索時は任意の `category` を指定可能。指定した分野内で候補を抽出・順位付けします。

検索応答：`query`、`mode`（keyword / hybrid）、`warning`（通知またはnull）、`data`（候補一覧）。各候補の `match` は exact / keyword / semantic。意味検索のスコアを正答確率として表示しません。

用語の状態は `draft` / `published` を想定します。サンプルはdraftです。`.env.example` はローカル確認用として `GLOSSARY_INCLUDE_DRAFTS=true` にしています。設定を省略した場合は下書きを表示しません。

## データ

`terms` に用語、`term_relations` に有向の関連付けを保存します。サンプル投入は `TermSeeder` で繰り返し可能です。投入時は同じslugの原稿をJSONの内容で更新するため、管理画面の導入後に本番での再投入運用を見直します。

DBはMySQLまたはMariaDBを使用します。composeにはMariaDBを選定しました。SQLiteは開発確認・自動テスト限定です。

## 段階

現段階は検索アプリのベースです。意味検索は用語全件を内部サービスへ渡し、サービスがベクトルをメモリにキャッシュします。収録規模が決まったらDBから索引への同期を独立させます。

学生認証、利用資格の確認と管理画面は次の段階で実装します。学生向け画面はフロントで提供し、ブラウザーからPythonへは接続させません。本番ではLaravelの認証・認可、接続制御、タイムアウト・負荷制御を追加します。
