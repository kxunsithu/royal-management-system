<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\CheckInAttendanceRequest;
use App\Http\Requests\Attendance\CheckOutAttendanceRequest;
use App\Http\Requests\Attendance\StoreAttendanceRequest;
use App\Http\Requests\Attendance\UpdateAttendanceRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Services\Attendance\AttendanceService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(Request $request)
    {
        $filters = $request->only(['user_id', 'branch_id', 'status', 'from', 'to', 'per_page']);
        $paginator = $this->attendance->list($filters, $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($a) => (new AttendanceResource($a))->toArray($request)));
        return ApiResponse::success($paginator, 'Attendance records retrieved successfully.');
    }

    public function show(Request $request, Attendance $attendance)
    {
        $attendance = $this->attendance->findForActor($attendance, $request->user());
        return ApiResponse::success(new AttendanceResource($attendance), 'Attendance record retrieved successfully.');
    }

    public function checkIn(CheckInAttendanceRequest $request)
    {
        $record = $this->attendance->checkIn($request->validated(), $request);
        return ApiResponse::success(new AttendanceResource($record), 'Checked in successfully.', 201);
    }

    public function checkOut(CheckOutAttendanceRequest $request, Attendance $attendance)
    {
        $record = $this->attendance->checkOut($attendance, $request->validated(), $request);
        return ApiResponse::success(new AttendanceResource($record), 'Checked out successfully.');
    }

    public function store(StoreAttendanceRequest $request)
    {
        $record = $this->attendance->store($request->validated(), $request);
        return ApiResponse::success(new AttendanceResource($record), 'Attendance record created successfully.', 201);
    }

    public function update(UpdateAttendanceRequest $request, Attendance $attendance)
    {
        $record = $this->attendance->update($attendance, $request->validated(), $request);
        return ApiResponse::success(new AttendanceResource($record), 'Attendance record updated successfully.');
    }

    public function destroy(Request $request, Attendance $attendance)
    {
        $this->attendance->destroy($attendance, $request);
        return ApiResponse::success(null, 'Attendance record deleted successfully.');
    }
}
