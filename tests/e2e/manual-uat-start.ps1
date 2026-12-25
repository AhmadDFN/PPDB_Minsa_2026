$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$runtime = Join-Path $env:LOCALAPPDATA 'PPDBM-Manual-UAT'
$port = 8771
$db = Join-Path $runtime 'uat.sqlite'
$storage = Join-Path $runtime 'storage'
$state = Join-Path $runtime 'runtime.json'
$credentialFile = Join-Path $runtime 'credentials.txt'

if (Test-Path $state) { throw "Runtime sudah aktif. Jalankan manual-uat-stop.ps1 dahulu." }
$listener = Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue
if ($listener) { throw "Port $port sudah digunakan." }
if (-not (Test-Path (Join-Path $repo 'vendor/autoload.php'))) { throw 'vendor/autoload.php tidak tersedia.' }

New-Item -ItemType Directory -Force -Path $runtime, (Join-Path $storage 'app/private'), (Join-Path $storage 'framework/cache'), (Join-Path $storage 'framework/sessions'), (Join-Path $storage 'framework/views'), (Join-Path $storage 'logs') | Out-Null
New-Item -ItemType File -Force -Path $db | Out-Null

$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
function New-Hex([int]$length) { $b = New-Object byte[] $length; $rng.GetBytes($b); [BitConverter]::ToString($b).Replace('-', '') }
$staffPassword = New-Hex 18
$applicantPassword = New-Hex 18
$keyBytes = New-Object byte[] 32; $rng.GetBytes($keyBytes)

$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String($keyBytes)
$env:NIK_HMAC_KEY = New-Hex 32
$env:OTP_HMAC_KEY = New-Hex 32
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $db
$env:LARAVEL_STORAGE_PATH = $storage
$env:APP_URL = "http://127.0.0.1:$port"
$env:SESSION_DRIVER = 'file'
$env:CACHE_STORE = 'file'
$env:QUEUE_CONNECTION = 'database'
$env:MAIL_MAILER = 'array'
$env:OTP_DRIVER = '"null"'
$env:FONNTE_TOKEN = ''
$env:SUPERADMIN_PASSWORD = $staffPassword
$env:DEFAULT_ADMIN_PASSWORD = $staffPassword
$env:LIVETEST_APPLICANT_PASSWORD = $applicantPassword

