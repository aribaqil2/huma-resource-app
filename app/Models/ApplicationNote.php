<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Catatan HR/Manager departemen terkait pada kandidat. */
class ApplicationNote extends Model
{
    protected $fillable = [
        'job_application_id', 'employee_id', 'body',
    ];

    public function application()
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function author()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
