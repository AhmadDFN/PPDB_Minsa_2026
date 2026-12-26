<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Models\AdmissionPeriod;
use App\Models\Registration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class PathwayFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_window_is_separate_from_private_early_window_and_fail_closed(): void
    {
        $period = AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->addDays(2),
            'end_date' => now()->addDays(5),
        ]);
        $this->assertFalse($period->isOpenForPathway('umum'));
        $this->assertFalse($period->isOpenForPathway('prestasi'));
        $period->forceFill(['prestasi_start_date' => now()->subDay(), 'prestasi_end_date' => now()->addDay()])->save();
        $this->assertTrue($period->fresh()->isOpenForPathway('prestasi'));
        $this->assertFalse($period->isOpen());
        $this->assertFalse($period->isOpenForPathway('forged'));
        $period->forceFill(['prestasi_end_date' => now()->addDays(3)])->save();
        $this->assertTrue($period->fresh()->isOpenForPathway('prestasi'));
        $period->forceFill(['start_date' => now()->subHour()])->save();
        $this->assertTrue($period->fresh()->isOpenForPathway('prestasi'));
        $this->assertTrue($period->fresh()->isOpenForPathway('umum'));
        $period->forceFill(['prestasi_end_date' => now()->subDays(2)])->save();
        $this->assertFalse($period->fresh()->isOpenForPathway('prestasi'));
    }

    public function test_pathway_defaults_to_public_and_cannot_be_changed_after_creation(): void
    {
        $registration = Registration::factory()->create();
        $this->assertSame('umum', $registration->fresh()->pathway);
        $registration->refresh()->forceFill(['pathway' => 'prestasi']);
        $this->expectException(LogicException::class);
        $registration->save();
    }
}
