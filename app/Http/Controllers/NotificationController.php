<?php

namespace App\Http\Controllers;

use App\Services\AppNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /** Notification history: everything received, newest first, filterable. */
    public function index(Request $request): View
    {
        $category = array_key_exists((string) $request->get('category'), AppNotifier::CATEGORIES) ? $request->get('category') : null;
        $unreadOnly = $request->boolean('unread');

        $notifications = $request->user()->notifications()
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))
            ->when($category, fn ($q) => $q->where('data->category', $category))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $unreadCount = $request->user()->unreadNotifications()->count();

        return view('notifications.index', compact('notifications', 'category', 'unreadOnly', 'unreadCount'));
    }

    public function read(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $url = $notification->data['url']
            ?? (isset($notification->data['work_order_id']) ? route('work-orders.show', $notification->data['work_order_id']) : null)
            ?? route('notifications.index');

        return redirect($url);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}
