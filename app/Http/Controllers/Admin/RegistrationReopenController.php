<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Registration\ChangeRegistrationProgramAction;
use App\Actions\Registration\CloseRegistrationReopenAction;
use App\Actions\Registration\OpenRegistrationReopenAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeRegistrationProgramRequest;
use App\Http\Requests\Admin\CloseRegistrationReopenRequest;
use App\Http\Requests\Admin\OpenRegistrationReopenRequest;
use App\Models\AdmissionPeriod;
use App\Models\Registration;
use App\Models\RegistrationReopenWindow;
use App\Support\ListFilter;
use App\Support\ListPageSize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RegistrationReopenController extends Controller
{
    public function index(Request $request): View
    {
        $search = ListFilter::text($request, 'search');
        abort_unless(RegistrationReopenWindow::authorizedOperator(request()->user()), 403);
        $registrations = Registration::query()
            ->where('status', 'SUBMITTED')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('registration_number', 'like', "%{$search}%")
                ->orWhereHas('applicant', fn (Builder $applicant) => $applicant->where('full_name', 'like', "%{$search}%"))))
            ->when($request->filled('period_id'), fn (Builder $query) => $query->where('admission_period_id', $request->integer('period_id')))
            ->when($request->query('access') === 'active', fn (Builder $query) => $query->whereHas('activeReopenWindow'))
            ->with([
                'applicant:id,full_name',
                'admissionPeriod:id,name,academic_year',
                'admissionPeriodProgram.program:id,name,code',
                'activeReopenWindow',
            ])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(ListPageSize::resolve($request))
            ->withQueryString();

        return view('admin.registrations.index', [
            'registrations' => $registrations,
            'search' => $search,
            'periods' => AdmissionPeriod::query()->orderByDesc('start_date')->get(['id', 'name', 'academic_year']),
        ]);
    }

    public function create(Registration $registration): View
    {
        abort_unless(RegistrationReopenWindow::authorizedOperator(request()->user()), 403);
        $registration->load([
            'applicant:id,full_name',
            'admissionPeriod:id,name,academic_year',
            'admissionPeriodProgram.program:id,name,code',
            'reopenWindows' => fn ($query) => $query
                ->with(['openedBy:id,name', 'closedBy:id,name'])
                ->orderByDesc('opened_at'),
            'activeReopenWindow',
        ]);

        return view('admin.registrations.reopen', [
            'registration' => $registration,
        ]);
    }

    public function store(
        OpenRegistrationReopenRequest $request,
        Registration $registration,
        OpenRegistrationReopenAction $action
    ): RedirectResponse {
        $action->execute(
            $registration,
            $request->user(),
            $request->validated('reason'),
            $request->validated('expires_at'),
            $request->validated('sections'),
        );

        return redirect()
            ->route('admin.registrations.index')
            ->with('success', 'Akses edit ulang pendaftaran berhasil dibuka.');
    }

    public function changeProgram(
        ChangeRegistrationProgramRequest $request,
        Registration $registration,
        ChangeRegistrationProgramAction $action
    ): RedirectResponse {
        $action->execute($registration, $request->user(), (int) $request->validated('admission_period_program_id'),
            (int) $request->validated('expected_data_revision'), $request->validated('reason'),
            $request->validated('consent_name'), $request->boolean('consent_confirmed'));

        return back()->with('success', 'Program diubah sesuai persetujuan. Pendaftaran perlu dikirim dan disahkan ulang.');
    }

    public function close(
        CloseRegistrationReopenRequest $request,
        RegistrationReopenWindow $reopenWindow,
        CloseRegistrationReopenAction $action
    ): RedirectResponse {
        $action->execute(
            $reopenWindow,
            $request->user(),
            $request->validated('reason'),
        );

        return back()->with('success', 'Akses edit ulang pendaftaran berhasil ditutup.');
    }
}
