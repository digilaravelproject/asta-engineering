<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inspection extends Model
{
    protected $fillable = [
        'admin_id', 'inspection_number', 'inspector_id', 'site_id', 'equipment_id',
        'audit_type', 'scheduled_at', 'started_at', 'status', 'condition_status', 'completed_at',
        'notes', 'inspection_data', 'observations', 'compliance_status', 'report_number', 'report_path',
        'report_size', 'documents', 'reschedule_reason', 'reschedule_remarks', 'rescheduled_at',
    ];

    protected $appends = ['report_url', 'document_files'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'rescheduled_at' => 'datetime',
            'report_size' => 'integer',
            'inspection_data' => 'array',
            'documents' => 'array',
        ];
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function inspector()
    {
        return $this->belongsTo(Staff::class, 'inspector_id');
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function equipment()
    {
        return $this->belongsTo(Equipment::class);
    }

    public function getReportUrlAttribute(): ?string
    {
        return $this->report_path ? asset('storage/'.$this->report_path) : null;
    }

    public function getDocumentFilesAttribute(): array
    {
        return array_map(function (array $document): array {
            $document['url'] = isset($document['path']) ? asset('storage/'.$document['path']) : null;

            return $document;
        }, $this->documents ?? []);
    }
}
