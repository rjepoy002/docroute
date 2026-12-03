<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LegacyAuthentication;
use App\Services\TransitionEmail;
use Illuminate\Http\Request;

class LegacyTransitionController extends Controller
{
    public function eligibility(Request $request, User $user, LegacyAuthentication $authentication)
    {
        $data = $request->validate($this->approvalRules() + ['enabled' => ['required', 'boolean']]);
        $authentication->eligibility($request->user(), $user, (bool) $data['enabled'], $data['evidence'], $data['current_password']);

        return back()->with('success', 'Legacy sign-in eligibility updated.');
    }

    public function register(Request $request, TransitionEmail $transition)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'current_password' => ['required', 'string', 'max:1024']]);
        $sent = $transition->register($request->user(), $data['email'], $data['current_password']);

        return back()->with('transition_status', $sent
            ? 'Check your email and enter the verification code in Profile Settings.'
            : 'Your email is pending. Contact an administrator to verify ownership.');
    }

    public function verify(Request $request, TransitionEmail $transition)
    {
        $data = $request->validate(['verification_code' => ['required', 'regex:/\A[0-9a-f]{48}\z/']]);
        $transition->verify($request->user(), $data['verification_code']);
        $request->session()->regenerate();

        return back()->with('transition_status', 'Email verified. Use your email address to sign in.');
    }

    public function assist(Request $request, User $user, TransitionEmail $transition)
    {
        $data = $request->validate($this->approvalRules() + ['email' => ['required', 'email', 'max:255']]);
        $transition->assist($request->user(), $user, $data['email'], $data['evidence'], $data['current_password']);

        return back()->with('success', 'Email ownership verification recorded.');
    }

    private function approvalRules(): array
    {
        return ['current_password' => ['required', 'string', 'max:1024'], 'evidence' => ['required', 'string', 'min:10', 'max:1000'], 'confirm' => ['accepted']];
    }
}
