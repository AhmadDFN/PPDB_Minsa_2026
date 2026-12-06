param([switch]$ManualBook)
$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$runtime = Join-Path $PSScriptRoot '.runtime'
$resolvedRuntime = [System.IO.Path]::GetFullPath($runtime)
$resolvedRoot = [System.IO.Path]::GetFullPath($repo)
if (-not $resolvedRuntime.StartsWith($resolvedRoot + [System.IO.Path]::DirectorySeparatorChar, [System.StringComparison]::OrdinalIgnoreCase)) {
    throw 'Target cleanup di luar workspace.'
}
if ($ManualBook -and (Test-Path -LiteralPath $resolvedRuntime)) { throw 'Runtime E2E sedang digunakan.' }
if (Test-Path -LiteralPath $resolvedRuntime) { Remove-Item -LiteralPath $resolvedRuntime -Recurse -Force }
New-Item -ItemType Directory -Force -Path $resolvedRuntime, (Join-Path $runtime 'storage/app/private'), (Join-Path $runtime 'storage/framework/cache'), (Join-Path $runtime 'storage/framework/sessions'), (Join-Path $runtime 'storage/framework/views'), (Join-Path $runtime 'storage/logs') | Out-Null

$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
function New-RandomBytes([int]$length) { $bytes = New-Object byte[] $length; $rng.GetBytes($bytes); return $bytes }
function New-RandomHex([int]$length) { return [BitConverter]::ToString((New-RandomBytes $length)).Replace('-', '') }
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String((New-RandomBytes 32))
$env:NIK_HMAC_KEY = New-RandomHex 32
$env:OTP_HMAC_KEY = New-RandomHex 32
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path $resolvedRuntime 'e2e.sqlite'
$env:LARAVEL_STORAGE_PATH = Join-Path $resolvedRuntime 'storage'
$env:APP_URL = 'http://127.0.0.1:8765'
$env:E2E_BASE_URL = $env:APP_URL
$env:E2E_FIXTURE_PATH = Join-Path $resolvedRuntime 'fixtures.json'
$env:E2E_PASSWORD = New-RandomHex 12
$env:SUPERADMIN_PASSWORD = $env:E2E_PASSWORD
$env:DEFAULT_ADMIN_PASSWORD = $env:E2E_PASSWORD
# Laravel converts unquoted null to PHP null. Preserve the driver name as a string.
$env:OTP_DRIVER = '"null"'
$env:FONNTE_TOKEN = ''
$env:MAIL_MAILER = 'array'
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'file'
$env:QUEUE_CONNECTION = 'sync'
New-Item -ItemType File -Path $env:DB_DATABASE | Out-Null

$server = $null
try {
    Push-Location $repo
    php artisan migrate --force --no-interaction --quiet
    if ($LASTEXITCODE -ne 0) { throw 'Migrasi SQLite E2E gagal.' }
    php tests/e2e/seed.php
    if ($LASTEXITCODE -ne 0) { throw 'Seeder E2E gagal.' }
    $server = Start-Process -FilePath 'php' -ArgumentList @('-d', 'variables_order=EGPCS', '-S', '127.0.0.1:8765', '-t', 'public', 'tests/e2e/router.php') -WorkingDirectory $repo -WindowStyle Hidden -RedirectStandardOutput (Join-Path $resolvedRuntime 'server.out.log') -RedirectStandardError (Join-Path $resolvedRuntime 'server.err.log') -PassThru
    $ready = $false
    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Seconds 1
        try { $ready = (Invoke-WebRequest -Uri $env:APP_URL -UseBasicParsing -TimeoutSec 2).StatusCode -eq 200 } catch { }
        if ($ready) { break }
    }
    if (-not $ready) { throw 'Server E2E tidak siap.' }
    $probe = (Invoke-WebRequest -Uri "$($env:APP_URL)/__e2e_storage_probe" -UseBasicParsing -TimeoutSec 3).Content
    if ($probe -ne 'isolated') { throw 'Server E2E tidak memakai storage terisolasi.' }
    Push-Location (Join-Path $repo 'tests/e2e')
    if ($ManualBook) {
        $skill = Join-Path $env:USERPROFILE '.agents/skills/playwright-skill/run.js'
        node $skill manual-book.cjs
    } else {
        $node = 'C:\Program Files\nodejs\node.exe'
        if (-not (Test-Path $node)) { $node = (Get-Command node.exe -ErrorAction Stop).Source }
        & $node '.\node_modules\@playwright\test\cli.js' test
    }
    $testExit = $LASTEXITCODE
    Pop-Location
    exit $testExit
} finally {
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id -Force; $server.WaitForExit() }
    if ((Get-Location).Path -ne $repo) { Pop-Location }
    if (($ManualBook -or $env:E2E_KEEP_RUNTIME -ne '1') -and (Test-Path -LiteralPath $resolvedRuntime)) { Remove-Item -LiteralPath $resolvedRuntime -Recurse -Force }
}
