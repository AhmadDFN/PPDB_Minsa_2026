<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Actions\Applicant\SaveApplicantAddressAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applicant\UpdateAddressRequest;
use App\Models\Registration;
use App\Services\Registration\RegistrationEditService;
use App\Services\Registration\SectionDraftService;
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

        // Same revision contract as the Blade form: a submitted registration
        // may only be corrected inside a permitted reopen window, and the write
        // is bound to the registration id + data revision the page was built from.
        $registration = $this->registrationEditService->registrationForApplicant($applicant);

        // Region options are NOT shipped as props (85k+ rows); the Svelte page
        // fetches cascade options lazily from the existing endpoint
        // applicant.regions.index — same contract as the Blade page.

        // P01 closure (temuan ChatGPT #2): history must be encrypted so a
        // back/restore after logout cannot read page props from browser cache.
        Inertia::encryptHistory();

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
                'latitude' => $address?->latitude,
                'longitude' => $address?->longitude,
                'province_code' => $address?->province_code,
                'city_code' => $address?->city_code,
                'district_code' => $address?->district_code,
                'village_code' => $address?->village_code,
            ],
            'regionEndpoint' => route('applicant.regions.index'),
            'mapUrl' => asset('maps/min1-madiun-campus.json'),
            // Null for drafts: the server only enforces the revision contract
            // once a registration is submitted.
            'registrationId' => $registration?->isSubmitted() ? $registration->id : null,
            'expectedDataRevision' => $registration?->isSubmitted() ? $registration->data_revision : null,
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
    ) {
        $applicant = $request->user()->applicant;
        $this->registrationEditService->run(
            $applicant,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
            function (?Registration $locked) use ($applicant, $request, $action) {
                $drafts = app(SectionDraftService::class);
                $drafts->beforeManual($locked, 'address', []);
                $result = $action->execute($applicant, $request->validated());
                $drafts->afterManual($locked, 'address');

                return $result;
            },
            section: 'address',
            expectedDataRevision: $request->integer('expected_data_revision'),
            expectedRegistrationId: $request->integer('registration_id'),
        );

        $navNext = $request->input('nav_action') === 'next';
        $request->session()->flash(
            'success',
            $navNext
                ? 'Alamat domisili berhasil disimpan. Silakan lengkapi data orang tua.'
                : 'Alamat domisili berhasil disimpan (POC Inertia).'
        );

        if ($navNext) {
            // Official non-Inertia redirect (ChatGPT temuan #1): the parents
            // step is still a Blade page, so the client must do a full page
            // visit — Inertia::location sends 409 + X-Inertia-Location for
            // Inertia requests and a normal 302 for plain requests.
            return Inertia::location(route('applicant.parents.edit'));
        }

        return redirect()->route('applicant.address_v2.edit');
    }
}
