<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Actions\Document\ReplaceRegistrationDocumentAction;
use App\Actions\Document\UploadRegistrationDocumentAction;
use App\Enums\DocumentVerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applicant\UploadDocumentRequest;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationDocumentRevision;
use App\Services\Document\DocumentCompletenessService;
use App\Services\Document\DocumentRequirementService;
use App\Services\Document\DocumentUploadService;
use App\Services\Registration\RegistrationEditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(
        protected DocumentRequirementService $requirementService,
        protected DocumentCompletenessService $completenessService,
        protected RegistrationEditService $registrationEditService,
        protected DocumentUploadService $uploadService
    ) {}

    public function index(Request $request): View
    {
        $registration = $this->registrationEditService->registrationForApplicant($request->user()->applicant);
        $requirements = $registration
            ? $this->requirementService->forRegistration($registration)
            : collect();
        $documents = $registration
            ? $registration->documents()->with('revisions')->get()->keyBy('document_requirement_id')
            : collect();
        $canEdit = $this->registrationEditService->canEdit($registration, 'documents');

        return view('applicant.documents.index', [
            'registration' => $registration,
            'requirements' => $requirements,
            'documents' => $documents,
            'completeness' => $this->completenessService->summarize($registration),
            'globalMaxSizeKb' => DocumentUploadService::effectiveGlobalLimitKb(),
            'canEdit' => $canEdit,
        ]);
    }

    public function upload(
        UploadDocumentRequest $request,
        string $requirementId,
        UploadRegistrationDocumentAction $uploadAction,
        ReplaceRegistrationDocumentAction $replaceAction
    ): RedirectResponse {
        $registration = $this->registrationEditService->registrationForApplicant($request->user()->applicant);
        abort_unless($registration, 404);

        $file = $request->validated('file');

        $this->registrationEditService->run(
            $request->user()->applicant,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
            function (?Registration $locked) use (
                $registration,
                $requirementId,
                $request,
                $file,
                $replaceAction,
                $uploadAction
            ): RegistrationDocument {
                abort_unless($locked && $locked->id === $registration->id, 409);
                $registration = $locked;
                $requirement = $this->requirementService->findForRegistrationOrFail($requirementId, $registration);
                $source = $request->validated('recommendation_source');
                if (strtoupper(trim($requirement->code)) === DocumentRequirementService::RECOMMENDATION_CODE) {
                    if ($registration->pathway !== 'prestasi' || ! in_array($source, DocumentRequirementService::RECOMMENDATION_SOURCES, true)) {
                        throw ValidationException::withMessages(['recommendation_source' => 'Pilih sumber surat rekomendasi yang valid.']);
                    }
                    $registration->forceFill(['recommendation_source' => $source])->save();
                } elseif ($source !== null) {
                    throw ValidationException::withMessages(['recommendation_source' => 'Sumber rekomendasi hanya untuk surat rekomendasi Jalur Undangan.']);
                }
                $document = $registration->documents()->where('document_requirement_id', $requirement->id)->lockForUpdate()->first();
                if ($registration->isSubmitted() && ! $registration->activeReopenWindow()->exists()
                    && (! $document || ! in_array($document->verification_status, [DocumentVerificationStatus::REVISION_REQUIRED, DocumentVerificationStatus::REJECTED], true))) {
                    throw ValidationException::withMessages(['registration' => 'Dokumen ini tidak dikembalikan untuk koreksi.']);
                }
                if ($document) {
                    return $replaceAction->execute(
                        $registration,
                        $requirement,
                        $document,
                        $request->user(),
                        $file,
                        $request->validated('reason'),
                    );
                }

                return $uploadAction->execute($registration, $requirement, $file);
            },
            fn (RegistrationDocument $storedDocument): mixed => $this->uploadService->deleteStoredFile($storedDocument->file_path),
            section: 'documents',
            expectedDataRevision: $request->integer('expected_data_revision'),
            expectedRegistrationId: $request->integer('registration_id'),
        );

        return redirect()
            ->route('applicant.documents.index')
            ->with('success', 'Dokumen berhasil disimpan secara privat.');
    }

    public function preview(Request $request, string $documentId): BinaryFileResponse
    {
        $document = $this->ownedDocument($request, $documentId);

        return $this->inlineResponse($document->file_path, $document->original_name, $document->mime_type);
    }

    public function download(Request $request, string $documentId): StreamedResponse
    {
        $document = $this->ownedDocument($request, $documentId);
        $disk = Storage::disk((string) config('ppdb.documents.disk'));
        abort_unless($disk->exists($document->file_path), 404);

        return $disk->download($document->file_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function previewRevision(Request $request, string $documentId, string $revisionId): BinaryFileResponse
    {
        $revision = $this->ownedRevision($request, $documentId, $revisionId);

        return $this->inlineResponse($revision->file_path, $revision->original_name, $revision->mime_type);
    }

    public function downloadRevision(Request $request, string $documentId, string $revisionId): StreamedResponse
    {
        $revision = $this->ownedRevision($request, $documentId, $revisionId);
        $disk = Storage::disk((string) config('ppdb.documents.disk'));
        abort_unless($disk->exists($revision->file_path), 404);

        return $disk->download($revision->file_path, $revision->original_name, [
            'Content-Type' => $revision->mime_type,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ownedDocument(Request $request, string $documentId): RegistrationDocument
    {
        return RegistrationDocument::query()
            ->whereHas('registration', fn ($query) => $query->where('applicant_id', $request->user()->applicant->id))
            ->findOrFail($documentId);
    }

    private function ownedRevision(Request $request, string $documentId, string $revisionId): RegistrationDocumentRevision
    {
        return RegistrationDocumentRevision::query()
            ->whereHas('document', fn ($query) => $query
                ->whereKey($documentId)
                ->whereHas('registration', fn ($registrationQuery) => $registrationQuery
                    ->where('applicant_id', $request->user()->applicant->id)))
            ->findOrFail($revisionId);
    }

    private function inlineResponse(string $path, string $originalName, string $mimeType): BinaryFileResponse
    {
        $disk = Storage::disk((string) config('ppdb.documents.disk'));
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $mimeType,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                basename(str_replace('\\', '/', $originalName)),
                preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName) ?: 'dokumen',
            ),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }
}
