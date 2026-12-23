<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat perpindahan tahap pipeline kandidat. */
class ApplicationStageHistory extends Model
{
    protected $fillable = [
        'job_application_id', 'from_stage', 'to_stage',
        'changed_by', 'note',
    ];

    public function application()
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function changer()
    {
        return $this->belongsTo(Employee::class, 'changed_by');
    }

    public function fromStageLabel(): ?string
    {
        return $this->from_stage === null
            ? null
            : (JobApplication::STAGES[$this->from_stage] ?? ucfirst($this->from_stage));
    }

    public function toStageLabel(): string
    {
        return JobApplication::STAGES[$this->to_stage] ?? ucfirst((string) $this->to_stage);
    }
}
