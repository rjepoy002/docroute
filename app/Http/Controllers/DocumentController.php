<?php

namespace App\Http\Controllers;

use App\Http\Requests\Documents\DocumentActionRequest;
use App\Http\Requests\Documents\SendDocumentRequest;
use App\Models\Department;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\LegacyMigrationReview;
use App\Services\LegacyRecordLinks;
use App\Services\LegacyRoutingEvidence;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DocumentController extends Controller
{
    public function index(Request $request, string $folder = 'all'): View
    {
        Gate::authorize('viewAny', Document::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:pending,received,returned,closed,review'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_merge(['nullable', 'date_format:Y-m-d'], $request->filled('from') ? ['after_or_equal:from'] : []),
        ]);
        $query = Document::query()->with(['creator', 'currentRoute.sender', 'currentRoute.recipient', 'currentRoute.fromDepartment', 'currentRoute.toDepartment',
            'routingProjection' => fn ($projection) => $projection->withHolder()]);
        if (in_array($folder, ['incoming', 'outgoing', 'pending', 'unseen'], true)) {
            $query->queue($request->user(), $folder);
        } else {
            $query->visibleTo($request->user())->when($folder === 'historical', fn ($archive) => $archive->whereNotNull('legacy_document_id'));
        }
        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($query) => $query->where('tracking_number', 'like', $term)
                ->orWhere('original_tracking_number', 'like', $term)->orWhere('title', 'like', $term)
                ->orWhereHas('creator', fn ($creator) => $creator->where('name', 'like', $term)
                    ->orWhere('first_name', 'like', $term)->orWhere('last_name', 'like', $term))
                ->orWhereExists($this->legacyAuthor()->where(fn ($author) => $author
                    ->where('historic_author.name', 'like', $term)->orWhere('historic_author.fname', 'like', $term)
                    ->orWhere('historic_author.lname', 'like', $term))));
        }
        if (! empty($filters['status'])) {
            $query->withEffectiveStatus($filters['status']);
        }
        if (! empty($filters['department_id'])) {
            $code = Department::whereKey($filters['department_id'])->value('code');
            $query->where(fn ($query) => $query->whereHas('currentRoute', fn ($route) => $route->where('to_department_id', $filters['department_id']))
                ->orWhereExists($this->legacyAuthor()->where('historic_author.department', $code)));
        }
        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'], 'Asia/Manila')->startOfDay()->utc());
        }
        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'], 'Asia/Manila')->endOfDay()->utc());
        }

        return view('documents.index', [
            'documents' => $query->latest('updated_at')->orderByDesc('id')->paginate(15)->withQueryString(),
            'departments' => Department::orderBy('name')->get(['id', 'code', 'name']), 'folder' => $folder,
        ]);
    }

    private function legacyAuthor(): Builder
    {
        return DB::table('legacy_documents as historic_document')
            ->join('legacy_users as historic_author', 'historic_author.id', '=', 'historic_document.author')
            ->whereColumn('historic_document.id', 'documents.legacy_document_id');
    }

    public function create(): View
    {
        Gate::authorize('create', Document::class);

        return view('documents.create', $this->destinations());
    }

    public function store(SendDocumentRequest $request, DocumentWorkflow $workflow): RedirectResponse
    {
        $document = $workflow->create($request->user(), $request->validated());

        return to_route('documents.show', $document)->with('success', 'Document sent. Tracking number: '.$document->tracking_number);
    }

    public function show(Request $request, Document $document, DocumentWorkflow $workflow, LegacyMigrationReview $legacy): View
    {
        $document = $workflow->view($request->user(), $document);
        $document->load(['creator', 'currentRoute.sender', 'currentRoute.recipient', 'currentRoute.fromDepartment', 'currentRoute.toDepartment', 'events',
            'routingProjection' => fn ($projection) => $projection->withHolder()]);

        $timeline = $document->events->map(fn ($event) => ['date' => $event->created_at, 'event' => $event]);
        $archive = null;
        if ($document->legacy_document_id !== null) {
            $archive = DB::table('legacy_documents as d')->join('legacy_users as u', 'u.id', '=', 'd.author')
                ->where('d.id', $document->legacy_document_id)->first(['d.status', 'u.department']);
            $timeline = $legacy->history($document)->get()->map(fn ($log) => ['date' => LegacyRoutingEvidence::utc($log->date), 'log' => $log])
                ->concat($timeline)->sortBy(fn ($entry) => $entry['date']->timestamp);
        }

        $association = $document->current_route_id === null && $document->routingProjection?->holder_id
            ? LegacyRecordLinks::routingAssociation($request->user())->where('a.legacy_user_id', $document->routingProjection->holder_id)->value('a.id')
            : null;

        return view('documents.show', compact('document', 'timeline', 'archive', 'association')
            + (Gate::allows('forward', $document) || ($association && in_array($document->effectiveStatus(), ['received', 'returned'], true)) ? $this->destinations() : []));
    }

    public function continueHistorical(Request $request, Document $document, string $action, DocumentWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'association_id' => ['required', 'integer', 'min:1'],
            'remarks' => [$action === 'close' ? 'required' : 'nullable', 'string', 'max:5000'],
            'reason' => [$action === 'decline' ? 'required' : 'prohibited', 'string', 'max:5000'],
            'title' => [$action === 'forward' ? 'nullable' : 'prohibited', 'string', 'max:255'],
            'recipient_id' => [$action === 'forward' ? 'required' : 'prohibited', 'integer', 'min:1'],
            'department_id' => [$action === 'forward' ? 'required' : 'prohibited', 'integer', 'min:1'],
        ]);
        $workflow->continueHistorical($request->user(), $document, $action, $data);

        return to_route($action === 'decline' ? 'documents.incoming' : 'documents.show', $action === 'decline' ? [] : [$document])
            ->with('success', match ($action) {
                'receive' => 'Document received.',
                'decline' => 'Document declined and returned to the previous sender.',
                'forward' => 'Document forwarded.',
                'close' => 'Document closed.',
            });
    }

    public function receive(DocumentActionRequest $request, Document $document, DocumentWorkflow $workflow): RedirectResponse
    {
        return $this->act($request, $document, $workflow, 'receive');
    }

    public function decline(DocumentActionRequest $request, Document $document, DocumentWorkflow $workflow): RedirectResponse
    {
        return $this->act($request, $document, $workflow, 'decline');
    }

    public function forward(SendDocumentRequest $request, Document $document, DocumentWorkflow $workflow): RedirectResponse
    {
        $workflow->transition($request->user(), $document, 'forward', $request->validated());

        return to_route('documents.show', $document)->with('success', 'Document forwarded.');
    }

    public function close(DocumentActionRequest $request, Document $document, DocumentWorkflow $workflow): RedirectResponse
    {
        return $this->act($request, $document, $workflow, 'close');
    }

    private function act(DocumentActionRequest $request, Document $document, DocumentWorkflow $workflow, string $action): RedirectResponse
    {
        $workflow->transition($request->user(), $document, $action, $request->validated());

        return to_route('documents.show', $document)->with('success', match ($action) {
            'receive' => 'Document received.',
            'decline' => 'Document declined and returned to the previous sender.',
            'close' => 'Document closed.',
        });
    }

    private function destinations(): array
    {
        return [
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'recipients' => User::where('is_active', true)->whereHas('department', fn ($query) => $query->where('is_active', true))->orderBy('name')->get(['id', 'name', 'department_id']),
        ];
    }
}
