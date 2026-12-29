<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\ReportFilterRequest;
use App\Services\Audit\ActivityLogService;
use App\Services\Report\ReportService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ActivityLogService $audit,
    ) {}

    public function overview(ReportFilterRequest $request)
    {
        $data = $this->reports->overview($request->validated(), $request->user());
        $this->audit->log($request->user()?->id, 'reports.view_overview', 'reports', null, null, $request->validated(), $request);
        return ApiResponse::success($data, 'Overview report retrieved successfully.');
    }

    public function branches(ReportFilterRequest $request)
    {
        $data = $this->reports->branchSummary($request->validated(), $request->user());
        $this->audit->log($request->user()?->id, 'reports.view_branches', 'reports', null, null, $request->validated(), $request);
        return ApiResponse::success($data, 'Branch report retrieved successfully.');
    }

    public function finance(ReportFilterRequest $request)
    {
        $data = $this->reports->financeSummary($request->validated(), $request->user());
        $this->audit->log($request->user()?->id, 'reports.view_finance', 'reports', null, null, $request->validated(), $request);
        return ApiResponse::success($data, 'Finance report retrieved successfully.');
    }

    public function employees(ReportFilterRequest $request)
    {
        $data = $this->reports->employeeReport($request->validated(), $request->user());
        $this->audit->log($request->user()?->id, 'reports.view_employees', 'reports', null, null, $request->validated(), $request);
        return ApiResponse::success($data, 'Employee report retrieved successfully.');
    }

    public function attendance(ReportFilterRequest $request)
    {
        $data = $this->reports->attendanceReport($request->validated(), $request->user());
        $this->audit->log($request->user()?->id, 'reports.view_attendance', 'reports', null, null, $request->validated(), $request);
        return ApiResponse::success($data, 'Attendance report retrieved successfully.');
    }

    public function locationActivity(ReportFilterRequest $request)
    {
        $data = $this->reports->locationActivityReport($request->validated(), $request->user());
        $this->audit->log($request->user()?->id, 'reports.view_location_activity', 'reports', null, null, $request->validated(), $request);
        return ApiResponse::success($data, 'Location activity report retrieved successfully.');
    }

    public function export(ReportFilterRequest $request, string $report): StreamedResponse
    {
        $validated = $request->validated();
        $export = $this->reports->export($report, $validated, $request->user());
        $this->audit->log($request->user()?->id, 'reports.export', 'reports', null, null, ['report' => $report] + $validated, $request);

        return response()->streamDownload(function () use ($export) {
            $handle = fopen('php://output', 'w');
            $rows = $export['rows'];
            $headers = ! empty($rows) ? array_keys($rows[0]) : ['message'];
            fputcsv($handle, $headers);
            if (empty($rows)) {
                fputcsv($handle, ['No data']);
            }
            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn ($value) => is_scalar($value) || $value === null ? $value : json_encode($value), $row));
            }
            fclose($handle);
        }, $export['filename'], [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
