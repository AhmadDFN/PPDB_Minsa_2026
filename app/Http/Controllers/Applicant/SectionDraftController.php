<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Http\Controllers\Controller;
use App\Services\Registration\SectionDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SectionDraftController extends Controller
{
    public function show(Request $request, int $registration, string $section, SectionDraftService $drafts): JsonResponse
    {
        return $this->reply($drafts->withOpenDraft($request->user(), $registration, fn ($locked) => $drafts->read($locked, $section)));
    }

    public function update(Request $request, int $registration, string $section, SectionDraftService $drafts): JsonResponse
    {
        $drafts->fields($section);
        $data = $request->validate([
            'data_revision' => ['required', 'integer', 'min:1'],
            'section_revision' => ['required', 'integer', 'min:0'],
            'fields' => ['required', 'array'],
        ]);
        $fields = $drafts->validateFields($section, $data['fields']);

        return $this->reply($drafts->withOpenDraft($request->user(), $registration, fn ($locked) => $drafts->change($locked, $section, (int) $data['data_revision'], (int) $data['section_revision'], $fields)));
    }

    public function destroy(Request $request, int $registration, string $section, SectionDraftService $drafts): JsonResponse
    {
        $drafts->fields($section);
        $data = $request->validate(['data_revision' => ['required', 'integer', 'min:1'], 'section_revision' => ['required', 'integer', 'min:0']]);

        return $this->reply($drafts->withOpenDraft($request->user(), $registration, fn ($locked) => $drafts->change($locked, $section, (int) $data['data_revision'], (int) $data['section_revision'], null)));
    }

    private function reply(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
