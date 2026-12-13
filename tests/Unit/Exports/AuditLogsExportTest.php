<?php

namespace Tests\Unit\Exports;

use App\Exports\AuditLogsExport;
use App\Models\AuditLog;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AuditLogsExportTest extends TestCase
{
    public function test_headings_and_row_match_the_readable_audit_history(): void
    {
        $log = new AuditLog([
            'action' => 'service_requests.updated',
            'subject_type' => ServiceRequest::class,
            'subject_id' => '42',
            'old_values' => ['status' => 'pending'],
            'new_values' => ['status' => 'approved'],
            'occurred_at_utc' => Carbon::parse('2026-11-16 13:15:00', 'UTC'),
            'actor_name' => 'Alex Staff',
            'actor_reference' => 'EMP-12',
            'user_role' => 'staff',
            'outcome' => 'success',
        ]);
        $log->id = 17;
        $log->setRelation('user', new User(['name' => 'Renamed Account']));

        $export = new AuditLogsExport;

        $this->assertSame([
            'Audit ID', 'Performed By', 'Role', 'Module', 'Action', 'Affected Record ID',
            'Outcome', 'Date & Time (PHT)', 'Details',
        ], $export->headings());
        $this->assertSame([
            '17',
            'Alex Staff (#EMP-12)',
            'staff',
            'Service Requests',
            'Service Requests Updated',
            'Service Request #42',
            'Success',
            'November 16, 2026, 9:15:00 PM (PHT)',
            'Status: pending -> approved',
        ], $export->row($log));
    }
}
