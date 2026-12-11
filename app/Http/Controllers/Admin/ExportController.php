<?php

namespace App\Http\Controllers\Admin;

use App\Exports\CitizensExport;
use App\Exports\Contracts\AdminExport;
use App\Exports\Contracts\AdminReportExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ExportController extends Controller
{
    public function show(Request $request, string $module, ExportService $exports, AuditLogger $auditLogger): Response
    {
        $definition = config("exports.modules.{$module}");
        abort_unless(is_array($definition), 404);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        if (($definition['role'] ?? null) === 'admin') {
            abort_unless($actor->isAdmin(), 403);
        } elseif (! $actor->isAdmin()) {
            abort_unless(
                is_string($definition['permission'] ?? null)
                    && $actor->hasPermission($definition['permission']),
                403
            );
        }

        $export = app($definition['export']);
        abort_unless($export instanceof AdminExport || $export instanceof AdminReportExport, 404);
        $citizenExport = $export instanceof CitizensExport;
        $validated = $request->validate([
            'format' => [$citizenExport ? 'required' : 'sometimes', Rule::in($definition['formats'] ?? ['csv', 'pdf'])],
            ...($citizenExport ? $export->filterRules() : []),
        ], [
            'format.required' => 'Choose a file format.',
            'scope.required' => 'Choose which directory records to include.',
            'scope.in' => 'Choose All Citizens, All Registered Accounts, or Selected Date.',
            'date.required_if' => 'Choose a creation date.',
            'date.date_format' => 'Enter a valid creation date.',
            'date.after_or_equal' => 'Enter a valid creation date.',
        ]);
        $format = $validated['format'] ?? 'csv';
        $filters = Arr::only($citizenExport ? $validated : $request->query(), $definition['filters'] ?? []);

        $download = fn (): Response => $exports->download(
            $export,
            $module,
            $format,
            $request,
            $actor,
            $filters,
            str_replace(
                ['{module}', '{format}'],
                [$module, $format],
                $definition['audit_action'] ?? 'admin_{module}_{format}_exported'
            )
        );

        if ($citizenExport) {
            try {
                $response = Cache::lock('citizen-accounts-export:'.$actor->getKey(), 300)->get($download);
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                report($exception);
                rescue(fn () => $auditLogger->log(
                    'admin_users_citizen_export_failed',
                    $actor,
                    newValues: ['module' => $module, 'format' => $format, 'filters' => $filters],
                    actor: $actor,
                ));
                $message = 'The export could not be prepared. Please try again.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message], 500)
                    : response($message, 500);
            }

            abort_if($response === false, 409, 'A citizen export is already being prepared. Please wait and try again.');

            return $response;
        }

        if ($export instanceof AdminReportExport) {
            try {
                $response = Cache::lock('report-export:'.$actor->getKey(), 300)->get($download);
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                report($exception);
                rescue(fn () => $auditLogger->log(
                    'report_export_failed',
                    $actor,
                    newValues: ['module' => $module, 'format' => $format],
                    actor: $actor,
                ));
                $message = 'The report could not be prepared. Please try again.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message], 500)
                    : response($message, 500);
            }

            abort_if($response === false, 409, 'A report is already being prepared. Please wait and try again.');

            return $response;
        }

        return $download();
    }
}
