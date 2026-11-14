$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
& .\stop-local.ps1
$envPath = Join-Path $PSScriptRoot 'backend/.env'
$text = [System.IO.File]::ReadAllText($envPath)
if ($text -match '(?m)^SEARCH_STRATEGY=') { $text = [regex]::Replace($text, '(?m)^SEARCH_STRATEGY=.*$', 'SEARCH_STRATEGY=baseline') }
else { $text += "`nSEARCH_STRATEGY=baseline`n" }
[System.IO.File]::WriteAllText($envPath, $text, [System.Text.UTF8Encoding]::new($false))
& .\start-local.ps1
Write-Output '従来方式の初期設定で起動しました。管理画面で保存済みの検索設定がある場合は、そちらが優先されます。'
