<?php

declare(strict_types=1);

namespace App\Actions\Applicant;

use App\Models\AdministrativeRegion;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Services\Registration\RegistrationEditService;
use Illuminate\Validation\ValidationException;

class SaveApplicantAddressAction
{
    /**
     * Save or update applicant residential address.
     *
     * Coordinate contract: a pin is a complete validated pair; an omitted or
     * blank pair preserves any stored pin (and its server distance); whenever a
     * pin exists (stored or new) the distance is server-computed Haversine and
     * any client-sent distance is ignored. Legacy records without a pin keep
     * their manual distance unchanged. The administrative address is only
     * changed by explicit submitted fields.
     *
     * @param  array{
     *     address_line: string,
     *     rt?: ?string,
     *     rw?: ?string,
     *     kelurahan: string,
     *     kecamatan: string,
     *     city: string,
     *     province: string,
     *     postal_code?: ?string,
     *     latitude?: mixed,
     *     longitude?: mixed,
     *     distance_to_school_km?: ?float
     * }  $data
     */
    public function execute(Applicant $applicant, array $data): ApplicantAddress
    {
        $stored = ApplicantAddress::query()->where('applicant_id', $applicant->id)->first();

        $latitude = $this->coordinate($data['latitude'] ?? null);
        $longitude = $this->coordinate($data['longitude'] ?? null);

        if (($latitude === null) !== ($longitude === null)) {
            // Defensive: request validation should already reject a partial pair.
            throw ValidationException::withMessages([
                'latitude' => 'Titik lokasi harus lengkap: lintang dan bujur diisi bersama.',
            ]);
        }

        if ($latitude !== null && $longitude !== null) {
            // New/updated pin: persist the pair and compute the distance server-side.
            $distance = $this->distanceToCampusOne($latitude, $longitude);
        } elseif ($stored !== null && $stored->latitude !== null && $stored->longitude !== null) {
            // Omitted/blank pair: keep the stored pin and its server distance;
            // a forged client distance can never overwrite it.
            $latitude = (float) $stored->latitude;
            $longitude = (float) $stored->longitude;
            $distance = $this->distanceToCampusOne($latitude, $longitude);
        } else {
            // Keep historical distance unchanged; new marked registrations require a pin.
            $latitude = null;
            $longitude = null;
            $registration = app(RegistrationEditService::class)->registrationForApplicant($applicant);
            if ($stored?->distance_to_school_km !== null) {
                $distance = (float) $stored->distance_to_school_km;
            } elseif ($registration?->family_contact_required) {
                throw ValidationException::withMessages(['latitude' => 'Pilih lokasi atau masukkan pasangan koordinat.']);
            } else {
                // Legacy flows without a marked registration remain compatible.
                $distance = isset($data['distance_to_school_km']) ? (float) $data['distance_to_school_km'] : null;
            }
        }

        $regionNames = AdministrativeRegion::query()
            ->whereIn('code', array_filter([
                $data['province_code'] ?? null,
                $data['city_code'] ?? null,
                $data['district_code'] ?? null,
                $data['village_code'] ?? null,
            ]))
            ->pluck('name', 'code');

        return ApplicantAddress::updateOrCreate(
            ['applicant_id' => $applicant->id],
            [
                'address_line' => trim($data['address_line']),
                'rt' => ! empty($data['rt']) ? trim((string) $data['rt']) : null,
                'rw' => ! empty($data['rw']) ? trim((string) $data['rw']) : null,
                'kelurahan' => $regionNames[$data['village_code'] ?? ''] ?? trim($data['kelurahan']),
                'kecamatan' => $regionNames[$data['district_code'] ?? ''] ?? trim($data['kecamatan']),
                'city' => $regionNames[$data['city_code'] ?? ''] ?? trim($data['city']),
                'province' => $regionNames[$data['province_code'] ?? ''] ?? trim($data['province']),
                'postal_code' => ! empty($data['postal_code']) ? trim((string) $data['postal_code']) : null,
                'distance_to_school_km' => $distance,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'province_code' => $data['province_code'] ?? null,
                'city_code' => $data['city_code'] ?? null,
                'district_code' => $data['district_code'] ?? null,
                'village_code' => $data['village_code'] ?? null,
            ]
        );
    }

    private function coordinate(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || ! is_finite((float) $value)) {
            throw ValidationException::withMessages(['latitude' => 'Koordinat tidak valid.']);
        }

        return round((float) $value, 6);
    }

    private function distanceToCampusOne(float $latitude, float $longitude): float
    {
        $schoolLatitude = config('ppdb.school.campus_one.latitude');
        $schoolLongitude = config('ppdb.school.campus_one.longitude');
        if (! is_numeric($schoolLatitude) || ! is_numeric($schoolLongitude)) {
            // Safe validation failure, never a 500: coordinate work must not
            // crash the save flow when the unverified campus config is absent.
            throw ValidationException::withMessages([
                'latitude' => 'Koordinat Kampus 1 belum dikonfigurasi. Jarak otomatis belum dapat dihitung.',
            ]);
        }
        $schoolLatitude = (float) $schoolLatitude;
        $schoolLongitude = (float) $schoolLongitude;
        if ($schoolLatitude < -90.0 || $schoolLatitude > 90.0 || $schoolLongitude < -180.0 || $schoolLongitude > 180.0) {
            throw ValidationException::withMessages([
                'latitude' => 'Koordinat Kampus 1 tidak valid. Jarak otomatis belum dapat dihitung.',
            ]);
        }
        if (abs($latitude) > 90 || abs($longitude) > 180) {
            throw ValidationException::withMessages(['latitude' => 'Koordinat tidak valid.']);
        }
        $earthRadiusKm = 6371.0088;
        $latDelta = deg2rad($schoolLatitude - $latitude);
        $lonDelta = deg2rad($schoolLongitude - $longitude);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($schoolLatitude)) * sin($lonDelta / 2) ** 2;

        $a = max(0.0, min(1.0, $a));
        $distance = round($earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2);
        if ($distance > 999.99) {
            throw ValidationException::withMessages(['latitude' => 'Jarak lokasi melebihi kapasitas penyimpanan saat ini. Periksa titik lokasi.']);
        }

        return $distance;
    }
}
