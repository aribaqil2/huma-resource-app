<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\OnboardingTemplate;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kelola template checklist onboarding/offboarding: HR saja. */
class OnboardingTemplateController extends Controller
{
    use CurrentEmployee;

    public function __construct(private AuditLogger $audit) {}

    public function index()
    {
        abort_unless($this->hasPermission('onboarding.manage'), 403);

        return view('onboarding.templates.index', [
            'templates' => OnboardingTemplate::query()
                ->orderBy('type')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->hasPermission('onboarding.manage'), 403);

        $template = OnboardingTemplate::create($this->validatedData($request));

        $this->audit->log('created', $template,
            "Template {$template->typeLabel()} \"{$template->title}\" dibuat",
            null, $template->getAttributes(), $this->currentEmployee());

        return redirect()->route('onboarding.templates.index')
            ->with('success', 'Template checklist berhasil dibuat.');
    }

    public function update(Request $request, OnboardingTemplate $template)
    {
        abort_unless($this->hasPermission('onboarding.manage'), 403);

        $oldAttributes = $template->getAttributes();
        $template->update($this->validatedData($request, $template));

        $this->audit->logModelChange('updated', $template, $oldAttributes,
            "Template {$template->typeLabel()} \"{$template->title}\" diubah",
            $this->currentEmployee());

        return redirect()->route('onboarding.templates.index')
            ->with('success', 'Template checklist berhasil diubah.');
    }

    public function destroy(OnboardingTemplate $template)
    {
        abort_unless($this->hasPermission('onboarding.manage'), 403);

        $this->audit->log('deleted', $template,
            "Template {$template->typeLabel()} \"{$template->title}\" dihapus",
            $template->getAttributes(), null, $this->currentEmployee());
        $template->delete();

        return redirect()->route('onboarding.templates.index')
            ->with('success', 'Template checklist berhasil dihapus.');
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request, ?OnboardingTemplate $template = null): array
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(OnboardingTemplate::TYPES))],
            'title' => [
                'required', 'string', 'max:255',
                Rule::unique('onboarding_templates', 'title')
                    ->where('type', $request->input('type'))
                    ->ignore($template?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'responsible_role' => ['required', Rule::in(array_keys(OnboardingTemplate::RESPONSIBLE_ROLES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active', true);

        return $validated;
    }
}
