<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\Department;
use App\Models\User;
use App\Services\ManageAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'transition' => ['nullable', 'in:legacy,pending,verified,google,inactive,review'],
            'previous' => ['nullable', 'in:linked,unlinked,conflict,incomplete'],
        ]);
        $search = $filters['search'] ?? '';
        $transition = $filters['transition'] ?? null;
        $enabled = DB::table('legacy_identity_mappings')->where('legacy_login_enabled', true)->select('user_id');
        $pending = DB::table('pending_transition_emails')->where('expires_at', '>', now())->select('user_id');
        $linked = DB::table('legacy_record_associations')->whereIn('status', ['linked', 'confirmed'])->select('reserved_user_id');
        $conflicts = DB::table('legacy_link_conflicts')->where('status', 'unresolved');
        $users = User::with('department')->select('users.*')
            ->selectSub((clone $linked)->whereColumn('reserved_user_id', 'users.id'), 'previous_linked')
            ->selectSub((clone $conflicts)->selectRaw('COUNT(*)')
                ->where(fn ($q) => $q->whereColumn('requester_id', 'users.id')->orWhereColumn('holder_id', 'users.id')), 'previous_conflicts')
            ->selectSub((clone $enabled)->whereColumn('user_id', 'users.id'), 'legacy_enabled')
            ->selectSub((clone $pending)->whereColumn('user_id', 'users.id'), 'email_pending')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhereHas('department', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))));
        match ($transition) {
            'legacy' => $users->whereIn('users.id', $enabled),
            'pending' => $users->whereIn('users.id', $pending),
            'verified' => $users->whereNotNull('email_verified_at')->where('email', 'not like', '%.invalid'),
            'google' => $users->whereNotNull('google_id'),
            'inactive' => $users->where('is_active', false),
            'review' => $users->where('email', 'like', '%.invalid')->whereNotIn('users.id', $enabled),
            default => null,
        };
        match ($filters['previous'] ?? null) {
            'linked' => $users->whereIn('users.id', $linked),
            'unlinked' => $users->whereNotIn('users.id', (clone $linked)->whereNotNull('reserved_user_id')),
            'conflict' => $users->whereExists((clone $conflicts)->where(fn ($q) => $q
                ->whereColumn('requester_id', 'users.id')->orWhereColumn('holder_id', 'users.id'))),
            'incomplete' => $users->where(fn ($q) => $q->whereNull('profile_completed_at')->orWhereNull('department_id')
                ->orWhereRaw("TRIM(name) = ''")->orWhereNull('designation')->orWhereRaw("TRIM(designation) = ''")),
            default => null,
        };
        $users = $users->orderBy('name')->paginate(15)->withQueryString();

        return view('admin.users.index', compact('users', 'search', 'transition'));
    }

    public function create()
    {
        return view('admin.users.form', ['user' => new User(['role' => 'employee', 'is_active' => true]), 'departments' => Department::where('is_active', true)->orderBy('name')->get()]);
    }

    public function store(UserRequest $request, ManageAccounts $accounts)
    {
        $accounts->save($request->user(), $request->validated());

        return to_route('admin.users.index')->with('success', 'Account created.');
    }

    public function edit(User $user)
    {
        $previousAssociations = DB::table('legacy_record_associations as a')->join('legacy_users as l', 'l.id', '=', 'a.legacy_user_id')
            ->where('a.user_id', $user->id)->orderByDesc('a.id')->get(['a.status', 'a.linked_at', 'a.unlinked_at', 'l.fname', 'l.mname', 'l.lname']);
        $previousConflicts = DB::table('legacy_link_conflicts')->where('status', 'unresolved')
            ->where(fn ($q) => $q->where('requester_id', $user->id)->orWhere('holder_id', $user->id))->get();
        $identity = DB::table('legacy_identity_mappings as m')->join('legacy_users as l', 'l.id', '=', 'm.legacy_user_id')
            ->where('m.user_id', $user->id)->first(['m.*', 'l.username', 'l.status', 'l.isgroup']);
        $pending = DB::table('pending_transition_emails')->where('user_id', $user->id)->where('expires_at', '>', now())->value('email');

        return view('admin.users.form', ['user' => $user, 'identity' => $identity, 'pending' => $pending,
            'previousAssociations' => $previousAssociations, 'previousConflicts' => $previousConflicts,
            'departments' => Department::where(fn ($query) => $query->where('is_active', true)->orWhere('id', $user->department_id))->orderBy('name')->get()]);
    }

    public function update(UserRequest $request, User $user, ManageAccounts $accounts)
    {
        $accounts->save($request->user(), $request->validated(), $user);

        return to_route('admin.users.index')->with('success', 'Account updated.');
    }

    public function password(Request $request, User $user)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        DB::transaction(function () use ($request, $user, $data) {
            $users = User::orderBy('id')->lockForUpdate()->get();
            $actor = $users->firstWhere('id', $request->user()->id);
            abort_unless($actor?->isAdmin() && $actor->is_active, 403);
            if (! Hash::check($data['current_password'], $actor->password)) {
                throw ValidationException::withMessages(['current_password' => 'Password confirmation failed.']);
            }
            $account = $users->firstWhere('id', $user->id);
            abort_unless($account, 404);
            abort_if(str_ends_with($account->email, '@docroute.invalid'), 403);
            $account->password = $data['password'];
            $account->setRememberToken(Str::random(60));
            $account->save();
            \Illuminate\Support\Facades\Password::broker()->deleteToken($account);
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table'))->where('user_id', $account->id)->delete();
            }
        }, 3);

        return to_route('admin.users.edit', $user)->with('success', 'Password updated. Existing sessions will require login again.');
    }
}
