<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Models\Applicant;
use App\Models\ApplicantGuardian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdentitySerializationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_identity_attributes_are_not_in_serialized_family(): void
    {
        $applicant = Applicant::factory()->create();
        ApplicantGuardian::factory()->father()->create(['applicant_id' => $applicant->id]);
        ApplicantGuardian::factory()->mother()->create(['applicant_id' => $applicant->id]);
        ApplicantGuardian::factory()->guardian()->create(['applicant_id' => $applicant->id]);

        $applicant = $applicant->fresh(['user', 'father', 'mother', 'guardian']);
        $payload = $applicant->toArray();

        foreach (['family_card_number_encrypted', 'social_assistance_number_encrypted', 'social_assistance_number', 'family_card_number'] as $key) {
            $this->assertFalse(array_key_exists($key, $payload), 'Private applicant attribute serialized: '.$key);
        }

        foreach (['father', 'mother', 'guardian'] as $relation) {
            $this->assertTrue(isset($payload[$relation]));
            foreach (['nik', 'nik_encrypted', 'nik_lookup_hash'] as $key) {
                $this->assertFalse(array_key_exists($key, $payload[$relation]), 'Private family attribute serialized: '.$key);
            }
        }

        // Explicit server-side accessors remain available to authorized form/PDF code.
        $this->assertNotNull($applicant->family_card_number);
        $this->assertNotNull($applicant->father->nik);
        $this->assertNotNull($applicant->mother->nik);
        $this->assertNotNull($applicant->guardian->nik);
    }
}
