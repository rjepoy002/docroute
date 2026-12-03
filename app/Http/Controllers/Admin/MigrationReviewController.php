<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Document;
use App\Services\LegacyMigrationReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MigrationReviewController extends Controller
{
    public function index()
    {
        $identities = DB::table('legacy_identity_mappings as m')->join('legacy_users as l', 'l.id', '=', 'm.legacy_user_id')
            ->select('l.*', 'm.state', 'm.user_id', 'm.legacy_login_enabled', 'm.legacy_credential_migrated_at')
            ->orderBy('m.legacy_user_id')->paginate(15, ['*'], 'identities_page')->withQueryString();
        $documents = Document::withEffectiveStatus('review')->with('routingProjection')->orderBy('legacy_document_id')->paginate(15, ['*'], 'documents_page')->withQueryString();

        return view('admin.migration-review.index', compact('identities', 'documents'));
    }

    public function show(Document $document, LegacyMigrationReview $review)
    {
        abort_unless($document->legacy_document_id !== null, 404);
        $archive = DB::table('legacy_documents')->find($document->legacy_document_id);
        $document->load('routingProjection');
        $logs = $review->history($document)->get();
        $shared = DB::table('legacy_document_logs as l')->leftJoin('legacy_log_resolutions as r', 'r.legacy_log_id', '=', 'l.id')
            ->where('l.match_status', 'ambiguous')->where('l.id_track', $document->original_tracking_number)
            ->whereNull('r.legacy_log_id')->orderBy('l.date')->orderBy('l.id')->get(['l.*']);
        $departments = Department::orderBy('code')->get();

        return view('admin.migration-review.show', compact('document', 'archive', 'logs', 'shared', 'departments'));
    }

    public function identity(Request $request, int $legacyId, LegacyMigrationReview $review)
    {
        $data = $request->validate($this->confirmation() + [
            'email' => ['required', 'email', 'max:255'], 'mode' => ['required', 'in:link,provision'],
            'current_password' => ['required_if:mode,provision', 'nullable', 'string', 'max:1024'],
            'verified_ownership' => ['accepted_if:mode,provision'],
        ]);
        $review->identity($request->user(), $legacyId, $data);

        return back()->with('success', 'Identity approval recorded.');
    }

    public function associate(Request $request, Document $document, LegacyMigrationReview $review)
    {
        $data = $request->validate($this->confirmation() + ['log_id' => ['required', 'integer']]);
        $review->associate($request->user(), $document, $data);

        return back()->with('success', 'Historical log association recorded.');
    }

    public function resolve(Request $request, Document $document, LegacyMigrationReview $review)
    {
        $data = $request->validate($this->confirmation() + [
            'state' => ['required', 'in:pending,received,closed'],
            'sent_log_id' => ['required', 'integer'],
            'receipt_log_id' => ['nullable', 'integer'],
            'close_log_id' => ['nullable', 'integer'],
            'from_department_id' => ['required', 'integer', 'exists:departments,id'],
            'to_department_id' => ['required', 'integer', 'exists:departments,id'],
        ]);
        $review->resolve($request->user(), $document, $data);

        return back()->with('success', 'Operational routing resolution recorded.');
    }

    private function confirmation(): array
    {
        return ['evidence' => ['required', 'string', 'min:10', 'max:1000'], 'confirm' => ['accepted']];
    }
}
