<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class LegacyNotificationController extends Controller
{
    public static function visible(User $user)
    {
        return $user->notifications()->when(! $user->isAdmin(), fn ($q) => $q->where('type', '!=', 'legacy.admin_conflict'));
    }

    public function index(Request $request)
    {
        $notifications = self::visible($request->user())->paginate(20);

        return view('profile.legacy-notifications', compact('notifications'));
    }

    public function read(Request $request, string $notification)
    {
        self::visible($request->user())->whereKey($notification)->firstOrFail()->markAsRead();

        return back();
    }
}
