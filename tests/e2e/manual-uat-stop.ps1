$ErrorActionPreference = 'Stop'
$runtime = Join-Path $env:LOCALAPPDATA 'PPDBM-Manual-UAT'
$state = Join-Path $runtime 'runtime.json'
if (-not (Test-Path $state)) { throw 'Runtime tidak aktif.' }
$info = Get-Content -Raw $state | ConvertFrom-Json

$proc = Get-CimInstance Win32_Process -Filter "ProcessId = $($info.pid)" -ErrorAction SilentlyContinue
if (-not $proc -or $proc.CommandLine -notmatch [regex]::Escape("127.0.0.1:$($info.port)") -or $proc.CommandLine -notmatch 'tests/e2e/router\.php') {
    throw "PID $($info.pid) bukan server Manual UAT; tidak dihentikan dan runtime tidak dihapus."
}
Stop-Process -Id ([int]$info.pid) -Force
Start-Sleep -Milliseconds 800
if (Get-Process -Id ([int]$info.pid) -ErrorAction SilentlyContinue) { throw 'Server belum berhenti; runtime tidak dihapus.' }
Remove-Item -LiteralPath $runtime -Recurse -Force
Write-Host 'Server Manual UAT dihentikan dan runtime disposable dihapus.'
