<?php

namespace App\Http\Controllers\Admin;

use App\Models\ServiceRequest;
use App\Services\AuditLogger;
use App\Services\PermitCorrectionFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class UpdatePermitController
{
    public function __invoke(Request $request, ServiceRequest $serviceRequest, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $serviceRequest, $audit) {
            $permit = ServiceRequest::lockForUpdate()->findOrFail($serviceRequest->id);
            abort_unless(in_array($permit->status, [ServiceRequest::PENDING, ServiceRequest::PROCESSING,
                ServiceRequest::RESUBMISSION_REQUIRED], true) && ! $permit->issuedDocuments()->exists(), 409);

            $fields = PermitCorrectionFields::staffEditable($permit);
            $rules = [
                'reason' => ['required', 'string', 'max:500'],
                'fields' => ['required', 'array:'.implode(',', array_keys($fields))],
            ];
            foreach ($fields as $key => $field) {
                $rules['fields.'.$key] = ['sometimes', ($field['required'] ?? true) ? 'required' : 'nullable', ...$field['rules']];
            }
            $input = $request->validate($rules);
            $details = $permit->details ?? [];
            $before = $after = [];
            foreach ($input['fields'] as $key => $value) {
                if ((string) $fields[$key]['value'] === (string) $value) {
                    continue;
                }
                $before[$key] = $fields[$key]['value'];
                $after[$key] = $value;
                if (in_array($key, ['applicant_name', 'age', 'civil_status'], true)) {
                    $permit->{$key} = $value;
                }
                if (in_array($key, ['address', 'contact_number', 'business_contact_number'], true)) {
                    $permit->{$key === 'address' ? 'address' : 'contact_number'} = $value;
                }
                if (in_array($key, array_column($permit->serviceConfig()['fields'] ?? [], 'key'), true)) {
                    $details[$key] = $value;
                }
            }
            if ($after) {
                $permit->details = $details;
                $template = $permit->serviceConfig()['purpose_template'] ?? null;
                if ($template) {
                    $permit->purpose = mb_substr(trim(preg_replace_callback('/\{(\w+)\}/',
                        fn ($match) => $details[$match[1]] ?? '', $template)), 0, 500);
                }
                $permit->save();
                DB::table('permit_edit_history')->insert([
                    'service_request_id' => $permit->id,
                    'actor_id' => $request->user()->id,
                    'created_at' => now(),
                    'encrypted_changes' => Crypt::encryptString(json_encode([
                        'before' => $before, 'after' => $after, 'reason' => $input['reason'],
                    ], JSON_THROW_ON_ERROR)),
                ]);
                $audit->log('permit_updated', $permit, newValues: [
                    'changed_fields' => array_keys($after),
                ]);
            }
        });

        return back()->with('success', 'Permit application updated.');
    }
}
