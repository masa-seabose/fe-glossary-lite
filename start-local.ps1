$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
$runtimePath = Join-Path $PSScriptRoot '.local'
New-Item -ItemType Directory -Path $runtimePath -Force | Out-Null

function Assert-Exit([string] $step) {
    if ($LASTEXITCODE -ne 0) { throw "$step に失敗しました。" }
}

function Test-Port([int] $port) {
    $client = [System.Net.Sockets.TcpClient]::new()
    try { $client.Connect('127.0.0.1', $port); return $true } catch { return $false } finally { $client.Dispose() }
}

function Wait-Endpoint([string] $url) {
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        try {
            $response = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 2
            if ($response.StatusCode -eq 200) { return }
        } catch { }
        Start-Sleep -Seconds 1
    }
    throw "起動を確認できません: $url 。.local内のログを確認してください。"
}

function Start-ServiceProcess([string] $name, [string] $exe, [string[]] $processArguments, [string] $directory) {
    $process = Start-Process -FilePath $exe -ArgumentList $processArguments -WorkingDirectory $directory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtimePath "$name.stdout.log") -RedirectStandardError (Join-Path $runtimePath "$name.stderr.log")
    @{ pid = $process.Id; started = $process.StartTime.ToUniversalTime().ToString('o'); executable = $exe } | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $runtimePath "$name.json") -Encoding utf8
}

foreach ($command in @('php', 'node', 'docker')) { Get-Command $command -ErrorAction Stop | Out-Null }
$pythonPath = Join-Path $PSScriptRoot 'search-service/.venv/Scripts/python.exe'
foreach ($required in @('backend/vendor/autoload.php', 'backend/.env', 'frontend/node_modules/vite/bin/vite.js', 'search-service/.venv/Scripts/python.exe', 'search-service/models/ruri-v3-30m/config.json')) {
    if (-not (Test-Path -LiteralPath (Join-Path $PSScriptRoot $required))) { throw "必要なファイルがありません: $required 。READMEの導入手順を確認してください。" }
}

Write-Output 'MariaDBを確認しています…'
docker compose up -d --wait db
Assert-Exit 'MariaDBの起動'
php backend/artisan migrate --force --no-ansi
Assert-Exit 'DBマイグレーション'
php backend/artisan config:clear --no-ansi
Assert-Exit 'Laravel設定の読込'

$env:HF_HUB_OFFLINE = '1'
$env:TRANSFORMERS_OFFLINE = '1'
$env:HF_HUB_DISABLE_TELEMETRY = '1'
if (-not (Test-Port 8001)) {
    Start-ServiceProcess 'search' $pythonPath @('-m', 'uvicorn', 'app:app', '--host', '127.0.0.1', '--port', '8001') (Join-Path $PSScriptRoot 'search-service')
}
Wait-Endpoint 'http://127.0.0.1:8001/health'
$searchHealth = Invoke-RestMethod -Uri 'http://127.0.0.1:8001/health' -TimeoutSec 5
if ($searchHealth.model -ne 'cl-nagoya/ruri-v3-30m') { throw '8001番ポートは別のサービスが利用しています。' }

if (-not (Test-Port 18080)) {
    Start-ServiceProcess 'backend' (Get-Command php).Source @('-S', '127.0.0.1:18080', '-t', 'public') (Join-Path $PSScriptRoot 'backend')
}
Wait-Endpoint 'http://127.0.0.1:18080/api/health'
$apiHealth = Invoke-RestMethod -Uri 'http://127.0.0.1:18080/api/health' -TimeoutSec 5
if ($apiHealth.app -ne 'fe-glossary-lite') { throw '18080番ポートは別のサービスが利用しています。' }

Write-Output '意味検索モデルを準備しています…'
# Cold loading can exceed the normal API request timeout. Warm the model directly first.
$warmupJson = @{ query = 'レジスタ'; documents = @(@{ id = 'warmup'; text = 'レジスタはプロセッサ内部の高速な記憶領域です。' }) } | ConvertTo-Json -Depth 4
$warmupBytes = [System.Text.Encoding]::UTF8.GetBytes($warmupJson)
Invoke-RestMethod -Uri 'http://127.0.0.1:8001/search' -Method Post -ContentType 'application/json; charset=utf-8' -Body $warmupBytes -TimeoutSec 120 | Out-Null
$requestBody = [System.Text.Encoding]::UTF8.GetBytes('{"query":"プロセッサ内部の高速な記憶場所"}')
$warmup = Invoke-RestMethod -Uri 'http://127.0.0.1:18080/api/search' -Method Post -ContentType 'application/json; charset=utf-8' -Body $requestBody -TimeoutSec 30
if ($warmup.warning -or (@('hybrid', 'triple', 'partial-hybrid') -notcontains $warmup.mode -and $warmup.data.Count -gt 0)) { throw '意味検索を利用できません。.local内のログとbackend/.envを確認してください。' }

if (-not (Test-Port 5173)) {
    Start-ServiceProcess 'frontend' (Get-Command node).Source @('node_modules/vite/bin/vite.js', '--host', '127.0.0.1', '--port', '5173', '--strictPort') (Join-Path $PSScriptRoot 'frontend')
}
Wait-Endpoint 'http://127.0.0.1:5173/'
$frontendPage = Invoke-WebRequest -Uri 'http://127.0.0.1:5173/' -UseBasicParsing -TimeoutSec 5
if ($frontendPage.Content -notmatch '基本情報用語集') { throw '5173番ポートは別のサービスが利用しています。' }
Write-Output '起動しました: http://127.0.0.1:5173'
Write-Output '各サービスはバックグラウンドで起動しています。ログは.localフォルダーにあります。'
