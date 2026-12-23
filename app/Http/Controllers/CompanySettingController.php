<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\CompanySetting;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CompanySettingController extends Controller
{
    use CurrentEmployee;

    public function __construct(private AuditLogger $audit) {}

    public function edit()
    {
        $company = CompanySetting::current();

        return view('company-settings.edit', compact('company'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:255',
            'tax_id' => 'nullable|string|max:30',
            'logo' => 'nullable|image|max:2048',
            'jkk_rate_percent' => 'required|numeric|min:0|max:5',
            'pay_day' => 'required|integer|min:1|max:28',
            'work_start_time' => 'required|date_format:H:i',
            'work_end_time' => 'required|date_format:H:i|after:work_start_time',
            'late_tolerance_minutes' => 'required|integer|min:0|max:120',
            'work_days_per_week' => 'required|integer|in:5,6',
            'allow_single_hr_maker_checker_bypass' => 'nullable|boolean',
            'require_two_factor_for_hr' => 'nullable|boolean',
        ]);

        $company = CompanySetting::current();
        $oldAttributes = $company->getAttributes();

        if ($request->hasFile('logo')) {
            if ($company->logo_path) {
                Storage::disk('public')->delete($company->logo_path);
            }
            $validated['logo_path'] = $request->file('logo')->store('company', 'public');
        }

        // Checkbox tidak terkirim berarti mati; perubahan tercatat
        // audit lewat logModelChange di bawah.
        $validated['allow_single_hr_maker_checker_bypass'] =
            $request->boolean('allow_single_hr_maker_checker_bypass');
        $validated['require_two_factor_for_hr'] =
            $request->boolean('require_two_factor_for_hr');
        $validated['jkk_rate'] = $validated['jkk_rate_percent'] / 100;
        unset($validated['logo'], $validated['jkk_rate_percent']);

        $company->update($validated);

        $this->audit->logModelChange('updated', $company, $oldAttributes,
            'Profil perusahaan diubah', $this->currentEmployee());

        return redirect()->route('company-settings.edit')
            ->with('success', 'Profil perusahaan berhasil diperbarui.');
    }
}
