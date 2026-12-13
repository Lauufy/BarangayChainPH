<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    // List page (All / Unread, 10 per page).
    public function index(Request $request): View
    {
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';

        if (! $request->boolean('full')) {
            return view('admin.notifications.index', ['filter' => $filter, 'fullPage' => false]);
        }

        return view('admin.notifications.index', [
            'filter' => $filter,
            'fullPage' => true,
            'listData' => $this->listData($request),
        ]);
    }

    public function section(Request $request): View
    {
        return view('admin.notifications.partials.list', $this->listData($request));
    }

    private function listData(Request $request): array
    {
        $user = $request->user();
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';

        $query = $filter === 'unread'
            ? $user->adminNotifications()->unread()
            : $user->adminNotifications();

        return [
            'notifications' => $query->paginate(10)->withQueryString(),
            'unreadCount' => $user->adminNotifications()->unread()->count(),
            'filter' => $filter,
        ];
    }

    public function read(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $notification = $request->user()->adminNotifications()->findOrFail($id);
        $notification->markAsRead();

        if ($request->boolean('open')) {
            return redirect()->to(($notification->data['url'] ?? null) ?: route('admin.notifications.index'));
        }

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : back();
    }

    // Mark ALL unread as read.
    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->adminNotifications()->unread()->get()->markAsRead();

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : back();
    }
}
