# 内部向け意味検索サービス

このPCにはCPU版PyTorch、Ruri v3 30m、必要なパッケージを導入済みです。Laravelのローカル設定で意味検索を有効にしています。LLMによる文章生成、外部AI APIは使用しません。

## 起動

プロジェクト直下からPowerShellで実行します。

```powershell
cd search-service
.\start.ps1
```

127.0.0.1:8001で待ち受けます。終了はCtrl+Cです。起動スクリプトは外部モデルサービスへの接続を無効にします。既に起動している場合は重複起動しないでください。起動確認は http://127.0.0.1:8001/health 。`model_loaded` は最初の検索後にtrueになります。

モデルはこのフォルダーの `models/ruri-v3-30m` から読み込みます。初回検索時は読み込みと用語の数値化に時間がかかるため、事前に検索してウォームアップしてください。用語ベクトルはメモリに保持し、Laravelから渡された用語の内容が変わると再作成します。

## 別のPCへの導入

Python 3.10以降を使用します。初回導入だけインターネット接続が必要です。

```powershell
python -m venv .venv
.\.venv\Scripts\python -m pip install torch --index-url https://download.pytorch.org/whl/cpu
.\.venv\Scripts\python -m pip install -r requirements.txt httpx
.\.venv\Scripts\python download_model.py
```

Laravelの `.env` に `SEMANTIC_SEARCH_ENABLED=true`、`SEMANTIC_SEARCH_THRESHOLD=0.82` を設定し、`php artisan config:clear` を実行します。依存バージョンの記録は `requirements-lock.txt` です。CPU版torchは上記の専用インデックスを使ってください。

## 検証

```powershell
.\.venv\Scripts\python -m unittest -v
.\.venv\Scripts\python evaluate_semantic.py
```

前者は仮エンコーダーによる処理のテスト、後者は実モデルによる10問の小規模確認です。結果は `../data/semantic-evaluation.json` に保存します。一般的な精度を保証する評価ではありません。

初期閾値0.82は、8問の用語質問と2問の範囲外質問で確認した値です。類似度は正答確率ではありません。収録用語・質問例が増えたら再調整します。50人同時・30秒以内の負荷試験は未実施です。

モデルとライセンス（Apache-2.0）：https://huggingface.co/cl-nagoya/ruri-v3-30m
