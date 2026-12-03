<?php

namespace App\Http\Controllers;

use App\Services\LegacyRecordLinks;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LegacyRecordsController extends Controller
{
    public function unlink(Request $request, LegacyRecordLinks $links)
    {
        $request->validate(['user_id' => ['prohibited'], 'association_id' => ['prohibited'], 'legacy_user_id' => ['prohibited']]);
        if ($request->input('unlink_confirmation') !== 'UNLINK') {
            throw ValidationException::withMessages(['unlink_confirmation' => 'Type UNLINK to confirm.']);
        }
        $changed = $links->unlink($request->user());

        return back()->with('legacy_link_feedback', $changed ? 'Previous records successfully unlinked.' : 'Previous records are already unlinked.');
    }
}
