<?php

declare(strict_types=1);

namespace App\Services\Applicant;

use App\Models\Applicant;
use App\Models\ApplicantGuardian;

class FamilyContactService
{
    /** @return array<string, string> */
    public function errors(Applicant $applicant, bool $required): array
    {
        $family = ['ayah' => $applicant->father, 'ibu' => $applicant->mother, 'wali' => $applicant->guardian];
        $errors = [];
        $responsibility = $applicant->responsibility;
        if ($responsibility === null) {
            if ($required) {
                $errors['responsibility'] = 'Penanggung jawab wajib dipilih.';
            }
        } else {
            $members = match ($responsibility) {
                'ayah_dan_ibu' => ['ayah', 'ibu'],
                'ayah', 'ibu', 'wali' => [$responsibility],
                default => [],
            };
            if ($members === [] || collect($members)->contains(fn (string $member): bool => ! isset($family[$member]))) {
                $errors['responsibility'] = 'Penanggung jawab harus berasal dari data keluarga sendiri.';
            }
        }

        foreach (['primary_contact', 'alternative_contact'] as $field) {
            $selected = $applicant->{$field};
            if ($selected === null) {
                if ($required && $field === 'primary_contact') {
                    $errors[$field] = 'Kontak utama wajib dipilih.';
                }

                continue;
            }
            $member = $family[$selected] ?? null;
            if (! $this->eligible($member)) {
                $errors[$field] = 'Pilih anggota keluarga sendiri yang masih hidup dan memiliki nomor HP.';
            }
        }

        if ($applicant->alternative_contact !== null && $applicant->alternative_contact === $applicant->primary_contact) {
            $errors['alternative_contact'] = 'Kontak alternatif harus berbeda dari kontak utama.';
        }

        return $errors;
    }

    private function eligible(?ApplicantGuardian $member): bool
    {
        return $member !== null && $member->is_alive
            && ($member->status_label === null || $member->status_label === 'Masih Hidup')
            && filled(trim((string) $member->phone));
    }
}
