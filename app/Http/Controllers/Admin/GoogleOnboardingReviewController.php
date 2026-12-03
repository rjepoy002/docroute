<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\LegacyRecordLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GoogleOnboardingReviewController extends Controller
{
    public function index()
    {
        $requests = DB::table('google_onboarding_requests as r')->leftJoin('legacy_users as l', 'l.id', '=', 'r.legacy_user_id')
            ->select('r.*', 'l.fname', 'l.mname', 'l.lname', 'l.department', 'l.designation')
            ->orderByRaw("CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('r.updated_at')->paginate(15);
        $associations = DB::table('legacy_record_associations as a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->join('legacy_users as l', 'l.id', '=', 'a.legacy_user_id')
            ->select('a.*', 'u.name', 'u.email', 'u.is_active', 'l.fname', 'l.mname', 'l.lname')->orderByDesc('a.id')->paginate(15, ['*'], 'links')->withQueryString();
        $history = DB::table('legacy_operational_audits')->whereIn('action', [
            'legacy.match_confirmed', 'legacy.link_requested', 'legacy.link_approved', 'legacy.link_rejected',
            'legacy.records_linked', 'legacy.records_unlinked', 'legacy.records_relinked', 'legacy.association_corrected',
            'legacy.link_conflict_detected',
            'onboarding.activated', 'onboarding.resumed',
        ])->orderByDesc('id')->paginate(15, ['*'], 'history')->withQueryString();
        $departments = DB::table('departments')->pluck('name', 'id');

        return view('admin.users.google-onboarding', compact('requests', 'associations', 'history', 'departments'));
    }

    public function correct(Request $request, int $association, LegacyRecordLinks $links)
    {
        $data = $request->validate($this->approvalRules());
        $links->unlink($request->user(), $association, $data);

        return back()->with('success', 'Association correction recorded.');
    }

    private function approvalRules(): array
    {
        return ['current_password' => ['required', 'string', 'max:1024'], 'evidence' => ['required', 'string', 'min:10', 'max:1000'],
            'unlink_confirmation' => ['required', 'string', 'in:UNLINK']];
    }
}
