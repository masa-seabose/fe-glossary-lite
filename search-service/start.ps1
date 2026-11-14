$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
$pythonPath = Join-Path $PSScriptRoot '.venv\Scripts\python.exe'
if (-not (Test-Path -LiteralPath $pythonPath)) { throw 'Python環境がありません。READMEの導入手順を確認してください。' }
if (-not (Test-Path -LiteralPath (Join-Path $PSScriptRoot 'models\ruri-v3-30m\config.json'))) { throw 'Ruriモデルがありません。download_model.pyを実行してください。' }
$env:HF_HUB_OFFLINE = '1'
$env:TRANSFORMERS_OFFLINE = '1'
& $pythonPath -m uvicorn app:app --host 127.0.0.1 --port 8001
exit $LASTEXITCODE
