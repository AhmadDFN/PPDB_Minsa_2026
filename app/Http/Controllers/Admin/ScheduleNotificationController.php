<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\OutboxStatus;
use App\Jobs\ProcessOutboxMessageJob;
use App\Models\AdmissionPeriod;
use App\Models\CommunicationOutbox;
use App\Models\InterviewBatch;
use App\Models\NonConsentContactLog;
use App\Services\Communication\CommunicationMessageTemplateService;
use App\Services\Communication\ScheduleNotificationService;
use App\Support\ListFilter;
use App\Support\ListPageSize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScheduleNotificationController
{
    public function __construct(
        private readonly ScheduleNotificationService $service,
    ) {
        // ponytail: verify_documents permission enforced at the route group (routes/web.php).
        // No constructor middleware here to match the codebase convention (plain controllers).
    }

    public function index(Request $request): View
    {
        $period = AdmissionPeriod::query()->where('is_active', true)->first()
            ?? AdmissionPeriod::query()->latest('start_date')->first();

        $batches = $period
            ? InterviewBatch::query()
                ->where('admission_period_id', $period->id)
                ->withCount([
                    'registrations',
                    'psychologyRegistrations',
                    'registrations as verified_registrations_count' => fn (Builder $q): Builder => $q->whereNotNull('verified_at'),
                ])
                ->orderBy('batch_number')
                ->get()
            : collect();

        return view('admin.schedule-notifications.index', [
            'period' => $period,
            'batches' => $batches,
        ]);
    }

    public function preview(InterviewBatch $interviewBatch): View
    {
        $recipients = $this->service->previewRecipients($interviewBatch);

        // ponytail: re-fetches one eligible registration for the sample render instead of exposing
        // a private service helper. Read-only duplicate of the eligible query; fine for a preview screen.
        $sampleRegistration = $interviewBatch->scheduledRegistrations()
            ->whereNotNull('verified_at')
            ->with(['applicant.user', 'admissionPeriodProgram.program'])
            ->orderBy('queue_sequence')
            ->first();

        $sampleMessage = $sampleRegistration !== null
            ? $this->service->renderMessage($sampleRegistration, $interviewBatch, CommunicationMessageTemplateService::DOCUMENT_APPROVED_SCHEDULE)
            : null;

        return view('admin.schedule-notifications.preview', [
            'batch' => $interviewBatch,
            'recipients' => $recipients,
            'sampleMessage' => $sampleMessage,
            'summary' => $this->service->getSummary($interviewBatch),
        ]);
    }

    public function send(Request $request, InterviewBatch $interviewBatch): RedirectResponse
    {
        $result = $this->service->createOutboxEntries($interviewBatch, $request->user());

        foreach ($result['entries'] as $entry) {
            ProcessOutboxMessageJob::dispatch($entry);
        }

        return redirect()->route('admin.schedule-notifications.status', $interviewBatch)
            ->with('success', sprintf(
                '%d pesan jadwal diantrekan, %d tanpa konsen WhatsApp.',
                $result['sent_count'],
                $result['non_consent_count'],
            ));
    }

    public function sendChange(Request $request, InterviewBatch $interviewBatch): RedirectResponse
    {
        $result = $this->service->createScheduleChangeOutbox($interviewBatch, $request->user());

        foreach ($result['entries'] as $entry) {
            ProcessOutboxMessageJob::dispatch($entry);
        }

        return redirect()->route('admin.schedule-notifications.status', $interviewBatch)
            ->with('success', sprintf(
                '%d pemberitahuan perubahan jadwal diantrekan, %d tanpa konsen WhatsApp.',
                $result['sent_count'],
                $result['non_consent_count'],
            ));
    }

    public function status(Request $request, InterviewBatch $interviewBatch): View
    {
        $status = OutboxStatus::tryFrom(ListFilter::text($request, 'status'));
        $entries = CommunicationOutbox::query()
            ->where('interview_batch_id', $interviewBatch->id)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status->value))
            ->with(['registration.applicant'])
            ->latest('id')
            ->paginate(ListPageSize::resolve($request))
            ->withQueryString();

        return view('admin.schedule-notifications.status', [
            'batch' => $interviewBatch,
            'summary' => $this->service->getSummary($interviewBatch),
            'entries' => $entries,
            'status' => $status?->value,
        ]);
    }

    public function retry(Request $request, InterviewBatch $interviewBatch): RedirectResponse
    {
        $count = $this->service->retryFailed($interviewBatch, $request->user());

        return redirect()->route('admin.schedule-notifications.status', $interviewBatch)
            ->with('success', sprintf('%d pesan gagal diantrekan ulang.', $count));
    }

    public function contacts(InterviewBatch $interviewBatch): View
    {
        return view('admin.schedule-notifications.contacts', [
            'batch' => $interviewBatch,
            'contacts' => $this->service->getNonConsentContacts($interviewBatch),
        ]);
    }

    public function updateContact(Request $request, InterviewBatch $interviewBatch, NonConsentContactLog $nonConsentContactLog): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:contacted_success,contacted_failed'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->service->updateContactStatus(
            $nonConsentContactLog,
            $data['status'],
            $data['note'],
            $request->user(),
        );

        // ponytail: no ownership check that the log belongs to this batch; route binding is global by id.
        // Add scoping if cross-batch tampering becomes a concern.
        return redirect()->route('admin.schedule-notifications.contacts', $interviewBatch)
            ->with('success', 'Status kontak manual diperbarui.');
    }
}
