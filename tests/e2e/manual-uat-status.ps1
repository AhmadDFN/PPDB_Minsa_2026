$ErrorActionPreference = 'Stop'
$runtime = Join-Path $env:LOCALAPPDATA 'PPDBM-Manual-UAT'
$state = Join-Path $runtime 'runtime.json'
if (-not (Test-Path $state)) { throw 'Runtime tidak aktif.' }
$info = Get-Content -Raw $state | ConvertFrom-Json
$proc = Get-Process -Id ([int]$info.pid) -ErrorAction SilentlyContinue
if ($proc) { Write-Host "Server: RUNNING (PID $($info.pid))" } else { Write-Host "Server: STOPPED (PID $($info.pid) tidak ditemukan)" }
try {
    $resp = Invoke-WebRequest -Uri "$($info.url)/__e2e_storage_probe" -UseBasicParsing -TimeoutSec 3
    Write-Host "HTTP probe: $($resp.Content)"
} catch { Write-Host 'HTTP probe: gagal (server tidak responsif)' }
Write-Host "URL: $($info.url)"
Write-Host "DB: $($info.db)"
Write-Host "Storage: $($info.storage)"
Write-Host "Credentials: $(Join-Path $runtime 'credentials.txt')"
