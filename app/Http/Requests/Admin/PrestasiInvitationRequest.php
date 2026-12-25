<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\AdmissionPeriod;
use App\Services\Authentication\PrestasiInvitationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PrestasiInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route-level role:superadmin is the primary gate; defense in depth
        // mirrors the annual configuration editor (exact single role).
        $user = $this->user();

        return $user !== null
            && $user->getRoleNames()->all() === ['superadmin'];
    }

    public function rules(): array
    {
        return [
            'admission_period_id' => ['required', 'integer', 'exists:admission_periods,id'],
            'issuer_source' => ['required', 'string', 'in:tk_ra_paud_asal,min_1_kota_madiun'],
            'issuer_name' => ['required', 'string', 'max:160'],
            'count' => ['required', 'integer', 'min:1', 'max:100'],
            'expires_at' => ['required', 'date', 'after:now'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('admission_period_id') || $validator->errors()->has('expires_at')) {
                return;
            }
            $periodId = $this->integer('admission_period_id');

            if ($periodId <= 0) {
                return;
            }

            /** @var AdmissionPeriod|null $period */
            $period = AdmissionPeriod::query()->find($periodId);

            if ($period === null) {
                return; // exists rule already reports this.
            }

            if (! app(PrestasiInvitationService::class)->canIssueForPeriod($period)) {
                $validator->errors()->add('admission_period_id', 'Periode harus aktif dan jadwal Jalur Undangan sudah diatur sebelum membuat undangan.');

                return;
            }

            $expiresAt = $this->date('expires_at');
            $prestasiEnd = $period->prestasi_end_date;

            if ($expiresAt !== null && ($expiresAt->gt($prestasiEnd) || $expiresAt->lte($period->prestasi_start_date))) {
                $validator->errors()->add('expires_at', 'Masa berlaku undangan harus berada di dalam jadwal Jalur Undangan.');
            }
        });
    }
}
