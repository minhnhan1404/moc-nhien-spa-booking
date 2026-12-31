<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $business = Business::query()->firstOrFail();
        $timezone = $business->timezone ?: 'Asia/Ho_Chi_Minh';
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';

        $notifications = AdminNotification::query()
            ->where('business_id', $business->id)
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at_utc'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AdminNotification $n): array => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'body' => $n->body,
                'target_url' => AdminNotification::sanitizeTargetUrl($n->target_url),
                'is_read' => $n->read_at_utc !== null,
                'at_local' => $n->created_at
                    ? CarbonImmutable::instance($n->created_at)->setTimezone($timezone)->format('H:i d/m/Y')
                    : '',
            ]);

        return Inertia::render('Admin/Notifications/Index', [
            'notifications' => $notifications,
            'filter' => $filter,
        ]);
    }

    public function markRead(Request $request, AdminNotification $notification): RedirectResponse
    {
        if ($notification->read_at_utc === null) {
            $notification->update([
                'read_at_utc' => CarbonImmutable::now('UTC'),
                'read_by_user_id' => $request->user()?->id,
            ]);
        }

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();

        AdminNotification::query()
            ->where('business_id', $business->id)
            ->whereNull('read_at_utc')
            ->update([
                'read_at_utc' => CarbonImmutable::now('UTC'),
                'read_by_user_id' => $request->user()?->id,
            ]);

        return back()->with('success', 'Đã đánh dấu tất cả thông báo là đã đọc.');
    }
}
