<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\SystemSettingLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class SystemSettingController extends Controller
{
    /**
     * Display system settings screen for superadmins.
     */
    public function index(): View
    {
        $institutionName = SystemSetting::getInstitutionName();
        $recentLogs = SystemSettingLog::query()
            ->with('user')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('admin.settings.index', [
            'institutionName' => $institutionName,
            'shortName' => SystemSetting::getShortName(),
            'recentLogs' => $recentLogs,
        ]);
    }

    /**
     * Update dynamic institutional branding settings.
     */
    public function update(Request $request): RedirectResponse
    {
        $request->merge(array_map(
            static fn (string $name): string => trim(strip_tags($name)),
            array_filter($request->only(['institution_display_name', 'application_short_name']), is_string(...)),
        ));

        $validated = $request->validate([
            'institution_display_name' => ['required', 'string', 'min:3', 'max:100'],
            'application_short_name' => ['sometimes', 'required', 'string', 'min:2', 'max:20'],
        ], [
            'institution_display_name.required' => 'Nama institusi wajib diisi.',
            'institution_display_name.min' => 'Nama institusi minimal terdiri dari 3 karakter.',
            'institution_display_name.max' => 'Nama institusi maksimal 100 karakter.',
            'application_short_name.required' => 'Nama singkat wajib diisi.',
            'application_short_name.min' => 'Nama singkat minimal terdiri dari 2 karakter.',
            'application_short_name.max' => 'Nama singkat maksimal 20 karakter.',
        ]);

        $settings = [
            'institution_display_name' => [SystemSetting::getInstitutionName(), 'Nama institusi dan branding tampilan utama sistem PPDB.'],
            'application_short_name' => [SystemSetting::getShortName(), 'Nama singkat aplikasi di menu, judul halaman, dan pesan.'],
        ];

        try {
            DB::transaction(function () use ($settings, $validated, $request): void {
                foreach ($settings as $key => [$current, $description]) {
                    if (isset($validated[$key]) && $validated[$key] !== $current) {
                        SystemSetting::set($key, $validated[$key], $description, $request->user());
                    }
                }
            });
            SystemSetting::clearCache();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Pengaturan belum dapat disimpan. Tidak ada perubahan yang diterapkan.');
        }

        return redirect()->route('admin.settings.index')
            ->with('success', 'Pengaturan nama berhasil diperbarui.');
    }
}
