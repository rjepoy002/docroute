<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LegacyDocumentController extends Controller
{
    private const SORTS = [
        'tracking' => 'd.id_track', 'title' => 'd.title', 'author' => 'a.lname',
        'department' => 'a.department', 'date' => 'd.datecreated', 'status' => 'd.status',
    ];

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:25'],
            'status' => ['nullable', Rule::in(['open', 'closed'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $query = $this->documents();
        if (filled($filters['q'] ?? null)) {
            $term = '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $query) use ($term) {
                foreach (['d.id_track', 'd.title', 'a.name', 'a.fname', 'a.mname', 'a.lname'] as $column) {
                    $query->orWhereRaw("$column LIKE ? ESCAPE '!'", [$term]);
                }
                $sqlite = DB::connection()->getDriverName() === 'sqlite';
                $firstLast = $sqlite ? "a.fname || ' ' || a.lname" : "CONCAT_WS(' ', a.fname, a.lname)";
                $fullName = $sqlite ? "a.fname || ' ' || a.mname || ' ' || a.lname" : "CONCAT_WS(' ', a.fname, a.mname, a.lname)";
                $query->orWhereRaw("($firstLast) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("($fullName) LIKE ? ESCAPE '!'", [$term]);
            });
        }
        foreach (['department' => 'a.department', 'status' => 'd.status'] as $key => $column) {
            if (filled($filters[$key] ?? null)) {
                $query->where($column, $filters[$key]);
            }
        }
        foreach (['from' => ['>=', '00:00:00'], 'to' => ['<=', '23:59:59']] as $key => [$operator, $time]) {
            if (filled($filters[$key] ?? null)) {
                $query->where('d.datecreated', $operator, $filters[$key].' '.$time);
            }
        }

        $sort = $filters['sort'] ?? 'date';
        $direction = $filters['direction'] ?? 'desc';
        $documents = $query->orderBy(self::SORTS[$sort], $direction)->orderBy('d.id', $direction)->paginate(15)->withQueryString();
        $counts = DB::table('legacy_documents')->selectRaw("COUNT(*) AS total,
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_count,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_count")->first();
        $departments = DB::table('legacy_users')->select('department')->distinct()->orderBy('department')->pluck('department');

        return view('legacy-documents.index', compact('documents', 'counts', 'departments', 'sort', 'direction'));
    }

    public function show(string $id)
    {
        $document = $this->documents()->where('d.id', $id)->first();
        abort_if($document === null, 404);
        $logs = $this->logs()->where('l.legacy_document_id', $id)->get();
        $sharedLogs = $document->tracking_conflict
            ? $this->logs()->where('l.match_status', 'ambiguous')->where('l.id_track', $document->id_track)->get()
            : collect();

        return view('legacy-documents.show', compact('document', 'logs', 'sharedLogs'));
    }

    public function exceptions()
    {
        $logs = $this->logs()->where('l.match_status', 'orphan')->paginate(25);

        return view('legacy-documents.exceptions', compact('logs'));
    }

    private function documents(): Builder
    {
        return DB::table('legacy_documents as d')->leftJoin('legacy_users as a', 'a.id', '=', 'd.author')
            ->select('d.*', 'a.name as author_name', 'a.fname', 'a.mname', 'a.lname', 'a.department', 'a.designation');
    }

    private function logs(): Builder
    {
        return DB::table('legacy_document_logs as l')
            ->leftJoin('legacy_users as s', 's.id', '=', 'l.sender')
            ->leftJoin('legacy_users as r', 'r.id', '=', 'l.receiver')
            ->select('l.*', 's.name as sender_name', 's.fname as sender_first', 's.mname as sender_middle', 's.lname as sender_last',
                'r.name as receiver_name', 'r.fname as receiver_first', 'r.mname as receiver_middle', 'r.lname as receiver_last')
            ->orderBy('l.date')->orderBy('l.id');
    }
}
