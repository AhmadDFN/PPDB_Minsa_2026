<?php

declare(strict_types=1);

namespace App\Services\Configuration;

use App\Enums\AccountStatus;
use App\Models\AcademicYearConfigRevision;
use App\Models\AcademicYearConfiguration;
use App\Models\MasterOption;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Support\MasterOptionRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AnnualConfigurationService
{
    public function __construct(
        private readonly MasterOptionRegistry $registry,
        private readonly AdminConfigurationAuditService $audit,
    ) {}

    public function create(User $actor, string $year, string $name, string $abbreviation): AcademicYearConfiguration
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $year, $name, $abbreviation): AcademicYearConfiguration {
            $reference = $this->defaultReference($year);
            $options = MasterOption::query()->orderBy('group_key')->orderBy('sort_order')->orderBy('code')
                ->get(['group_key', 'code', 'label', 'sort_order', 'is_active', 'requires_other_text'])
                ->map(fn (MasterOption $row): array => $row->only(['group_key', 'code', 'label', 'sort_order', 'is_active', 'requires_other_text']))
                ->all();

            return $this->newDraft($actor, $year, $name, $abbreviation, $reference, $options);
        });
    }

    public function cloneRevision(User $actor, int $revisionId, string $year): AcademicYearConfiguration
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $revisionId, $year): AcademicYearConfiguration {
            $source = AcademicYearConfigRevision::query()->findOrFail($revisionId);

            return $this->newDraft($actor, $year, $source->institution_name, $source->institution_abbreviation,
                $this->defaultReference($year), $source->options, $source->id);
        });
    }

    public function editDetails(User $actor, int $id, int $version, string $name, string $abbreviation, string $reference): AcademicYearConfiguration
    {
        $this->authorize($actor);
        $details = $this->details($name, $abbreviation, $reference);

        return DB::transaction(function () use ($actor, $id, $version, $details): AcademicYearConfiguration {
            $draft = $this->lockedDraft($id, $version);
            $before = $this->currentDetails($draft);
            if ($before === $details) {
                return $draft;
            }
            $draft->update($details + ['version' => $version + 1]);
            $this->audit->record('academic_year_configuration', $id, 'draft_details_updated', $actor,
                $before + ['version' => $version], $details + ['version' => $draft->version]);

            return $draft;
        });
    }

    public function editOption(User $actor, int $id, int $version, string $group, string $code, string $label, int $order, bool $active): AcademicYearConfiguration
    {
        $this->authorize($actor);
        $label = $this->text($label, 160);
        if ($order < 1 || $order > 65535) {
            throw new InvalidArgumentException('Urutan pilihan tidak valid.');
        }

        return DB::transaction(function () use ($actor, $id, $version, $group, $code, $label, $order, $active): AcademicYearConfiguration {
            $draft = $this->lockedDraft($id, $version);
            $options = $draft->options;
            foreach ($options as $index => $option) {
                if ($option['group_key'] !== $group || $option['code'] !== $code) {
                    continue;
                }
                // Numeric values and semantic buckets must not acquire a new meaning through a label edit.
                if (in_array($group, ['jumlah_saudara', 'anak_ke', 'penghasilan', 'waktu_tempuh'], true) && $option['label'] !== $label) {
                    throw new InvalidArgumentException('Label pilihan numerik atau rentang tidak dapat diubah.');
                }
                $next = array_replace($option, ['label' => $label, 'sort_order' => $order, 'is_active' => $active]);
                if ($next === $option) {
                    return $draft;
                }
                $options[$index] = $next;
                $this->validateOptions($options);
                $draft->update(['options' => $options, 'version' => $version + 1]);
                $this->audit->record('academic_year_configuration', $id, 'draft_option_updated', $actor,
                    $option + ['version' => $version], $next + ['version' => $draft->version]);

                return $draft;
            }

            throw new InvalidArgumentException('Pilihan tidak tersedia untuk konfigurasi ini.');
        });
    }

    /**
     * Freeze a reviewed draft version as internal history. This is not public publication.
     */
    public function seal(User $actor, int $id, int $version): AcademicYearConfigRevision
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $id, $version): AcademicYearConfigRevision {
            $draft = $this->lockedDraft($id, $version);
            $this->validateOptions($draft->options);
            $revision = AcademicYearConfigRevision::query()->firstOrCreate(
                ['academic_year_configuration_id' => $id, 'version' => $version],
                $this->currentDetails($draft) + ['options' => $draft->options],
            );
            if ($revision->wasRecentlyCreated) {
                $this->audit->record('academic_year_configuration', $id, 'draft_revision_sealed', $actor, null,
                    ['version' => $version, 'revision_id' => $revision->id]);
            }

            return $revision;
        });
    }

    private function authorize(User $actor): void
    {
        $current = $actor->fresh();
        if (! $current || ! $current->isAdmin() || $current->account_status !== AccountStatus::ACTIVE
            || $current->getRoleNames()->all() !== ['superadmin']) {
            throw new AuthorizationException;
        }
    }

    private function lockedDraft(int $id, int $version): AcademicYearConfiguration
    {
        $draft = AcademicYearConfiguration::query()->lockForUpdate()->findOrFail($id);
        if ($draft->version !== $version) {
            throw new InvalidArgumentException('Konfigurasi sudah berubah. Buka ulang draft sebelum menyimpan.');
        }

        return $draft;
    }

    private function newDraft(User $actor, string $year, string $name, string $abbreviation, string $reference, array $options, ?int $source = null): AcademicYearConfiguration
    {
        $details = $this->details($name, $abbreviation, $reference);
        $this->validateOptions($options);
        $draft = AcademicYearConfiguration::query()->firstOrCreate(['academic_year' => $year],
            $details + ['version' => 1, 'options' => $options]);
        if (! $draft->wasRecentlyCreated) {
            throw new InvalidArgumentException('Tahun ajaran sudah memiliki konfigurasi.');
        }
        $this->audit->record('academic_year_configuration', $draft->id, $source === null ? 'draft_created' : 'draft_cloned', $actor, null,
            ['academic_year' => $year, 'version' => 1, 'source_revision_id' => $source]);

        return $draft;
    }

    private function defaultReference(string $year): string
    {
        if (! preg_match('/\A([1-9][0-9]{3})\/([1-9][0-9]{3})\z/', $year, $parts) || (int) $parts[2] !== (int) $parts[1] + 1) {
            throw new InvalidArgumentException('Tahun ajaran harus terdiri dari dua tahun berurutan.');
        }

        return $parts[1].'-07-01';
    }

    private function details(string $name, string $abbreviation, string $reference): array
    {
        if (! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $reference, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || (int) $parts[1] < 1000) {
            throw new InvalidArgumentException('Tanggal acuan usia tidak valid.');
        }

        return [
            'institution_name' => $this->text($name, 160),
            'institution_abbreviation' => $this->text($abbreviation, 40),
            'age_reference_date' => $reference,
        ];
    }

    private function currentDetails(AcademicYearConfiguration $draft): array
    {
        return [
            'institution_name' => $draft->institution_name,
            'institution_abbreviation' => $draft->institution_abbreviation,
            'age_reference_date' => $draft->age_reference_date->toDateString(),
        ];
    }

    private function text(string $value, int $max): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max || preg_match('/[<>\x00-\x1f\x7f]/u', $value) !== 0) {
            throw new InvalidArgumentException('Teks konfigurasi tidak valid.');
        }

        return $value;
    }

    /** Validate the complete sealed option snapshot before preparing a publication. */
    public function assertPublishableOptions(mixed $options): void
    {
        if (! is_array($options)) {
            throw new InvalidArgumentException('Definisi pilihan konfigurasi tidak valid.');
        }
        $this->validateOptions($options);

        foreach (collect($options)->groupBy('group_key') as $groupOptions) {
            if (! $groupOptions->contains(fn (array $option): bool => $option['is_active'] === true)) {
                throw new InvalidArgumentException('Setiap grup pilihan harus memiliki pilihan aktif.');
            }
        }
    }

    private function validateOptions(array $options): void
    {
        $groups = array_filter($this->registry->load(), fn (array $group): bool => $group['configurable']);
        $expected = [];
        foreach ($groups as $group => $definition) {
            foreach ($definition['options'] as $option) {
                $expected[$group.'|'.$option['code']] = true;
            }
        }

        $seen = [];
        foreach ($options as $option) {
            if (! is_array($option) || count($option) !== 6 || ! is_string($option['group_key'] ?? null)
                || ! isset($groups[$option['group_key']]) || ! is_string($option['code'] ?? null)
                || ! preg_match('/\A[a-z0-9_]{1,64}\z/', $option['code'])
                || ! is_string($option['label'] ?? null) || ! is_int($option['sort_order'] ?? null)
                || $option['sort_order'] < 1 || $option['sort_order'] > 65535 || ! is_bool($option['is_active'] ?? null)
                || ($option['requires_other_text'] ?? null) !== ($option['code'] === 'other')) {
                throw new InvalidArgumentException('Definisi pilihan konfigurasi tidak valid.');
            }
            $this->text($option['label'], 160);
            $key = $option['group_key'].'|'.$option['code'];
            if (isset($seen[$key])) {
                throw new InvalidArgumentException('Kode pilihan ganda.');
            }
            $seen[$key] = true;
        }

        if (array_diff_key($expected, $seen) !== []) {
            throw new InvalidArgumentException('Katalog pilihan default belum lengkap.');
        }
    }
}
