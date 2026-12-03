<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProfileCompletionController extends Controller
{
    public function show(Request $request)
    {
        if ($request->user()->hasCompleteProfile()) {
            return to_route('dashboard');
        }

        return view('profile.complete', [
            'user' => $request->user(),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([...ProfileUpdateRequest::nameRules(),
            'department_id' => ['required', Rule::exists('departments', 'id')->where('is_active', true), ...($request->user()->department_id ? [Rule::in([$request->user()->department_id])] : [])],
            'designation' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'role' => ['prohibited'],
            'is_active' => ['prohibited'],
            'google_id' => ['prohibited'],
            'email' => ['sometimes', Rule::in([$request->user()->email])],
        ]);
        unset($data['email']);
        $data = [...$data, ...ProfileUpdateRequest::normalizeNames($data)];
        DB::transaction(function () use ($request, $data) {
            $department = Department::whereKey($data['department_id'])->lockForUpdate()->first();
            abort_unless($department?->is_active, 422, 'Select an active department.');
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->is_active, 403);
            $action = $user->hasCompleteProfile() ? 'profile.updated' : 'profile.completed';
            $before = $user->only(array_keys($data));
            $user->forceFill([...$data, 'name' => trim($data['first_name'].' '.$data['last_name']), 'profile_completed_at' => $user->profile_completed_at ?? now()])->save();
            DB::table('profile_audits')->insert([
                'user_id' => $user->id, 'action' => $action,
                'changes' => json_encode(['before' => $before, 'after' => $user->only(array_keys($data))]),
                'created_at' => now(),
            ]);
        });
        $request->user()->refresh();
        $request->session()->forget(['profile_suggested_name', 'legacy_match_tokens', 'legacy_match_profile', 'legacy_match_reset_version']);

        return to_route('dashboard');
    }
}
