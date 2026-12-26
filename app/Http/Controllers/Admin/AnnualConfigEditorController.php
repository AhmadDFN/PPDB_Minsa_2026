<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Requests\Admin\CloneAnnualConfigRequest;
use App\Http\Requests\Admin\EditAnnualConfigDetailsRequest;
use App\Http\Requests\Admin\EditAnnualConfigOptionRequest;
use App\Http\Requests\Admin\SealAnnualConfigRequest;
use App\Http\Requests\Admin\StoreAnnualConfigRequest;
use App\Models\AcademicYearConfigRevision;
use App\Models\AcademicYearConfiguration;
use App\Services\Configuration\AnnualConfigurationService;
use App\Support\MasterOptionRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Thin Superadmin editor over AnnualConfigurationService. DRAFT only:
 * seal freezes an internal review snapshot, nothing here publishes publicly.
 */
class AnnualConfigEditorController
{
    /** Numeric/range groups keep their canonical labels; only order/active may change. */
    private const READONLY_LABEL_GROUPS = ['jumlah_saudara', 'anak_ke', 'penghasilan', 'waktu_tempuh'];

    public function __construct(
        private readonly AnnualConfigurationService $annual,
        private readonly MasterOptionRegistry $registry,
    ) {}

    public function index(Request $listRequest): View
    {
        $this->ensureEditor($listRequest->user());

        $configs = AcademicYearConfiguration::query()->orderBy('academic_year')->get();
        $revisions = AcademicYearConfigRevision::query()->orderBy('academic_year_configuration_id')->orderBy('version')->get();
        $years = $configs->pluck('academic_year', 'id');

        return view('admin.annual-config.index', [
            'configs' => $configs,
            'revisions' => $revisions,
            'years' => $years,
        ]);
    }

    public function store(StoreAnnualConfigRequest $request): RedirectResponse
    {
        try {
            $config = $this->annual->create(
                $request->user(),
                (string) $request->validated('academic_year'),
                (string) $request->validated('institution_name'),
                (string) $request->validated('institution_abbreviation'),
            );
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.annual-config.show', $config)
            ->with('success', 'Draft konfigurasi tahun ajaran berhasil dibuat.');
    }

    public function cloneDraft(CloneAnnualConfigRequest $request): RedirectResponse
    {
        try {
            $config = $this->annual->cloneRevision(
                $request->user(),
                (int) $request->validated('revision_id'),
                (string) $request->validated('academic_year'),
            );
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.annual-config.show', $config)
            ->with('success', 'Draft klon berhasil dibuat. Tanggal perlu ditinjau ulang.');
    }

    public function show(Request $viewRequest, AcademicYearConfiguration $annualConfig): View
    {
        $this->ensureEditor($viewRequest->user());

        $configurable = array_keys(array_filter($this->registry->load(), fn (array $group): bool => $group['configurable']));
        $selected = (string) $viewRequest->query('group', $configurable[0] ?? '');
        if (! in_array($selected, $configurable, true)) {
            throw new NotFoundHttpException('Grup pilihan tidak tersedia.');
        }

        $options = array_values(array_filter(
            $annualConfig->options,
            fn (array $option): bool => $option['group_key'] === $selected,
        ));

        return view('admin.annual-config.show', [
            'config' => $annualConfig,
            'groups' => $configurable,
            'selectedGroup' => $selected,
            'options' => $options,
            'labelReadonly' => in_array($selected, self::READONLY_LABEL_GROUPS, true),
            'revisions' => AcademicYearConfigRevision::query()
                ->where('academic_year_configuration_id', $annualConfig->id)
                ->orderByDesc('version')
                ->get(['id', 'version', 'created_at']),
        ]);
    }

    public function details(EditAnnualConfigDetailsRequest $request, AcademicYearConfiguration $annualConfig): RedirectResponse
    {
        $this->ensureEditor($request->user());
        $this->assertTarget($request->validated('id'), $annualConfig);

        try {
            $config = $this->annual->editDetails(
                $request->user(),
                $annualConfig->id,
                (int) $request->validated('version'),
                (string) $request->validated('institution_name'),
                (string) $request->validated('institution_abbreviation'),
                (string) $request->validated('age_reference_date'),
            );
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.annual-config.show', $config)
            ->with('success', 'Detail draft tersimpan pada versi '.$config->version.'.');
    }

    public function option(EditAnnualConfigOptionRequest $request, AcademicYearConfiguration $annualConfig): RedirectResponse
    {
        $this->ensureEditor($request->user());
        $this->assertTarget($request->validated('id'), $annualConfig);

        $data = $request->validated();
        $group = (string) $data['group_key'];
        $code = (string) $data['code'];
        $label = (string) ($data['label'] ?? '');
        if ($label === '' || in_array($group, self::READONLY_LABEL_GROUPS, true)) {
            // Numeric/range labels are frozen; read the stored canonical label.
            $label = (string) $this->currentLabel($annualConfig, $group, $code);
            if ($label === '') {
                throw new NotFoundHttpException('Pilihan tidak ditemukan.');
            }
        }

        try {
            $config = $this->annual->editOption(
                $request->user(),
                $annualConfig->id,
                (int) $data['version'],
                $group,
                $code,
                $label,
                (int) $data['sort_order'],
                (bool) $data['is_active'],
            );
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.annual-config.show', ['annualConfig' => $config, 'group' => $group])
            ->with('success', 'Pilihan tersimpan pada versi '.$config->version.'.');
    }

    public function seal(SealAnnualConfigRequest $request, AcademicYearConfiguration $annualConfig): RedirectResponse
    {
        $this->ensureEditor($request->user());
        $this->assertTarget($request->validated('id'), $annualConfig);

        try {
            $revision = $this->annual->seal($request->user(), $annualConfig->id, (int) $request->validated('version'));
        } catch (\InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.annual-config.show', $annualConfig)
            ->with('success', 'Versi '.$revision->version.' dibekukan sebagai riwayat internal.');
    }

    private function ensureEditor(mixed $user): void
    {
        $fresh = $user?->fresh();
        if ($fresh === null || ! $fresh->isAdmin() || $fresh->account_status !== AccountStatus::ACTIVE
            || $fresh->getRoleNames()->all() !== ['superadmin']) {
            throw new AuthorizationException;
        }
    }

    private function assertTarget(mixed $id, AcademicYearConfiguration $annualConfig): void
    {
        if ((int) $id !== $annualConfig->id) {
            throw new NotFoundHttpException('Konfigurasi tidak ditemukan.');
        }
    }

    private function currentLabel(AcademicYearConfiguration $annualConfig, string $group, string $code): ?string
    {
        foreach ($annualConfig->options as $option) {
            if ($option['group_key'] === $group && $option['code'] === $code) {
                return $option['label'];
            }
        }

        return null;
    }
}
