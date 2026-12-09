<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LegacyLinkConflicts;
use App\Services\LegacyRecordLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LegacyLinkConflictController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['status' => 'nullable|in:unresolved,resolved,dismissed', 'search' => 'nullable|string|max:100']);
        $rows = DB::table('legacy_link_conflicts as c')->join('legacy_users as l', 'l.id', '=', 'c.legacy_user_id')
            ->join('users as r', 'r.id', '=', 'c.requester_id')->join('users as h', 'h.id', '=', 'c.holder_id')
            ->select('c.*', 'l.fname', 'l.lname', 'r.name as requester_name', 'h.name as holder_name')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('c.status', $status))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(function ($q) use ($search) {
                foreach (['l.fname', 'l.lname', 'r.name', 'h.name'] as $column) {
                    $q->orWhere($column, 'like', '%'.$search.'%');
                }
            }))->orderByDesc('c.last_detected_at')->paginate(20)->withQueryString();
        $unresolved = DB::table('legacy_link_conflicts')->where('status', 'unresolved')->count();

        return view('admin.users.legacy-conflicts.index', compact('rows', 'unresolved'));
    }

    public function show(int $conflict)
    {
        $row = DB::table('legacy_link_conflicts')->find($conflict);
        abort_if(! $row, 404);
        $legacy = DB::table('legacy_users')->find($row->legacy_user_id);
        $association = DB::table('legacy_record_associations')->find($row->association_id);
        $holder = User::with('department')->findOrFail($row->holder_id);
        $requester = User::with('department')->findOrFail($row->requester_id);
        $profile = json_decode($row->submitted_profile, true);
        $submittedDepartment = DB::table('departments')->where('id', $profile['department_id'] ?? null)->value('name');
        $history = DB::table('legacy_operational_audits')->where('subject_id', $holder->id)
            ->where('action', 'like', 'legacy.%')->orderByDesc('id')->get()
            ->filter(fn ($event) => (int) (json_decode($event->details, true)['association_id'] ?? json_decode($event->details, true)['reference'] ?? 0) === (int) $association->id);

        return view('admin.users.legacy-conflicts.show', compact('row', 'legacy', 'association', 'holder', 'requester', 'profile', 'submittedDepartment', 'history'));
    }

    public function dismiss(Request $request, int $conflict, LegacyLinkConflicts $service)
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        DB::transaction(function () use ($request, $conflict, $data, $service) {
            $row = DB::table('legacy_link_conflicts')->where('id', $conflict)->lockForUpdate()->first();
            abort_if(! $row, 404);
            if ($row->status !== 'unresolved') {
                throw ValidationException::withMessages(['reason' => 'This conflict has already been resolved.']);
            }
            $association = DB::table('legacy_record_associations')->find($row->association_id);
            DB::table('legacy_link_conflicts')->where('id', $conflict)->update([
                'status' => 'dismissed', 'resolved_at' => now(), 'resolved_by' => $request->user()->id,
                'resolution_method' => 'administrator_dismissal', 'reason' => $data['reason'],
            ]);
            $service->audit($request->user()->id, $association, 'legacy.conflict_dismissed', ['conflict_id' => $conflict, 'reason' => $data['reason']]);
        }, 3);

        return back()->with('success', 'Conflict dismissed.');
    }

    public function reset(Request $request, int $conflict, LegacyRecordLinks $links)
    {
        $data = $request->validate(['reason' => 'required|string|max:1000', 'current_password' => 'required|string|max:1024',
            'unlink_confirmation' => ['required', 'string', 'in:UNLINK']]);
        $row = DB::table('legacy_link_conflicts')->find($conflict);
        abort_if(! $row, 404);
        $links->unlink($request->user(), $row->association_id, $data + ['evidence' => $data['reason'], 'conflict_id' => $conflict]);

        $holder = User::findOrFail($row->holder_id);

        return back()->with('success', $holder->isAdmin()
            ? 'Association released.'
            : 'Association released and employee profile reset.');
    }
}
