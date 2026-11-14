param([switch] $StopDatabase)
$ErrorActionPreference = 'Stop'
$runtimePath = Join-Path $PSScriptRoot '.local'
foreach ($name in @('frontend', 'backend', 'search')) {
    $recordPath = Join-Path $runtimePath "$name.json"
    if (-not (Test-Path -LiteralPath $recordPath)) { continue }
    $record = Get-Content -LiteralPath $recordPath -Raw | ConvertFrom-Json
    $process = Get-Process -Id $record.pid -ErrorAction SilentlyContinue
    if (-not $process) { continue }
    if ($process.StartTime.ToUniversalTime() -ne ([datetime]$record.started).ToUniversalTime()) {
        Write-Warning "$name のプロセスIDは別のプロセスに再利用されています。停止を省略します。"
        continue
    }
    # Capture the owned process tree before stopping its parent (Python/Node may launch helpers).
    $allProcesses = @(Get-CimInstance Win32_Process)
    $ownedIds = [System.Collections.Generic.List[int]]::new()
    $ownedIds.Add([int] $process.Id)
    for ($index = 0; $index -lt $ownedIds.Count; $index++) {
        foreach ($child in $allProcesses | Where-Object { $_.ParentProcessId -eq $ownedIds[$index] }) {
            if (-not $ownedIds.Contains([int] $child.ProcessId)) { $ownedIds.Add([int] $child.ProcessId) }
        }
    }
    for ($index = $ownedIds.Count - 1; $index -ge 0; $index--) {
        Stop-Process -Id $ownedIds[$index] -ErrorAction SilentlyContinue
    }
    Write-Output "$name を停止しました。"
}
if ($StopDatabase) {
    Set-Location -LiteralPath $PSScriptRoot
    docker compose stop db
    if ($LASTEXITCODE -ne 0) { throw 'DBの停止に失敗しました。' }
}
