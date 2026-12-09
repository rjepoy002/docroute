<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\LegacyRoutingProjection;
use App\Models\User;
use App\Support\DocumentOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DocumentOverview $documents): View
    {
        $organizationDocuments = DB::table('documents as d')->leftJoin('document_routes as r', 'r.id', '=', 'd.current_route_id')
            ->leftJoin('legacy_routing_projections as p', 'p.document_id', '=', 'd.id')
            ->selectRaw("COUNT(*) as total,
                SUM(CASE WHEN r.status IN ('pending', 'received') OR (r.id IS NULL AND p.state IN ('pending','received','returned')) THEN 1 ELSE 0 END) as open_count,
                SUM(CASE WHEN r.status = 'closed' OR (r.id IS NULL AND (p.state = 'closed' OR (p.state IS NULL AND d.legacy_state = 'closed'))) THEN 1 ELSE 0 END) as closed_count,
                SUM(CASE WHEN r.id IS NULL AND (p.state = 'unresolved' OR (p.state IS NULL AND d.legacy_state = 'review')) THEN 1 ELSE 0 END) as review_count")->first();
        $routing = LegacyRoutingProjection::withHolder()
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('documents')
                ->whereColumn('documents.id', 'legacy_routing_projections.document_id')->whereNull('documents.current_route_id'))
            ->whereIn('legacy_routing_projections.state', LegacyRoutingProjection::OUTSTANDING)
            ->select(['legacy_routing_projections.state'])
            ->selectRaw('COUNT(*) AS total, COUNT(employee.id) AS linked, SUM(CASE WHEN holder.status = ? THEN 1 ELSE 0 END) AS source_inactive', ['Inactive'])
            ->groupBy('legacy_routing_projections.state')->get()->keyBy('state');

        return view('admin.dashboard', [
            'totalUsers' => User::count(),
            'activeUsers' => User::where('is_active', true)->count(),
            'totalDepartments' => Department::count(),
            'awaitingIdentity' => DB::table('legacy_identity_mappings')->where('state', 'unverified')->count(),
            'organizationDocuments' => $organizationDocuments,
            'historicalRouting' => $routing,
            'documentCounts' => $documents->forUser($request->user()),
            'urgentAwaitingAction' => $documents->urgentAwaitingActionForUser($request->user()),
            'historicalCounts' => $documents->historicalForUser($request->user()),
            'recentDocuments' => $documents->recentForUser($request->user()),
        ]);
    }
}
