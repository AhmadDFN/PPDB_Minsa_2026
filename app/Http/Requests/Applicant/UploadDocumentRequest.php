<?php

declare(strict_types=1);

namespace App\Http\Requests\Applicant;

use App\Services\Document\DocumentUploadService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isApplicant();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $globalLimit = DocumentUploadService::effectiveGlobalLimitKb();

        return [
            'file' => [
                'required',
                'file',
                'max:'.$globalLimit,
                'mimetypes:application/pdf,image/jpeg,image/png',
                'extensions:pdf,jpg,jpeg,png',
            ],
            'reason' => ['nullable', 'string', 'max:255'],
            'recommendation_source' => ['nullable', 'string', 'in:tk_ra_paud_asal,min_1_kota_madiun'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Berkas dokumen wajib dipilih.',
            'file.file' => 'Berkas yang dipilih tidak valid.',
            'file.max' => 'Ukuran berkas tidak boleh lebih dari '.DocumentUploadService::effectiveGlobalLimitKb().' KB.',
            'file.mimetypes' => 'Isi berkas harus berupa PDF, JPG, JPEG, atau PNG yang valid.',
            'file.extensions' => 'Ekstensi berkas harus PDF, JPG, JPEG, atau PNG.',
            'reason.max' => 'Alasan penggantian maksimal 255 karakter.',
            'recommendation_source.in' => 'Sumber surat rekomendasi tidak valid.',
        ];
    }
}
