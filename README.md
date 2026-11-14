# 基本情報用語集アプリ簡易版

Laravel API、Vue + TypeScriptのフロント、Pythonの意味検索サービスを分けたローカル開発用のベースです。LLMおよび外部生成AI APIは使いません。

## 3方式検索の試験ブランチ

`experiment/triple-hybrid-search` ではRuri・BM25・公式SoftMatcha 2の順位を統合して比較できます。`start-hybrid.ps1` で起動し、管理画面の「検索比較」を開いてください。通常検索の方式は管理画面の「検索設定」で切り替えます。詳細・検証結果・制約は [3方式検索の手順](docs/triple-hybrid-search.md) に記載しています。

## このPCでの起動・停止

Docker Desktopを起動した状態で、プロジェクト直下のPowerShellから実行します。必要なパッケージとモデルはこのPCに導入済みです。

```powershell
.\start-local.ps1
```

起動後、http://127.0.0.1:5173 を開きます。DB・Laravel・Python意味検索・Vueを起動し、意味検索を事前に準備します。各サービスはバックグラウンドで動き、起動済みの場合は再利用します。ポート5173・18080・8001・33067はローカルホストだけで待ち受けます。ログは `.local/` に保存します。

```powershell
.\stop-local.ps1
# DBも停止する場合
.\stop-local.ps1 -StopDatabase
```

停止対象はこのスクリプトが起動し、プロセスIDと起動時刻を記録したサービスだけです。別の端末から手動起動したものは、その端末で終了してください。PC再起動後は起動スクリプトを再実行します。

## 実装済み

- 検索中心のトップ画面（収録用語一覧は非表示）、検索結果の分野絞り込み、用語詳細と関連用語
- 用語名・読み・別名・キーワードによる検索（全角英数字を正規化）
- 用語と関連用語のDBマイグレーション、4用語のサンプル投入
- PythonのRuri v3 30m検索サービス、およびLaravelからの接続処理
- 意味検索が停止している場合のキーワード検索への切り替えと通知

このPCにはCPU版のPython実行環境とRuri v3 30mを導入済みで、Laravelのローカル設定で意味検索を有効にしています。別のPCではPythonサービスの導入手順を実行してください。検索サービスが停止している場合はキーワード検索に切り替わり、通知を表示します。

## 索引から調べる

ヘッダーの「索引」から用語名を一覧できます。「あ・か・さ・た・な・は・ま・や・ら・わ・英数字」と分野で絞り込み、用語を選ぶと会話欄へ解説と関連用語を追加します。読みの濁音・半濁音・カタカナは五十音の各行にまとめます。英字・数字で始まる用語は「英数字」に表示します。スマートフォンでは全画面で索引を開き、選択後に会話画面へ戻ります。

索引の分類テストはfrontendディレクトリで `node --test tests/index.test.mjs` を実行します。

## 管理画面

http://127.0.0.1:5173/admin から管理者ログインできます。用語・解説・別名・分類の登録／編集、関連用語の設定、校閲・公開状態の管理に対応しています。初回管理者は `admin@example.test`、初期パスワードは `.local/admin-credentials.txt` を参照してください。ログイン後にパスワードを変更してください。

用語帳は公開済みだけを表示します。現在の46用語は未校閲・非公開なので、管理画面で内容を確認し、校閲済み・公開で保存すると表示されます。詳細は [管理画面の手順](docs/admin.md) を参照してください。

## 構成

```text
frontend/        Vue 3 + TypeScript + Vite
backend/         Laravel 12 API（PHP 8.2以降）
search-service/  Python + Ruri v3 30m（内部サービス、任意で有効化）
data/terms.json  校閲前のサンプル用語
compose.yaml    ローカル開発用MariaDB 11.4
docs/           要件とAPI・開発メモ
web/            最初に作成した静的な画面ひな形（旧版、起動対象外）
```

## 起動：MariaDBを使う

必要なもの：PHP 8.2以降（pdo_mysql、mbstring等）、Composer、Node.js 22.12以降または対応する新しい版、Docker Desktop（DBをDockerで動かす場合）。

プロジェクト直下のPowerShellで実行します。

```powershell
docker compose up -d db
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=18080
```

すでに `.env` を設定済みの場合はコピーを省略してください。MariaDBの接続は `.env.example` に設定済みです。初期パスワードはローカル試作用です。Dockerを使わず既存のMySQL/MariaDBを使う場合は、専用DBを作り接続情報を変更してください。

別のPowerShellで、プロジェクト直下から実行します。

```powershell
cd frontend
npm ci
npm run dev
```

ブラウザーで **http://127.0.0.1:5173** を開きます。開発時はViteが `/api` をLaravelへ転送するため、ブラウザーの接続先は一つです。API自体は別プロセスです。停止は各端末でCtrl+C、DBの停止はプロジェクト直下で `docker compose stop db` です。

## DBサーバーなしで画面確認する場合

MariaDB/MySQLがまだ使えない場合に限り、SQLiteを仮の確認用として使えます。本番DBの選択を変更するものではありません。

```powershell
cd backend
composer install
Copy-Item .env.sqlite.example .env
php artisan key:generate
New-Item database/database.sqlite -ItemType File -Force
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=18080
```

既存の `.env` やSQLite DBがある場合は、上書きせず設定・データを確認してください。フロントの起動手順は共通です。

## 意味検索

[Pythonサービスの手順](search-service/README.md)に従って導入し、Laravelの `SEMANTIC_SEARCH_ENABLED=true` を設定します。埋め込み用のモデルだけを使い、文章は生成しません。

## 確認コマンド

```powershell
cd backend
php artisan test
```

```powershell
cd frontend
npm run build
```

Laravelテストはメモリ内SQLiteでAPI・入力検証・関連用語・意味検索の障害時動作を確認します。MariaDB/MySQLでの確認と実モデルの精度評価は別に必要です。

## まだ含まれないもの

学生認証、学校ごとの購入者確認、本格的な検索精度評価、50人同時・30秒以内の負荷試験、本番向け公開設定は未実装です。ローカルホストでの開発用です。

技術の参考： [Laravel 12公式](https://laravel.com/docs/12.x/installation) / [Ruri公式モデル情報](https://huggingface.co/cl-nagoya/ruri-v3-30m)
