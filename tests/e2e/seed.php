<?php

declare(strict_types=1);

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\RegistrationStatus;
use App\Models\Applicant;
use App\Models\DocumentRequirement;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use Database\Seeders\AdmissionPeriodSeeder;
use Database\Seeders\LiveTestSeeder;
use Database\Seeders\ProgramSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || config('database.default') !== 'sqlite') {
    throw new RuntimeException('E2E seeder hanya boleh berjalan pada SQLite testing.');
}

(new RoleAndPermissionSeeder)->run();
(new ProgramSeeder)->run();
(new AdmissionPeriodSeeder)->run();
(new LiveTestSeeder)->run();
foreach ([
    ['code' => '35', 'parent_code' => null, 'level' => 1, 'name' => 'Jawa Timur'],
    ['code' => '3577', 'parent_code' => '35', 'level' => 2, 'name' => 'Kota Madiun'],
    ['code' => '357701', 'parent_code' => '3577', 'level' => 3, 'name' => 'Kartoharjo'],
    ['code' => '3577010001', 'parent_code' => '357701', 'level' => 4, 'name' => 'Kartoharjo'],
] as $region) {
    DB::table('administrative_regions')->updateOrInsert(['code' => $region['code']], $region);
}

$password = (string) getenv('E2E_PASSWORD');
$fixturePath = (string) getenv('E2E_FIXTURE_PATH');
if ($password === '' || $fixturePath === '') {
    throw new RuntimeException('Kredensial dan lokasi fixture E2E wajib disediakan.');
}

$applicant = User::query()->where('name', 'Siti Rahmawati')->firstOrFail();
$other = User::query()->where('name', 'Ahmad Dany Pratama')->firstOrFail();
$applicant->update(['password' => $password, 'must_change_password' => false]);
Registration::query()->where('applicant_id', $applicant->applicant->id)->update([
    'status' => RegistrationStatus::DRAFT,
    'submitted_at' => null,
]);
Registration::query()->where('applicant_id', $other->applicant->id)->update([
    'registration_number' => null,
    'queue_sequence' => null,
    'verified_at' => null,
    'verified_by' => null,
]);
$otherRegistration = $other->applicant->registrations()->firstOrFail();
$requirement = DocumentRequirement::query()->where('admission_period_id', $otherRegistration->admission_period_id)->firstOrFail();
$foreignContent = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
$foreignPath = 'ppdb/documents/e2e-foreign.pdf';
Storage::disk('ppdb_private')->put($foreignPath, $foreignContent);
$foreignDocument = RegistrationDocument::create([
    'registration_id' => $otherRegistration->id,
    'document_requirement_id' => $requirement->id,
    'file_path' => $foreignPath,
    'original_name' => 'berkas-uji.pdf',
    'mime_type' => 'application/pdf',
    'file_size_bytes' => strlen($foreignContent),
    'file_hash' => hash('sha256', $foreignContent),
    'uploaded_at' => now(),
]);

$staff = [];
foreach (['admin_ppdb', 'superadmin'] as $role) {
    $email = $role.'-e2e@example.test';
    $user = User::create([
        'name' => 'E2E '.strtoupper($role),
        'email' => $email,
        'account_type' => AccountType::ADMIN,
        'account_status' => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
        'password' => $password,
        'must_change_password' => false,
    ]);
    $user->assignRole($role);
    $staff[$role] = $email;
}

// Pending applicant for PTSP activation E2E
$pendingUser = User::factory()->pendingActivation()->create([
    'name' => 'E2E Pending Wali',
    'phone' => '081234560003',
    'password' => $password,
    'must_change_password' => false,
]);
$pendingApplicant = Applicant::factory()->create([
    'user_id' => $pendingUser->id,
    'birth_date' => '2019-03-15',
]);

file_put_contents($fixturePath, json_encode([
    'applicant_nik' => $applicant->getDecryptedNik(),
    'applicant_name' => $applicant->name,
    'registration_id' => $applicant->applicant->registrations()->firstOrFail()->id,
    'other_registration_id' => $other->applicant->registrations()->firstOrFail()->id,
    'other_document_id' => $foreignDocument->id,
    'admin_email' => $staff['admin_ppdb'],
    'superadmin_email' => $staff['superadmin'],
    'password' => $password,
    'pending_applicant_id' => $pendingApplicant->id,
    'pending_applicant_nik' => $pendingUser->getDecryptedNik(),
], JSON_THROW_ON_ERROR), LOCK_EX);

echo "Fixture E2E pada SQLite testing siap.\n";
