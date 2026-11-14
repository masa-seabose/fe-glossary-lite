$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
docker compose -f compose.hybrid.yaml up -d --build softmatcha2
if ($LASTEXITCODE -ne 0) { throw 'SoftMatcha 2の起動に失敗しました。' }
for ($attempt = 0; $attempt -lt 40; $attempt++) {
    try { $health = Invoke-RestMethod -Uri 'http://127.0.0.1:8002/health' -TimeoutSec 2; if ($health.engine -eq 'softmatcha2') { break } } catch {}
    if ($attempt -eq 39) { throw 'SoftMatcha 2の起動を確認できませんでした。' }
    Start-Sleep -Seconds 1
}
Write-Output 'SoftMatcha 2の索引を準備しています…'
$sampleTerms = Get-Content -LiteralPath data/terms.json -Raw | ConvertFrom-Json
$documents = @($sampleTerms | ForEach-Object { @{id=$_.id; text=($_.name + ' ' + $_.english + ' ' + ($_.aliases -join ' ') + ' ' + $_.description + ' ' + ($_.keywords -join ' '))} })
$payload = @{query='命令のアドレスを保持する'; documents=$documents} | ConvertTo-Json -Depth 5
Invoke-RestMethod -Uri 'http://127.0.0.1:8002/search' -Method Post -ContentType 'application/json; charset=utf-8' -Body ([System.Text.Encoding]::UTF8.GetBytes($payload)) -TimeoutSec 120 | Out-Null
# Restart only processes created and recorded by this project's launcher.
& .\stop-local.ps1
$envPath = Join-Path $PSScriptRoot 'backend/.env'
$text = [System.IO.File]::ReadAllText($envPath)
if ($text -match '(?m)^SEARCH_STRATEGY=') { $text = [regex]::Replace($text, '(?m)^SEARCH_STRATEGY=.*$', 'SEARCH_STRATEGY=triple') }
else { $text += "`nSEARCH_STRATEGY=triple`n" }
[System.IO.File]::WriteAllText($envPath, $text, [System.Text.UTF8Encoding]::new($false))
& .\start-local.ps1
Write-Output '管理画面にログインし、「検索比較」で従来方式と比較できます。'
