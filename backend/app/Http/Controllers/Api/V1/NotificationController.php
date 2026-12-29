<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\NotificationFilterRequest;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Services\Notification\NotificationQueryService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationQueryService $notifications) {}

    public function index(NotificationFilterRequest $request)
    {
        $paginator = $this->notifications->list($request->validated(), $request->user());
        $paginator->setCollection($paginator->getCollection()
            ->map(fn ($n) => (new NotificationResource($n))->toArray($request)));
        return ApiResponse::success($paginator, 'Notifications retrieved successfully.');
    }

    public function unreadCount(NotificationFilterRequest $request)
    {
        $count = $this->notifications->unreadCount($request->validated(), $request->user());
        return ApiResponse::success(['unread_count' => $count], 'Unread notification count retrieved.');
    }

    public function show(Request $request, Notification $notification)
    {
        $notification = $this->notifications->findForActor($notification, $request->user());
        return ApiResponse::success(new NotificationResource($notification), 'Notification retrieved successfully.');
    }

    public function markRead(Request $request, Notification $notification)
    {
        $notification = $this->notifications->markRead($notification, $request->user());
        return ApiResponse::success(new NotificationResource($notification), 'Notification marked as read.');
    }

    public function markAllRead(NotificationFilterRequest $request)
    {
        $updated = $this->notifications->markAllRead($request->validated(), $request->user());
        return ApiResponse::success(['marked_read' => $updated], 'Notifications marked as read.');
    }

    public function destroy(Request $request, Notification $notification)
    {
        $this->notifications->destroy($notification, $request->user());
        return ApiResponse::success(null, 'Notification deleted successfully.');
    }
}
