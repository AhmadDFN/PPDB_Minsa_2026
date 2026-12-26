<?php

declare(strict_types=1);

namespace App\Services\Configuration;

use App\Enums\AccountStatus;
use App\Models\AcademicYearConfigRevision;
use App\Models\AcademicYearConfiguration;
use App\Models\AnnualConfigPublication;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class AnnualPublicationService
{
    public function __construct(
        private readonly AdminConfigurationAuditService $audit,
        private readonly AnnualConfigurationService $configuration,
    ) {}

    /**
     * Stage a publication candidate only. No public route or admission consumer
     * may use this until the remaining operational checklist is implemented.
     * All date-times represent Asia/Jakarta local wall time.
     */
    public function stage(User $actor, int $revisionId, int $expectedVersion, bool $reviewed,
        string $prestasiStart, string $prestasiEnd, string $umumStart, string $umumEnd): AnnualConfigPublication
    {
        $this->authorize($actor);
        if (! $reviewed) {
            throw new InvalidArgumentException('Konfirmasi peninjauan konfigurasi dan tanggal wajib diisi.');
        }
        $windows = [
            'prestasi_start' => $prestasiStart,
            'prestasi_end' => $prestasiEnd,
            'umum_start' => $umumStart,
            'umum_end' => $umumEnd,
        ];
        foreach ($windows as $date) {
            $this->validateDateTime($date);
        }
        if ($prestasiStart >= $prestasiEnd || $prestasiEnd > $umumStart || $umumStart >= $umumEnd) {
            throw new InvalidArgumentException('Jadwal Jalur Undangan harus mendahului Umum, dengan waktu mulai sebelum selesai.');
        }

        return DB::transaction(function () use ($actor, $revisionId, $expectedVersion, $windows): AnnualConfigPublication {
            $slot = DB::table('annual_publication_slots')->where('slot', 'public')->lockForUpdate()->first();
            if (! $slot) {
                throw new LogicException('Slot konfigurasi publik belum tersedia.');
            }
            if ((int) $slot->version !== $expectedVersion) {
                throw new InvalidArgumentException('Kandidat publikasi sudah berubah. Buka ulang konfigurasi.');
            }

            $revision = AcademicYearConfigRevision::query()->findOrFail($revisionId);
            $draft = AcademicYearConfiguration::query()->lockForUpdate()->findOrFail($revision->academic_year_configuration_id);
            if ($revision->version !== $draft->version) {
                throw new InvalidArgumentException('Bekukan revisi draft terbaru sebelum menyiapkan publikasi.');
            }

            $this->configuration->assertPublishableOptions($revision->options);

            if ($slot->publication_id !== null) {
                $previous = AnnualConfigPublication::query()->findOrFail($slot->publication_id);
                if ((int) $previous->academic_year_config_revision_id === $revisionId
                    && $previous->only(array_keys($windows)) === $windows) {
                    return $previous;
                }
            }

            $publication = AnnualConfigPublication::query()->create(['academic_year_config_revision_id' => $revisionId] + $windows);
            DB::table('annual_publication_slots')->where('slot', 'public')->update([
                'publication_id' => $publication->id,
                'version' => $expectedVersion + 1,
            ]);
            $this->audit->record('annual_config_publication', $publication->id, 'publication_candidate_staged', $actor,
                ['publication_id' => $slot->publication_id, 'version' => $expectedVersion],
                ['publication_id' => $publication->id, 'revision_id' => $revisionId, 'version' => $expectedVersion + 1]);

            return $publication;
        }, 3);
    }

    /**
     * Internal allowlisted projection; no public access or fallback to drafts.
     */
    public function currentCandidate(): ?array
    {
        $row = DB::table('annual_publication_slots as slot')
            ->join('annual_config_publications as publication', 'publication.id', '=', 'slot.publication_id')
            ->join('academic_year_config_revisions as revision', 'revision.id', '=', 'publication.academic_year_config_revision_id')
            ->join('academic_year_configurations as year', 'year.id', '=', 'revision.academic_year_configuration_id')
            ->where('slot.slot', 'public')
            ->first(['year.academic_year', 'revision.institution_name', 'revision.institution_abbreviation',
                'revision.age_reference_date', 'publication.umum_start', 'publication.umum_end']);

        return $row ? (array) $row : null;
    }

    /**
     * Advisory internal checklist for an explicitly selected sealed revision.
     * Stage retains its own locked validation; no route, consumer, or activation is wired.
     */
    public function inspectReadiness(User $actor, int $revisionId): array
    {
        $this->authorize($actor);
        $revision = AcademicYearConfigRevision::query()->findOrFail($revisionId);
        $draft = AcademicYearConfiguration::query()->findOrFail($revision->academic_year_configuration_id);
        try {
            $this->configuration->assertPublishableOptions($revision->options);
            $validOptions = true;
        } catch (InvalidArgumentException) {
            $validOptions = false;
        }

        $checks = [
            'sealed_revision_current' => $revision->version === $draft->version,
            'option_integrity' => $validOptions,
            'reviewed_windows_staged' => DB::table('annual_publication_slots as slot')
                ->join('annual_config_publications as publication', 'publication.id', '=', 'slot.publication_id')
                ->where('slot.slot', 'public')
                ->where('publication.academic_year_config_revision_id', $revisionId)
                ->exists(),
            // These capabilities do not yet have approved, revision-bound operational evidence.
            'branding_assets' => false,
            'noncore_field_configuration' => false,
            'program_document_readiness' => false,
            'pathway_authorization_and_binding' => false,
        ];

        return [
            'revision_id' => $revisionId,
            'checks' => $checks,
            'candidate_ready' => $checks['sealed_revision_current'] && $checks['option_integrity'] && $checks['reviewed_windows_staged'],
            'activation_ready' => ! in_array(false, $checks, true),
            'blockers' => array_keys(array_filter($checks, fn (bool $passed): bool => ! $passed)),
        ];
    }

    private function authorize(User $actor): void
    {
        $current = $actor->fresh();
        if (! $current || ! $current->isAdmin() || $current->account_status !== AccountStatus::ACTIVE
            || $current->getRoleNames()->all() !== ['superadmin']) {
            throw new AuthorizationException;
        }
    }

    private function validateDateTime(string $value): void
    {
        if (! preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2}) ([0-9]{2}):([0-9]{2}):([0-9]{2})\z/', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || (int) $parts[4] > 23 || (int) $parts[5] > 59 || (int) $parts[6] > 59) {
            throw new InvalidArgumentException('Tanggal dan waktu jadwal tidak valid.');
        }
    }
}