$server = $null
Push-Location $repo
try {
    php -d auto_prepend_file=tests/e2e/manual-uat-env.php artisan migrate --force --no-interaction --quiet
    if ($LASTEXITCODE -ne 0) { throw 'Migrasi gagal.' }
    php -d auto_prepend_file=tests/e2e/manual-uat-env.php artisan db:seed --force --no-interaction --quiet
    if ($LASTEXITCODE -ne 0) { throw 'DatabaseSeeder gagal.' }
    php -d auto_prepend_file=tests/e2e/manual-uat-env.php artisan db:seed --class=LiveTestSeeder --force --no-interaction --quiet
    if ($LASTEXITCODE -ne 0) { throw 'LiveTestSeeder gagal.' }

    $dbResolved = (Resolve-Path $db).Path
    $storageResolved = (Resolve-Path $storage).Path
    $probe = php -d auto_prepend_file=tests/e2e/manual-uat-env.php artisan tinker --execute="echo json_encode(['env'=>app()->environment(),'db'=>str_replace('\\','/',realpath(config('database.connections.sqlite.database'))),'storage'=>str_replace('\\','/',realpath(storage_path())),'queue'=>config('queue.default'),'otp'=>config('ppdb.otp.delivery_driver'),'fonnte'=>config('services.fonnte.token')]);"
    if ($LASTEXITCODE -ne 0) { throw 'Probe isolasi tinker gagal.' }
    $proof = $probe | ConvertFrom-Json
    $dbFwd = $dbResolved -replace '\\', '/'
    $storageFwd = $storageResolved -replace '\\', '/'
    if ($proof.env -ne 'testing' -or $proof.db -ne $dbFwd -or $proof.storage -ne $storageFwd -or $proof.queue -ne 'database' -or $proof.otp -ne 'null' -or $proof.fonnte) {
        throw "Probe isolasi gagal: env=$($proof.env) db=$($proof.db) storage=$($proof.storage) queue=$($proof.queue) otp=$($proof.otp) fonnte=$($proof.fonnte)"
    }

    $server = Start-Process -FilePath 'php' -ArgumentList @('-d','auto_prepend_file=tests/e2e/manual-uat-env.php','-d','variables_order=EGPCS','-S',"127.0.0.1:$port",'-t','public','tests/e2e/router.php') -WorkingDirectory $repo -WindowStyle Hidden -RedirectStandardOutput (Join-Path $runtime 'server.out.log') -RedirectStandardError (Join-Path $runtime 'server.err.log') -PassThru
    $ready = $false
    for ($i = 0; $i -lt 20; $i++) {
        Start-Sleep -Milliseconds 500
        try { $ready = (Invoke-WebRequest -Uri $env:APP_URL -UseBasicParsing -TimeoutSec 2).StatusCode -eq 200 } catch {}
        if ($ready) { break }
    }
    if (-not $ready) { throw 'Server lokal tidak siap.' }

    $httpProbe = (Invoke-WebRequest -Uri "$($env:APP_URL)/__e2e_storage_probe" -UseBasicParsing -TimeoutSec 3).Content
    if ($httpProbe -notmatch 'env=testing' -or $httpProbe -notmatch 'variable=1') {
        throw "HTTP probe tidak terisolasi: $httpProbe"
    }

    @{ pid = $server.Id; port = $port; db = $dbResolved; storage = $storageResolved; url = $env:APP_URL } | ConvertTo-Json | Set-Content -Encoding ASCII $state

    $ts = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    $credLines = @(
        "=== Manual UAT Credentials (LOCAL ONLY) ===",
        "Dibuat: $ts",
        "",
        "Staff password (superadmin/admin/pewawancara): $staffPassword",
        "Applicant password: $applicantPassword",
        "",
        "--- Superadmin ---",
        "URL: http://127.0.0.1:$port/admin/login",
        "Email: admin@minsatama.sch.id",
        "Password: $staffPassword",
        "",
        "--- Admin PPDB ---",
        "URL: http://127.0.0.1:$port/admin/login",
        "Email: admin1@minsatama.sch.id (juga admin2, admin3)",
        "Password: $staffPassword",
        "",
        "--- Pewawancara Tahap 1 (BTQ) ---",
        "URL: http://127.0.0.1:$port/admin/login",
        "Email: penguji1a@minsatama.sch.id (juga 1b, 1c)",
        "Password: $staffPassword",
        "",
        "--- Pewawancara Tahap 2 (Calistung) ---",
        "URL: http://127.0.0.1:$port/admin/login",
        "Email: penguji2a@minsatama.sch.id (juga 2b, 2c)",
        "Password: $staffPassword",
        "",
        "--- Pewawancara Tahap 3 (Unggulan) ---",
        "URL: http://127.0.0.1:$port/admin/login",
        "Email: penguji3a@minsatama.sch.id (juga 3b, 3c)",
        "Password: $staffPassword",
        "",
        "--- Pendaftar (sudah aktif, login via NIK) ---",
        "URL: http://127.0.0.1:$port/login",
        "NIK 3577022003990001 - Budi Santoso (DRAFT) - Password: $applicantPassword",
        "NIK 3577022003990002 - Siti Rahmawati (SUBMITTED) - Password: $applicantPassword",
        "NIK 3577022003990003 - Ahmad Dany Pratama (VERIFIED, no.270001) - Password: $applicantPassword"
    )
    $credLines -join "`r`n" | Set-Content -Encoding UTF8 $credentialFile
    $acl = Get-Acl $credentialFile
    $acl.SetAccessRuleProtection($true, $false)
    $acl.SetAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($env:USERNAME, 'FullControl', 'Allow')))
    Set-Acl $credentialFile $acl

    Write-Host "Manual UAT siap: $env:APP_URL"
    Write-Host "Credentials: $credentialFile (ACL user-only)"
    Write-Host "Isolasi: env=$($proof.env) DB=$dbFwd storage=$storageFwd OTP=$($proof.otp) Fonnte=empty queue=$($proof.queue) HTTPprobe=$httpProbe"
} catch {
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue }
    if (Test-Path $runtime) { Remove-Item -LiteralPath $runtime -Recurse -Force -ErrorAction SilentlyContinue }
    throw
} finally {
    Pop-Location
}
