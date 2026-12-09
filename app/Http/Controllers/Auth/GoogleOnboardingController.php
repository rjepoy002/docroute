<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Department;
use App\Services\LegacyRecordLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GoogleOnboardingController extends Controller
{
    public function picker(Request $request, LegacyRecordLinks $links)
    {
        $user = $request->user();
        if ($links->connected($user)) {
            return to_route('dashboard', ['profile' => 'settings']);
        }

        $candidates = $links->claimableAccounts($user)->keyBy(fn () => Str::random(32));
        $request->session()->put('legacy_picker', [
            'user_id' => $user->id,
            'reset_version' => (int) $user->association_reset_version,
            'surname' => LegacyRecordLinks::normalize($user->last_name ?? ''),
            'tokens' => $candidates->map(fn ($account) => $account->id)->all(),
        ]);

        return view('profile.legacy-picker', [
            'candidates' => $candidates,
            'departmentNames' => Department::whereIn('code', $candidates->pluck('department')->filter()->unique())->pluck('name', 'code'),
        ])->fragmentIf($request->boolean('inline'), 'legacy-suggestions');
    }

    public function claim(Request $request, LegacyRecordLinks $links)
    {
        $user = $request->user();
        $data = $request->validate(['candidate' => ['required', 'string', 'size:32']]);
        $picker = $request->session()->get('legacy_picker', []);
        $legacyId = $picker['tokens'][$data['candidate']] ?? null;
        abort_unless(($picker['user_id'] ?? null) === $user->id && $legacyId !== null, 403);

        $status = $links->claimFromProfile($user, $legacyId, $picker['reset_version'], $picker['surname'] ?? null);
        $request->session()->forget('legacy_picker');

        if ($status === 'suggestions_changed') {
            return to_route('profile.legacy-picker')
                ->withErrors(['candidate' => 'Your last name changed. Choose from the updated suggestions.']);
        }

        return $this->linkFeedback($status, true);
    }

    public function profile(Request $request)
    {
        $identity = $this->identity($request);
        $saved = DB::table('google_onboarding_requests')->where('google_subject', $identity['subject'])
            ->where('email', $identity['email'])->where('status', 'pending')->first();
        $canResume = $saved !== null && ($saved->user_id === null || (int) $saved->user_id === ($identity['user_id'] ?? null));
        $profile = $request->session()->get('legacy_match_profile', $canResume ? json_decode($saved->profile, true) : ($identity['profile'] ?? []));
        $departments = Department::where('is_active', true)->orderBy('code')->get();
        $pending = DB::table('google_onboarding_requests')->where('google_subject', $identity['subject'])
            ->where('email', $identity['email'])->value('status');

        return view('auth.google-onboarding.profile', compact('identity', 'profile', 'departments', 'pending', 'canResume'));
    }

    public function find(Request $request, LegacyRecordLinks $links)
    {
        $identity = $this->identity($request);
        $fields = $request->validate(ProfileUpdateRequest::nameRules() + [
            'designation' => ['required', 'string', 'max:120'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'email' => ['prohibited'], 'google_id' => ['prohibited'], 'role' => ['prohibited'],
        ]);
        $profile = ProfileUpdateRequest::normalizeNames($fields) + [
            'designation' => $fields['designation'], 'department_id' => (int) $fields['department_id'],
        ];
        foreach (['first_name', 'last_name', 'designation'] as $field) {
            $profile[$field] = trim(preg_replace('/\s+/u', ' ', $profile[$field]) ?? $profile[$field]);
        }
        $candidates = $links->candidates($profile, $identity['user_id'] ?? null);
        $ambiguous = $candidates->count() > 5;
        $tokens = [];
        if (! $ambiguous) {
            foreach ($candidates as $candidate) {
                $tokens[Str::random(32)] = $candidate->id;
            }
        }
        $request->session()->put(['legacy_match_profile' => $profile, 'legacy_match_tokens' => $tokens,
            'legacy_match_ambiguous' => $ambiguous, 'legacy_match_reset_version' => (int) ($request->user()?->association_reset_version ?? 0)]);

        return to_route($request->user() ? 'profile.legacy-match.results' : 'onboarding.matches');
    }

    public function matches(Request $request, LegacyRecordLinks $links)
    {
        $identity = $this->identity($request);
        $profile = $request->session()->get('legacy_match_profile');
        $tokens = $request->session()->get('legacy_match_tokens');
        if (! is_array($profile) || ! is_array($tokens)) {
            return to_route($request->user() ? 'profile.legacy-match' : 'onboarding.profile');
        }
        $ids = array_flip($tokens);
        $candidates = $links->candidates($profile, $identity['user_id'] ?? null)->filter(fn ($row) => isset($ids[$row->id]));

        return view('auth.google-onboarding.matches', [
            'identity' => $identity, 'candidates' => $candidates->map(fn ($row) => [
                'employee' => $row, 'token' => $ids[$row->id],
            ]),
            'ambiguous' => $request->session()->get('legacy_match_ambiguous', false),
            'departmentNames' => Department::pluck('name', 'code'),
        ]);
    }

    public function confirm(Request $request, LegacyRecordLinks $links)
    {
        $identity = $this->identity($request);
        $data = $request->validate(['candidate' => ['nullable', 'string', 'size:32']]);
        $profile = $request->session()->get('legacy_match_profile');
        $tokens = $request->session()->get('legacy_match_tokens');
        abort_unless(is_array($profile) && is_array($tokens), 403);
        $token = $data['candidate'] ?? null;
        abort_unless($token === null || array_key_exists($token, $tokens), 403);
        if ($request->user()) {
            $identity['reset_version'] = (int) $request->session()->get('legacy_match_reset_version', 0);
        }

        return $this->finish($request, $links->confirm($identity, $profile, $token === null ? null : (int) $tokens[$token]));
    }

    public function resume(Request $request, LegacyRecordLinks $links)
    {
        return $this->finish($request, $links->confirm($this->identity($request), [], null, resume: true));
    }

    private function finish(Request $request, array $result)
    {
        if (! $request->user()) {
            Auth::login($result['user']);
            $request->session()->regenerate(true);
        }
        $request->session()->forget(['google_onboarding', 'legacy_match_profile', 'legacy_match_tokens', 'legacy_match_ambiguous', 'url.intended']);
        return $this->linkFeedback($result['association_status'], $result['attempted_link']);
    }

    private function linkFeedback(?string $status, bool $attempted)
    {
        if (in_array($status, ['linked', 'confirmed'], true)) {
            return to_route('dashboard')->with('legacy_link_feedback', 'Previous records successfully linked.');
        }
        if ($status === 'conflict') {
            return to_route('dashboard', ['profile' => 'settings'])->with('legacy_link_feedback',
                'That previous account is already linked to another user. The system administrator has been notified of this account linking conflict.');
        }
        if ($status === 'unlink_required') {
            return to_route('dashboard', ['profile' => 'settings'])->with('legacy_link_feedback',
                'Unlink your current previous account before linking a different one.');
        }
        if ($attempted) {
            return to_route('dashboard', ['profile' => 'settings'])
                ->with('legacy_link_feedback', 'The selected previous account is unavailable. You can continue using DocRoute.');
        }

        return to_route('dashboard');
    }

    private function identity(Request $request): array
    {
        if ($user = $request->user()) {
            abort_unless($user->is_active && ! $user->isAdmin() && $user->hasCompleteProfile() && $user->google_id && $user->email_verified_at, 403);

            return [
                'subject' => $user->google_id, 'email' => mb_strtolower(trim($user->email)), 'user_id' => $user->id,
                'profile' => $user->only('first_name', 'last_name', 'middle_initial', 'department_id', 'designation'),
            ];
        }

        $identity = $request->session()->get('google_onboarding');
        if (! is_array($identity) || ($identity['expires_at'] ?? 0) <= now()->timestamp) {
            $request->session()->forget(['google_onboarding', 'legacy_match_profile', 'legacy_match_tokens']);
            abort(403, 'Sign in with Google again to continue.');
        }

        return $identity;
    }
}
