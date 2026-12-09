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
use App\Support\DocumentDescriptionLinks;
use App\Support\DocumentOverview;
use App\Support\DocumentPriority;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DocumentController extends Controller
{
    private const LIST_ROUTES = [
        'incoming' => 'Incoming',
        'outgoing' => 'Outgoing',
        'pending' => 'Pending',
        'unseen' => 'Unseen',
        'index' => 'All Documents',
        'historical' => 'Historical Records',
    ];

    private const SORTS = [
        'activity' => ['updated_at', 'desc'],
        'newest' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
        'title_asc' => ['title', 'asc'],
        'title_desc' => ['title', 'desc'],
        'priority_highest' => ['priority', 'desc'],
        'priority_lowest' => ['priority', 'asc'],
    ];

    public function index(Request $request, string $folder = 'all'): View
    {
        Gate::authorize('viewAny', Document::class);
        $filters = $request->validate($this->listRules($request->query()));
        $query = Document::query()->with(['creator.department', 'currentRoute.sender', 'currentRoute.recipient', 'currentRoute.fromDepartment', 'currentRoute.toDepartment',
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
        if (! empty($filters['priority'])) {
            $query->withPriority(DocumentPriority::from($filters['priority']));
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

        $sort = $filters['sort'] ?? 'priority_highest';
        $pageSize = (int) ($filters['per_page'] ?? 25);
        [$column, $direction] = self::SORTS[$sort];
        if ($column === 'priority') {
            $query->orderByPriority($direction === 'desc');
        } else {
            $query->orderBy($column, $direction)->orderBy('id', $direction);
        }

        $documents = $query->paginate($pageSize)->appends($filters);
        if ($documents->currentPage() > $documents->lastPage()) {
            $documents = $query->paginate($pageSize, ['*'], 'page', $documents->lastPage())->appends($filters);
        }
        $user = $request->user();
        $documentCounts = app(DocumentOverview::class)->forUser($user);
        $unseenIds = $folder === 'unseen' ? $documents->pluck('id')->all() : [];
        if ($folder !== 'unseen' && $documentCounts['unseen'] > 0 && $documents->isNotEmpty()) {
            $unseenIds = Document::queue($user, 'unseen')->whereKey($documents->pluck('id'))->pluck('id')->all();
        }

        return view('documents.index', [
            'documents' => $documents, 'filters' => $filters, 'sort' => $sort, 'pageSize' => $pageSize,
            'documentCounts' => $documentCounts, 'unseenIds' => array_fill_keys($unseenIds, true),
            'departments' => Department::orderBy('name')->get(['id', 'code', 'name']), 'folder' => $folder,
        ]);
    }

    private function listRules(array $input): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:pending,received,returned,closed,review'],
            'priority' => ['nullable', Rule::enum(DocumentPriority::class)],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_merge(['nullable', 'date_format:Y-m-d'], filled($input['from'] ?? null) ? ['after_or_equal:from'] : []),
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
        ];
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

        return view('documents.create', $this->destinations(includeProfileNames: true));
    }

    public function store(SendDocumentRequest $request, DocumentWorkflow $workflow): RedirectResponse|JsonResponse
    {
        $document = $workflow->create($request->user(), $request->validated());

        $request->session()->flash('success', 'Document sent. Tracking number: '.$document->tracking_number);

        return $request->expectsJson()
            ? response()->json(['redirect' => route('documents.show', $document)])
            : to_route('documents.show', $document);
    }

    public function show(Request $request, Document $document, DocumentWorkflow $workflow, LegacyMigrationReview $legacy): View
    {
        $document = $workflow->view($request->user(), $document);
        $document->load(['creator.department', 'currentRoute.sender', 'currentRoute.recipient', 'currentRoute.fromDepartment', 'currentRoute.toDepartment', 'events', 'attachments',
            'routingProjection' => fn ($projection) => $projection->withHolder()]);

        $timeline = $document->events->map(fn ($event) => ['date' => $event->created_at, 'event' => $event]);
        $archive = null;
        if ($document->legacy_document_id !== null) {
            $archive = DB::table('legacy_documents as d')->join('legacy_users as u', 'u.id', '=', 'd.author')
                ->where('d.id', $document->legacy_document_id)->first(['d.status', 'u.department']);
            $timeline = $legacy->history($document)->get()->map(fn ($log) => ['date' => $this->legacyTimelineDate($log->date), 'log' => $log])
                ->concat($timeline)->sortBy(fn ($entry) => $entry['date']?->timestamp ?? PHP_INT_MAX);
        }

        $association = $document->current_route_id === null && $document->routingProjection?->holder_id
            ? LegacyRecordLinks::routingAssociation($request->user())->where('a.legacy_user_id', $document->routingProjection->holder_id)->value('a.id')
            : null;

        $return = $this->listReturn($request);
        $returnTo = $return['url'] ?? route('documents.index');
        $documentOrigin = $return['category'] ?? 'index';
        $originLabel = self::LIST_ROUTES[$documentOrigin];
        $returnContext = $return ? ['return_to' => $returnTo] : [];
        $links = DocumentDescriptionLinks::from($document->description);

        return view('documents.show', compact('document', 'timeline', 'archive', 'association', 'returnTo', 'documentOrigin', 'originLabel', 'returnContext', 'links')
            + (Gate::allows('forward', $document) || ($association && in_array($document->effectiveStatus(), ['received', 'returned'], true)) ? $this->destinations() : []));
    }

    private function legacyTimelineDate(?string $date): ?Carbon
    {
        if ($date === null || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date)) {
            return null;
        }

        $local = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date, new \DateTimeZone('Asia/Taipei'));
        if (! $local || $local->format('Y-m-d H:i:s') !== $date || str_starts_with($date, '0000-')) {
            return null;
        }

        return Carbon::instance($local)->utc();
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

        $return = $this->listReturn($request);
        $response = $action === 'decline'
            ? redirect()->to($return['url'] ?? route('documents.incoming'))
            : $this->trackingRedirect($request, $document);

        return $response->with('success', match ($action) {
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

        return $this->trackingRedirect($request, $document)->with('success', 'Document forwarded.');
    }

    public function close(DocumentActionRequest $request, Document $document, DocumentWorkflow $workflow): RedirectResponse
    {
        return $this->act($request, $document, $workflow, 'close');
    }

    private function act(DocumentActionRequest $request, Document $document, DocumentWorkflow $workflow, string $action): RedirectResponse
    {
        $workflow->transition($request->user(), $document, $action, $request->validated());

        return $this->trackingRedirect($request, $document)->with('success', match ($action) {
            'receive' => 'Document received.',
            'decline' => 'Document declined and returned to the previous sender.',
            'close' => 'Document closed.',
        });
    }

    private function listReturn(Request $request): ?array
    {
        $url = $request->query('return_to');
        if (! is_string($url) || strlen($url) > 2048 || ! str_starts_with($url, '/')
            || str_starts_with($url, '//') || str_contains($url, '\\') || preg_match('/[[:cntrl:] ]/', $url)) {
            return null;
        }
        $parts = parse_url($url);
        if ($parts === false || isset($parts['fragment'])) {
            return null;
        }
        foreach (array_keys(self::LIST_ROUTES) as $name) {
            if (($parts['path'] ?? null) !== parse_url(route('documents.'.$name), PHP_URL_PATH)) {
                continue;
            }
            parse_str($parts['query'] ?? '', $input);
            $rules = $this->listRules($input) + ['page' => ['nullable', 'integer', 'min:1']];
            $validator = Validator::make($input, $rules);
            if (array_diff_key($input, $rules) || $validator->fails()) {
                return null;
            }

            return [
                'url' => route('documents.'.$name, $validator->validated(), false),
                'category' => $name,
            ];
        }

        return null;
    }

    private function trackingRedirect(Request $request, Document $document): RedirectResponse
    {
        $return = $this->listReturn($request);

        return to_route('documents.show', ['document' => $document] + ($return ? ['return_to' => $return['url']] : []));
    }

    private function destinations(bool $includeProfileNames = false): array
    {
        $recipientColumns = ['id', 'name', 'department_id'];
        if ($includeProfileNames) {
            $recipientColumns = [...$recipientColumns, 'first_name', 'middle_initial', 'last_name'];
        }

        return [
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'recipients' => User::where('is_active', true)->whereHas('department', fn ($query) => $query->where('is_active', true))->orderBy('name')->get($recipientColumns),
        ];
    }
}
