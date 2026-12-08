<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Actions\Applicant\SaveApplicantAddressAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applicant\UpdateAddressRequest;
use App\Services\Registration\RegistrationEditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * P01 POC: address page rendered by Inertia + Svelte.
 *
 * Reuses UpdateAddressRequest + SaveApplicantAddressAction + RegistrationEditService.
 * No duplicated business logic. No migration. No change to the Blade route.
 */
class AddressPocController extends Controller
{
    public function __construct(
        protected RegistrationEditService $registrationEditService
    ) {}

    /**
     * Allowlist of page props — everything outside this list is never sent.
     *
     * @return array<string, mixed>
     */
    public function edit(Request $request): InertiaResponse
    {
        $applicant = $request->user()->applicant;
        $address = $applicant->address;

        // Region options are NOT shipped as props (85k+ rows); the Svelte page
        // fetches cascade options lazily from the existing endpoint
        // applicant.regions.index — same contract as the Blade page.

        return Inertia::render('Applicant/Address', [
            'address' => [
                'address_line' => $address?->address_line,
                'rt' => $address?->rt,
                'rw' => $address?->rw,
                'kelurahan' => $address?->kelurahan,
                'kecamatan' => $address?->kecamatan,
                'city' => $address?->city,
                'province' => $address?->province,
                'postal_code' => $address?->postal_code,
                'distance_to_school_km' => $address?->distance_to_school_km,
                'province_code' => $address?->province_code,
                'city_code' => $address?->city_code,
                'district_code' => $address?->district_code,
                'village_code' => $address?->village_code,
            ],
            'currentStep' => 2,
            'regionEndpoint' => route('applicant.regions.index'),
            'campus' => [
                'latitude' => config('ppdb.school.campus_one.latitude'),
                'longitude' => config('ppdb.school.campus_one.longitude'),
            ],
            'success' => $request->session()->get('success'),
        ]);
    }

    public function store(
        UpdateAddressRequest $request,
        SaveApplicantAddressAction $action
    ): RedirectResponse {
        $applicant = $request->user()->applicant;
        $this->registrationEditService->run(
            $applicant,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
            fn () => $action->execute($applicant, $request->validated()),
        );

        return redirect()->route('applicant.address_v2.edit')
            ->with('success', 'Alamat domisili berhasil disimpan (POC Inertia).');
    }
}
