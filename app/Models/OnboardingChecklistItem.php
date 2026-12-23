<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu item checklist; judul adalah snapshot dari template. */
class OnboardingChecklistItem extends Model
{
    protected $fillable = [
        'onboarding_checklist_id', 'onboarding_template_id', 'title',
        'description', 'responsible_role', 'sort_order',
        'completed_at', 'completed_by', 'notes',
    ];

    protected $attributes = [
        'responsible_role' => 'hr',
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function checklist()
    {
        return $this->belongsTo(OnboardingChecklist::class, 'onboarding_checklist_id');
    }

    public function template()
    {
        return $this->belongsTo(OnboardingTemplate::class, 'onboarding_template_id');
    }

    public function completer()
    {
        return $this->belongsTo(Employee::class, 'completed_by');
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    public function responsibleLabel(): string
    {
        return OnboardingTemplate::RESPONSIBLE_ROLES[$this->responsible_role]
            ?? ucfirst((string) $this->responsible_role);
    }
}
