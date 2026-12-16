<?php

namespace App\Features\Reports\Services;

use App\Features\DataTable\Services\DataTableDataBuilder;
use App\Features\Reports\Agents\Support\ReportCommentTextProcessor;
use App\Features\Reports\Agents\Support\ReportTextDiff;
use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\ParameterValue;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\ReportComment;
use App\Models\ReportCommentRevision;
use App\Models\ReportItem;
use App\Models\ReportItemRevision;
use App\Models\ReportRecipient;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConsolidatedReportService
{
    /** @var list<string> */
    public const SERIES_PALETTE = ['#2563EB', '#E11D48', '#059669', '#D97706', '#7C3AED'];

    public function __construct(
        private DataTableDataBuilder $dataBuilder,
        private ReportAccessLogService $accessLogs,
        private ReportTextDiff $textDiff,
        private ReportCommentTextProcessor $textProcessor,
    ) {}

    /**
     * Resolve distinct colors for series without a saved color while preserving saved ones.
     *
     * @param  list<string|null>  $rawColors
     * @return list<string>
     */
    public static function resolveSeriesColors(array $rawColors): array
    {
        $usedColors = [];

        foreach ($rawColors as $rawColor) {
            $trimmed = is_string($rawColor) ? trim($rawColor) : '';

            if ($trimmed !== '') {
                $usedColors[] = strtoupper($trimmed);
            }
        }

        $resolved = [];

        foreach ($rawColors as $index => $rawColor) {
            $trimmed = is_string($rawColor) ? trim($rawColor) : '';

            if ($trimmed !== '') {
                $resolved[] = $trimmed;

                continue;
            }

            $picked = null;

            foreach (self::SERIES_PALETTE as $candidate) {
                if (! in_array(strtoupper($candidate), $usedColors, true)) {
                    $picked = $candidate;
                    $usedColors[] = strtoupper($candidate);

                    break;
                }
            }

            $resolved[] = $picked ?? self::SERIES_PALETTE[$index % count(self::SERIES_PALETTE)];
        }

        return $resolved;
    }

    /**
     * @return array{status: string, search: string}
     */
    public function filters(Request $request): array
    {
        $status = $request->string('status')->toString();

        return [
            'status' => in_array($status, ['all', 'draft', 'completed'], true) ? $status : 'all',
            'search' => trim($request->string('search')->toString()),
        ];
    }

    /**
     * @return array{draft: int, completed: int}
     */
    public function statusCounts(Team $team): array
    {
        return [
            'draft' => Report::query()->whereBelongsTo($team)->where('status', 'draft')->count(),
            'completed' => Report::query()->whereBelongsTo($team)->where('status', 'completed')->count(),
        ];
    }

    public function createOrOpen(Team $team, User $user, string $date): Report
    {
        return Cache::lock("reports:{$team->id}:{$date}", 15)->block(5, function () use ($team, $user, $date): Report {
            return DB::transaction(function () use ($team, $user, $date): Report {
                $report = Report::query()
                    ->whereBelongsTo($team)
                    ->whereDate('date_reference', $date)
                    ->lockForUpdate()
                    ->first();

                if ($report) {
                    return $report;
                }

                $reference = Carbon::parse($date);
                $report = Report::query()->create([
                    'team_id' => $team->id,
                    'created_by' => $user->id,
                    'title' => 'Relatório '.$reference->format('d/m/Y'),
                    'date_reference' => $reference->toDateString(),
                    'status' => 'draft',
                ]);
                $this->ensureRecipientsInitialized($team, $report);
                $this->record($report, 'report.created', $user);

                return $report;
            });
        });
    }

    public function ensureRecipientsInitialized(Team $team, Report $report): void
    {
        if ($report->recipients()->exists()) {
            return;
        }

        $previousReport = Report::query()
            ->whereBelongsTo($team)
            ->where('id', '!=', $report->id)
            ->whereHas('recipients', fn ($q) => $q->whereNull('revoked_at'))
            ->latest('date_reference')
            ->latest('id')
            ->first();

        if ($previousReport) {
            foreach ($previousReport->recipients()->whereNull('revoked_at')->orderBy('id')->get() as $prev) {
                $token = Str::random(64);
                ReportRecipient::query()->create([
                    'team_id' => $team->id,
                    'report_id' => $report->id,
                    'user_id' => $prev->user_id,
                    'name' => $prev->name,
                    'email' => $prev->email,
                    'access_token' => $token,
                    'token_hash' => hash('sha256', $token),
                ]);
            }
        }
    }

    public function scopedReport(Team $team, int $reportId): Report
    {
        return Report::query()->whereBelongsTo($team)->whereKey($reportId)->firstOrFail();
    }

    public function delete(Team $team, Report $report, User $user): void
    {
        abort_unless($report->team_id === $team->id, 404);

        DB::transaction(function () use ($report, $user): void {
            $this->record($report, 'report.deleted', $user, metadata: [
                'title' => $report->title,
                'date_reference' => $report->date_reference?->format('Y-m-d'),
            ]);

            $report->delete();
        });
    }

    /**
     * @param  array{status: string, search: string}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(Team $team, array $filters = ['status' => 'all', 'search' => '']): LengthAwarePaginator
    {
        $reports = Report::query()
            ->whereBelongsTo($team)
            ->withCount([
                'items as included_systems_count' => fn ($query) => $query->where('show_data_results', true),
                'recipients as recipients_count' => fn ($query) => $query->whereNull('revoked_at'),
            ])
            ->when(
                $filters['status'] !== 'all',
                fn ($query) => $query->where('status', $filters['status']),
            )
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $search = "%{$filters['search']}%";

                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('title', 'like', $search)
                        ->orWhere('date_reference', 'like', $search);
                });
            })
            ->latest('date_reference')
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return $reports->through(fn (Report $report): array => [
            ...$this->serializeReport($report),
            'included_systems_count' => (int) $report->getAttribute('included_systems_count'),
            'recipients_count' => (int) $report->getAttribute('recipients_count'),
            'updated_at' => $report->updated_at?->toIso8601String(),
        ]);
    }

    /** @return array<string, mixed> */
    public function index(Team $team): array
    {
        $reports = $this->paginate($team);

        return ['reports' => [
            'data' => $reports->getCollection()->all(),
            'links' => $reports->linkCollection()->all(),
            'total' => $reports->total(),
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    public function view(Team $team, Report $report): array
    {
        $this->ensureRecipientsInitialized($team, $report);
        $report->loadMissing(['creator:id,name', 'finisher:id,name']);

        $defaultHideData = $this->defaultHideDataBySystem(
            $team,
            $report->date_reference?->format('Y-m-d'),
            $report->id,
        );

        $systems = MonitoredSystem::query()
            ->whereBelongsTo($team)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_order']);

        $dataCountsBySystem = $systems
            ->mapWithKeys(fn (MonitoredSystem $system): array => [$system->id => 0])
            ->all();

        if ($report->date_reference) {
            $startOfDay = $report->date_reference->copy()->startOfDay();
            $endOfDay = $report->date_reference->copy()->endOfDay();

            $counts = ParameterValue::query()
                ->join('parameters', 'parameters.id', '=', 'parameter_values.parameter_id')
                ->where('parameter_values.team_id', $team->id)
                ->where('parameters.team_id', $team->id)
                ->where('parameters.is_active', true)
                ->whereBetween('parameter_values.measured_at', [$startOfDay, $endOfDay])
                ->whereNotNull('parameter_values.value')
                ->selectRaw('parameters.monitored_system_id as system_id, count(*) as aggregate')
                ->groupBy('parameters.monitored_system_id')
                ->pluck('aggregate', 'system_id')
                ->all();

            foreach ($counts as $systemId => $count) {
                $dataCountsBySystem[(int) $systemId] = (int) $count;
            }
        }

        $items = ReportItem::query()
            ->whereBelongsTo($report)
            ->with([
                'parentReportItem:id,monitored_system_id',
                'comments' => fn ($query) => $query->with(['user:id,name', 'recipient:id,name,email'])->oldest(),
                'suggestions' => fn ($query) => $query->where('status', 'pending')->oldest(),
            ])
            ->get()
            ->keyBy('monitored_system_id');

        $recipients = $report->recipients()->orderBy('name')->get();
        $recipientsByUser = $recipients->whereNotNull('user_id')->keyBy('user_id');

        return [
            'report' => $this->serializeReport($report),
            'issuerName' => $report->finisher?->name ?? $report->creator?->name ?? auth()->user()?->name,
            'dataCountsBySystem' => $dataCountsBySystem,
            'systems' => $systems->map(function (MonitoredSystem $system) use ($items, $team, $defaultHideData): array {
                /** @var ReportItem|null $item */
                $item = $items->get($system->id);

                return [
                    'id' => $system->id,
                    'name' => $system->name,
                    'sort_order' => $system->sort_order,
                    'default_hide_data' => (bool) ($defaultHideData[$system->id] ?? false),
                    'item' => $item ? $this->serializeItem($item, $team) : null,
                ];
            })->all(),
            'intendedRecipients' => $team->members()
                ->orderBy('users.name')
                ->get(['users.id', 'users.name', 'users.email'])
                ->map(function (User $member) use ($recipientsByUser): array {
                    $recipient = $recipientsByUser->get($member->id);
                    $hasRecipient = $recipient instanceof ReportRecipient;

                    return [
                        'user_id' => $member->id,
                        'name' => $member->name,
                        'email' => $member->email,
                        'recipient_id' => $hasRecipient ? $recipient->id : null,
                        'last_sent_at' => $hasRecipient ? $recipient->last_sent_at?->toIso8601String() : null,
                        'send_count' => $hasRecipient ? $recipient->send_count : 0,
                    ];
                })->all(),
            ...$this->deliveryProps($report, $recipients),
            'activities' => $report->activities()
                ->with(['user:id,name', 'recipient:id,name,email'])
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn ($activity): array => [
                    'id' => $activity->id,
                    'action' => $activity->action,
                    'actor' => $activity->user_id
                        ? $activity->user->name
                        : ($activity->report_recipient_id ? $activity->recipient->name : 'Sistema'),
                    'metadata' => $activity->metadata,
                    'created_at' => $activity->created_at?->toIso8601String(),
                ])->all(),
            'existingReportsByDate' => Report::query()
                ->whereBelongsTo($team)
                ->pluck('id', 'date_reference')
                ->mapWithKeys(fn ($id, $date) => [Carbon::parse($date)->format('Y-m-d') => (int) $id])
                ->all(),
        ];
    }

    /**
     * @return array<int, bool>
     */
    public function defaultHideDataBySystem(Team $team, ?string $beforeDate, ?int $excludeReportId = null): array
    {
        $previousReport = Report::query()
            ->whereBelongsTo($team)
            ->when($excludeReportId !== null, fn ($query) => $query->where('id', '!=', $excludeReportId))
            ->when($beforeDate !== null, fn ($query) => $query->whereDate('date_reference', '<', $beforeDate))
            ->latest('date_reference')
            ->latest('id')
            ->first();

        if (! $previousReport) {
            return [];
        }

        return ReportItem::query()
            ->whereBelongsTo($previousReport)
            ->whereNotNull('monitored_system_id')
            ->pluck('hide_data', 'monitored_system_id')
            ->mapWithKeys(fn (mixed $hideData, mixed $systemId): array => [(int) $systemId => (bool) $hideData])
            ->all();
    }

    public function defaultHideDataForSystem(Team $team, ?string $beforeDate, int $systemId, ?int $excludeReportId = null): bool
    {
        return $this->defaultHideDataBySystem($team, $beforeDate, $excludeReportId)[$systemId] ?? false;
    }

    public function setVisibility(Team $team, Report $report, User $user, int $systemId, bool $show): ReportItem
    {
        $system = MonitoredSystem::query()->whereBelongsTo($team)->whereKey($systemId)->where('is_active', true)->firstOrFail();

        return DB::transaction(function () use ($team, $report, $user, $system, $show): ReportItem {
            $item = ReportItem::query()
                ->whereBelongsTo($report)
                ->whereBelongsTo($system, 'monitoredSystem')
                ->lockForUpdate()
                ->first();
            $visible = $show;

            if (! $item) {
                $item = ReportItem::query()->create([
                    'team_id' => $team->id,
                    'report_id' => $report->id,
                    'monitored_system_id' => $system->id,
                    'date_reference' => $report->date_reference?->startOfDay(),
                    'sort_order' => $system->sort_order,
                    'show_data_results' => $visible,
                    'hide_data' => $this->defaultHideDataForSystem(
                        $team,
                        $report->date_reference?->format('Y-m-d'),
                        $system->id,
                        $report->id,
                    ),
                ]);
            } else {
                $item->update(['show_data_results' => $visible]);
            }

            $this->revision($item, $user, 'visibility');
            $this->record($report, $visible ? 'system.enabled' : 'system.disabled', $user, $item, metadata: [
                'system_name' => $system->name,
            ]);

            return $item->refresh();
        });
    }

    public function setHideData(Team $team, Report $report, User $user, int $systemId, bool $hideData): ReportItem
    {
        $system = MonitoredSystem::query()->whereBelongsTo($team)->whereKey($systemId)->where('is_active', true)->firstOrFail();

        return DB::transaction(function () use ($team, $report, $user, $system, $hideData): ReportItem {
            $item = ReportItem::query()
                ->whereBelongsTo($report)
                ->whereBelongsTo($system, 'monitoredSystem')
                ->lockForUpdate()
                ->first();

            if (! $item) {
                $item = ReportItem::query()->create([
                    'team_id' => $team->id,
                    'report_id' => $report->id,
                    'monitored_system_id' => $system->id,
                    'date_reference' => $report->date_reference?->startOfDay(),
                    'sort_order' => $system->sort_order,
                    'show_data_results' => false,
                    'hide_data' => $hideData,
                ]);
            } else {
                $item->update(['hide_data' => $hideData]);
            }

            $this->revision($item, $user, 'hide_data');
            $this->record($report, $hideData ? 'system.data_hidden' : 'system.data_shown', $user, $item, metadata: [
                'system_name' => $system->name,
            ]);

            return $item->refresh();
        });
    }

    public function setGroup(
        Team $team,
        Report $report,
        User $user,
        int $systemId,
        ?int $parentSystemId,
        bool $clearComment = false,
    ): ReportItem {
        if ($parentSystemId !== null && $parentSystemId === $systemId) {
            throw ValidationException::withMessages(['parent_system_id' => 'Um sistema não pode ser agrupado consigo mesmo.']);
        }

        $system = MonitoredSystem::query()
            ->whereBelongsTo($team)
            ->whereKey($systemId)
            ->where('is_active', true)
            ->firstOrFail();

        $reportDate = $report->date_reference?->format('Y-m-d');
        $parentItem = null;
        if ($parentSystemId !== null) {
            $parentSystem = MonitoredSystem::query()
                ->whereBelongsTo($team)
                ->whereKey($parentSystemId)
                ->where('is_active', true)
                ->firstOrFail();

            $parentItem = ReportItem::query()
                ->whereBelongsTo($report)
                ->whereBelongsTo($parentSystem, 'monitoredSystem')
                ->firstOrCreate([
                    'team_id' => $team->id,
                    'report_id' => $report->id,
                    'monitored_system_id' => $parentSystem->id,
                ], [
                    'date_reference' => $report->date_reference?->startOfDay(),
                    'sort_order' => $parentSystem->sort_order,
                    'show_data_results' => true,
                    'hide_data' => $this->defaultHideDataForSystem($team, $reportDate, $parentSystem->id, $report->id),
                ]);

            if ($parentItem->parent_report_item_id !== null) {
                $rootParent = ReportItem::query()
                    ->whereBelongsTo($report)
                    ->whereKey($parentItem->parent_report_item_id)
                    ->first();

                if ($rootParent) {
                    $parentItem = $rootParent;
                }
            }

            if (! $parentItem->show_data_results) {
                $parentItem->update(['show_data_results' => true]);
            }
        }

        return DB::transaction(function () use ($team, $report, $user, $system, $parentItem, $clearComment, $reportDate): ReportItem {
            $item = ReportItem::query()
                ->whereBelongsTo($report)
                ->whereBelongsTo($system, 'monitoredSystem')
                ->lockForUpdate()
                ->first();

            if (! $item) {
                $item = ReportItem::query()->create([
                    'team_id' => $team->id,
                    'report_id' => $report->id,
                    'monitored_system_id' => $system->id,
                    'parent_report_item_id' => $parentItem?->id,
                    'date_reference' => $report->date_reference?->startOfDay(),
                    'sort_order' => $system->sort_order,
                    'show_data_results' => true,
                    'hide_data' => $this->defaultHideDataForSystem($team, $reportDate, $system->id, $report->id),
                    'comment' => null,
                ]);
            }

            if ($parentItem !== null) {
                $lockedParent = ReportItem::query()
                    ->whereBelongsTo($report)
                    ->whereKey($parentItem->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $movedChildIds = ReportItem::query()
                    ->whereBelongsTo($report)
                    ->where('parent_report_item_id', $item->id)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                if ($movedChildIds !== []) {
                    ReportItem::query()
                        ->whereIn('id', $movedChildIds)
                        ->update(['parent_report_item_id' => $lockedParent->id]);
                }

                $updates = [
                    'parent_report_item_id' => $lockedParent->id,
                    'show_data_results' => true,
                ];

                if ($clearComment) {
                    $updates['comment'] = null;
                    $item->update($updates);
                } else {
                    $item->update($updates);
                    $this->mergeGroupContentOnAttach($report, $lockedParent, $item, $user);
                }
            } else {
                $previousParentId = $item->parent_report_item_id;

                if ($previousParentId !== null) {
                    $previousParent = ReportItem::query()
                        ->whereBelongsTo($report)
                        ->whereKey($previousParentId)
                        ->lockForUpdate()
                        ->first();

                    $updates = [
                        'parent_report_item_id' => null,
                        'show_data_results' => true,
                    ];

                    if ($previousParent && $this->hasMeaningfulItemContent($previousParent) && ! $this->hasMeaningfulItemContent($item)) {
                        $metadata = $item->metadata ?? [];
                        $metadata['editor'] = $previousParent->metadata['editor'] ?? null;
                        $updates['comment'] = $previousParent->comment;
                        $updates['metadata'] = $metadata;
                    }

                    $item->update($updates);
                } else {
                    $children = $this->sortReportItemsBySystemOrder(
                        ReportItem::query()
                            ->whereBelongsTo($report)
                            ->where('parent_report_item_id', $item->id)
                            ->with('monitoredSystem:id,name,sort_order')
                            ->lockForUpdate()
                            ->get(),
                    );

                    if ($children->isNotEmpty()) {
                        /** @var ReportItem $newParent */
                        $newParent = $children->shift();
                        $newParentUpdates = [
                            'parent_report_item_id' => null,
                            'show_data_results' => true,
                        ];

                        if ($this->hasMeaningfulItemContent($item) && ! $this->hasMeaningfulItemContent($newParent)) {
                            $metadata = $newParent->metadata ?? [];
                            $metadata['editor'] = $item->metadata['editor'] ?? null;
                            $newParentUpdates['comment'] = $item->comment;
                            $newParentUpdates['metadata'] = $metadata;
                        }

                        $newParent->update($newParentUpdates);

                        if ($children->isNotEmpty()) {
                            ReportItem::query()
                                ->whereIn('id', $children->pluck('id')->all())
                                ->update(['parent_report_item_id' => $newParent->id]);
                        }
                    }

                    $item->update(['show_data_results' => true]);
                }
            }

            $this->revision($item, $user, 'grouping');
            $this->record(
                $report,
                $parentItem ? 'system.grouped' : 'system.ungrouped',
                $user,
                $item,
                metadata: [
                    'system_name' => $system->name,
                    'parent_system_id' => $parentItem?->monitored_system_id,
                ],
            );

            return $item->refresh();
        });
    }

    public function hasMeaningfulHtml(?string $html): bool
    {
        $content = (string) ($html ?? '');
        $plain = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $plain !== ''
            || str_contains($content, 'data-report-chart')
            || str_contains($content, '<img');
    }

    private function hasMeaningfulItemContent(ReportItem $item): bool
    {
        return $this->hasMeaningfulHtml($item->comment);
    }

    private function mergeGroupContentOnAttach(
        Report $report,
        ReportItem $parent,
        ReportItem $child,
        User $user,
    ): void {
        $parentHasContent = $this->hasMeaningfulItemContent($parent);
        $childHasContent = $this->hasMeaningfulItemContent($child);

        if (! $parentHasContent && ! $childHasContent) {
            return;
        }

        $mergedComment = $parent->comment;
        $mergedDocument = $parent->metadata['editor']['document'] ?? null;
        $parentChanged = false;

        if ($parentHasContent && $childHasContent) {
            $mergedComment = (string) $parent->comment.(string) $child->comment;
            $parentDoc = $parent->metadata['editor']['document'] ?? null;
            $childDoc = $child->metadata['editor']['document'] ?? null;

            if (
                is_array($parentDoc)
                && is_array($childDoc)
                && ($parentDoc['type'] ?? null) === 'doc'
                && ($childDoc['type'] ?? null) === 'doc'
            ) {
                $mergedDocument = [
                    'type' => 'doc',
                    'content' => array_values(array_merge(
                        is_array($parentDoc['content'] ?? null) ? $parentDoc['content'] : [],
                        is_array($childDoc['content'] ?? null) ? $childDoc['content'] : [],
                    )),
                ];
            } else {
                $mergedDocument = null;
            }

            $parentChanged = true;
        } elseif (! $parentHasContent && $childHasContent) {
            $mergedComment = $child->comment;
            $mergedDocument = $child->metadata['editor']['document'] ?? null;
            $parentChanged = true;
        }

        if ($parentChanged) {
            $parentMetadata = $parent->metadata ?? [];
            $parentMetadata['editor'] = ['schema_version' => 1, 'document' => $mergedDocument];
            $parent->update([
                'comment' => $mergedComment,
                'metadata' => $parentMetadata,
            ]);
            $this->revision($parent, $user, 'grouping');
        }

        $groupMembers = ReportItem::query()
            ->whereBelongsTo($report)
            ->where('parent_report_item_id', $parent->id)
            ->lockForUpdate()
            ->get();

        foreach ($groupMembers as $member) {
            $memberMetadata = $member->metadata ?? [];
            $memberMetadata['editor'] = ['schema_version' => 1, 'document' => $mergedDocument];
            $member->update([
                'comment' => $mergedComment,
                'metadata' => $memberMetadata,
            ]);
        }
    }

    public function revision(ReportItem $item, ?User $user, string $source = 'manual'): ReportItemRevision
    {
        return ReportItemRevision::query()->create([
            'report_item_id' => $item->id,
            'user_id' => $user?->id,
            'source' => $source,
            'document' => $item->metadata['editor']['document'] ?? null,
            'html' => $item->comment,
            'show_data_results' => (bool) ($item->show_data_results ?? false),
            'hide_data' => (bool) ($item->hide_data ?? false),
            'is_stopped' => (bool) ($item->is_stopped ?? false),
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        Report $report,
        string $action,
        ?User $user = null,
        ?ReportItem $item = null,
        ?ReportRecipient $recipient = null,
        array $metadata = [],
    ): ReportActivity {
        return ReportActivity::query()->create([
            'team_id' => $report->team_id,
            'report_id' => $report->id,
            'report_item_id' => $item?->id,
            'user_id' => $user?->id,
            'report_recipient_id' => $recipient?->id,
            'action' => $action,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }

    /**
     * @param  array{search: string}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateUserReports(Team $team, array $filters = ['search' => '']): LengthAwarePaginator
    {
        $reports = Report::query()
            ->whereBelongsTo($team)
            ->where('status', 'completed')
            ->withCount([
                'items as included_systems_count' => fn ($query) => $query->where('show_data_results', true),
            ])
            ->when(($filters['search'] ?? '') !== '', function ($query) use ($filters): void {
                $search = "%{$filters['search']}%";

                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('title', 'like', $search)
                        ->orWhere('date_reference', 'like', $search);
                });
            })
            ->latest('date_reference')
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return $reports->through(fn (Report $report): array => [
            'id' => $report->id,
            'title' => $report->title,
            'status' => $report->status,
            'date_reference' => $report->date_reference?->format('Y-m-d'),
            'finished_at' => $report->finished_at?->toIso8601String(),
            'included_systems_count' => (int) $report->getAttribute('included_systems_count'),
            'updated_at' => $report->updated_at?->toIso8601String(),
        ]);
    }

    /** @return array<string, mixed> */
    public function dataForSystem(
        Team $team,
        Report $report,
        MonitoredSystem $system,
        ?string $startDate = null,
        ?string $endDate = null,
    ): array {
        abort_unless($report->team_id === $team->id && $system->team_id === $team->id, 404);

        $end = $endDate ?? $report->date_reference?->format('Y-m-d') ?? Carbon::now()->format('Y-m-d');
        $start = $startDate ?? Carbon::parse($end)->subDays(6)->format('Y-m-d');

        $systemIds = $this->resolveSystemIdsWithGrouped($report, $system->id);

        $data = $this->dataBuilder->build($team, [
            'system_ids' => $systemIds,
            'start_date' => $start,
            'end_date' => $end,
        ]);

        if (count($systemIds) > 1 && isset($data['parameters'])) {
            $paramsArray = $data['parameters'] instanceof Collection
                ? $data['parameters']->all()
                : (array) $data['parameters'];
            $data['parameters'] = $this->sortParametersForGroupedSystems($paramsArray, $system->id);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function dailyDataForSystem(Team $team, Report $report, MonitoredSystem $system): array
    {
        abort_unless($report->team_id === $team->id && $system->team_id === $team->id, 404);

        $date = $report->date_reference?->format('Y-m-d') ?? Carbon::now()->format('Y-m-d');

        $systemIds = $this->resolveSystemIdsWithGrouped($report, $system->id);

        $data = $this->dataBuilder->build($team, [
            'system_ids' => $systemIds,
            'start_date' => $date,
            'end_date' => $date,
        ]);

        if (count($systemIds) > 1 && isset($data['parameters'])) {
            $paramsArray = $data['parameters'] instanceof Collection
                ? $data['parameters']->all()
                : (array) $data['parameters'];
            $data['parameters'] = $this->sortParametersForGroupedSystems($paramsArray, $system->id);
        }

        return $data;
    }

    /**
     * @return list<int>
     */
    private function resolveSystemIdsWithGrouped(Report $report, int $primarySystemId): array
    {
        $systemIds = [$primarySystemId];
        $item = ReportItem::query()
            ->whereBelongsTo($report)
            ->where('monitored_system_id', $primarySystemId)
            ->first();

        if ($item) {
            $childItems = $this->sortReportItemsBySystemOrder(
                ReportItem::query()
                    ->whereBelongsTo($report)
                    ->where('parent_report_item_id', $item->id)
                    ->whereNotNull('monitored_system_id')
                    ->with('monitoredSystem:id,name,sort_order')
                    ->get(),
            );

            $childSystemIds = $childItems
                ->pluck('monitored_system_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if ($childSystemIds !== []) {
                $systemIds = array_values(array_unique(array_merge($systemIds, $childSystemIds)));
            }
        }

        return $systemIds;
    }

    /**
     * Sort report items by their monitored system's current sort_order, then name, then item id.
     *
     * @param  Collection<int, ReportItem>  $items
     * @return Collection<int, ReportItem>
     */
    private function sortReportItemsBySystemOrder(Collection $items): Collection
    {
        return $items->sort(function (ReportItem $left, ReportItem $right): int {
            $leftOrder = $left->monitoredSystem?->sort_order ?? $left->sort_order;
            $rightOrder = $right->monitoredSystem?->sort_order ?? $right->sort_order;

            if ($leftOrder !== $rightOrder) {
                return $leftOrder <=> $rightOrder;
            }

            $nameComparison = strnatcasecmp(
                (string) ($left->monitoredSystem?->name ?? ''),
                (string) ($right->monitoredSystem?->name ?? ''),
            );

            if ($nameComparison !== 0) {
                return $nameComparison;
            }

            return $left->id <=> $right->id;
        })->values();
    }

    /**
     * @param  array<int, array<string, mixed>>  $parameters
     * @return array<int, array<string, mixed>>
     */
    private function sortParametersForGroupedSystems(array $parameters, int $primarySystemId): array
    {
        $primaryParams = [];
        $childParams = [];

        foreach ($parameters as $param) {
            if ((int) ($param['monitored_system_id'] ?? 0) === $primarySystemId) {
                $primaryParams[] = $param;
            } else {
                $childParams[] = $param;
            }
        }

        usort($primaryParams, fn (array $a, array $b): int => ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0)
            ?: strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        $ordered = [];
        $placedChildIds = [];

        foreach ($primaryParams as $pParam) {
            $ordered[] = $pParam;
            $normName = mb_strtolower(trim((string) ($pParam['name'] ?? '')));

            foreach ($childParams as $cParam) {
                $cId = $cParam['id'];
                if (! in_array($cId, $placedChildIds, true)) {
                    $cNormName = mb_strtolower(trim((string) ($cParam['name'] ?? '')));
                    if ($cNormName === $normName) {
                        $ordered[] = $cParam;
                        $placedChildIds[] = $cId;
                    }
                }
            }
        }

        foreach ($childParams as $cParam) {
            $cId = $cParam['id'];
            if (! in_array($cId, $placedChildIds, true)) {
                $ordered[] = $cParam;
                $placedChildIds[] = $cId;
            }
        }

        return $ordered;
    }

    /** @return array<string, mixed> */
    public function userView(Team $team, Report $report, ?User $user = null): array
    {
        abort_unless($report->team_id === $team->id, 404);

        return $this->buildClientReportView(
            team: $team,
            report: $report,
            currentRecipient: null,
            currentUser: $user,
            isPreview: false,
        );
    }

    /** @return array<string, mixed> */
    public function chart(Team $team, Report $report, MonitoredSystem $system, int $parameterId, string $type): array
    {
        abort_unless($report->team_id === $team->id && $system->team_id === $team->id, 404);

        $parameter = Parameter::query()
            ->whereBelongsTo($team)
            ->whereBelongsTo($system, 'monitoredSystem')
            ->whereKey($parameterId)
            ->where('is_active', true)
            ->firstOrFail();
        $end = $report->date_reference?->endOfDay() ?? Carbon::now()->endOfDay();
        $start = $end->copy()->subDays(6)->startOfDay();
        $points = ParameterValue::query()
            ->whereBelongsTo($team)
            ->whereBelongsTo($system, 'monitoredSystem')
            ->whereBelongsTo($parameter)
            ->whereNotNull('value')
            ->whereBetween('measured_at', [$start, $end])
            ->orderBy('measured_at')
            ->get(['measured_at', 'value'])
            ->map(fn (ParameterValue $value): array => [
                'timestamp' => $value->measured_at->format('Y-m-d\TH:i:s'),
                'formatted_time' => $value->measured_at->format('d/m/Y H:i'),
                'value' => (float) $value->value,
            ])->all();

        return ['series' => [[
            'parameter_id' => $parameter->id,
            'label' => $parameter->name,
            'chart_type' => $type,
            'color' => '#2563eb',
            'stroke_width' => 2,
            'axis_position' => 'left',
            'min_val' => $parameter->alert_1_min,
            'max_val' => $parameter->alert_1_max,
            'unit' => $parameter->unit,
            'show_points' => true,
            'show_values' => false,
            'data' => $points,
        ]]];
    }

    /**
     * @param  list<array<string, mixed>>  $series
     * @return array{series: list<array<string, mixed>>}
     */
    public function chartData(Team $team, string $startDate, string $endDate, array $series): array
    {
        return ['series' => $this->buildChartSeries($team, $startDate, $endDate, $series, strict: true)];
    }

    /**
     * Resolve chart series data for every reportChart block embedded in a ReportItem.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function resolveItemCharts(Team $team, ReportItem $item): array
    {
        $document = is_array($item->metadata['editor']['document'] ?? null)
            ? $item->metadata['editor']['document']
            : null;

        $configs = $document ? $this->collectChartConfigsFromDocument($document) : [];

        if ($configs === [] && is_string($item->comment) && str_contains($item->comment, 'data-chart-config')) {
            $configs = $this->collectChartConfigsFromHtml($item->comment);
        }

        if ($configs === []) {
            return [];
        }

        $resolved = [];

        foreach ($configs as $chartId => $config) {
            $startDate = (string) ($config['startDate'] ?? '');
            $endDate = (string) ($config['endDate'] ?? '');
            $rawSeries = $config['series'] ?? [];

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)
                || $startDate > $endDate
                || ! is_array($rawSeries)
                || $rawSeries === []) {
                $resolved[$chartId] = [];

                continue;
            }

            /** @var list<array<string, mixed>> $seriesList */
            $seriesList = array_values(array_filter($rawSeries, 'is_array'));
            $resolved[$chartId] = $this->buildChartSeries($team, $startDate, $endDate, $seriesList, strict: false);
        }

        return $resolved;
    }

    /**
     * @param  list<array<string, mixed>>  $series
     * @return list<array<string, mixed>>
     */
    private function buildChartSeries(
        Team $team,
        string $startDate,
        string $endDate,
        array $series,
        bool $strict,
    ): array {
        $parameterIds = collect($series)
            ->pluck('parameter_id')
            ->filter(fn (mixed $id): bool => is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($parameterIds->isEmpty()) {
            if ($strict) {
                throw ValidationException::withMessages(['series' => 'Um ou mais parâmetros não pertencem a esta unidade.']);
            }

            return [];
        }

        $parameterQuery = Parameter::query()
            ->whereBelongsTo($team)
            ->whereIn('id', $parameterIds);

        if (! $strict) {
            $parameterQuery->withTrashed();
        }

        $parameters = $parameterQuery
            ->with('monitoredSystem:id,name')
            ->get(['id', 'monitored_system_id', 'name', 'unit', 'tag', 'category', 'decimals', 'alert_1_min', 'alert_1_max'])
            ->keyBy('id');

        if ($strict && $parameters->count() !== $parameterIds->count()) {
            throw ValidationException::withMessages(['series' => 'Um ou mais parâmetros não pertencem a esta unidade.']);
        }

        $validParameterIds = $parameters->keys()->all();

        if ($validParameterIds === []) {
            return [];
        }

        $values = ParameterValue::query()
            ->whereBelongsTo($team)
            ->whereIn('parameter_id', $validParameterIds)
            ->whereNotNull('value')
            ->whereBetween('measured_at', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ])
            ->oldest('measured_at')
            ->get(['parameter_id', 'measured_at', 'value'])
            ->groupBy('parameter_id');

        $filteredSeries = collect($series)
            ->filter(fn (array $config): bool => $parameters->has((int) ($config['parameter_id'] ?? 0)))
            ->values();

        $resolvedColors = self::resolveSeriesColors(
            array_values($filteredSeries->map(fn (array $config): ?string => is_string($config['color'] ?? null) ? $config['color'] : null)->all())
        );

        $builtSeries = $filteredSeries
            ->map(function (array $config, int $index) use ($parameters, $values, $resolvedColors): array {
                /** @var Parameter $parameter */
                $parameter = $parameters->get((int) $config['parameter_id']);
                $hasShowLimits = array_key_exists('show_limits', $config) && $config['show_limits'] !== null;
                $rawMin = $config['min_val'] ?? null;
                $rawMax = $config['max_val'] ?? null;
                $hasCustomLimits = ($rawMin !== null && $rawMin !== '') || ($rawMax !== null && $rawMax !== '');
                $showLimits = $hasShowLimits
                    ? (bool) $config['show_limits']
                    : ($hasCustomLimits || $index === 0);

                $parameterMin = $parameter->alert_1_min !== null ? (float) $parameter->alert_1_min : null;
                $parameterMax = $parameter->alert_1_max !== null ? (float) $parameter->alert_1_max : null;
                $resolvedMin = $showLimits ? $parameterMin : null;
                $resolvedMax = $showLimits ? $parameterMax : null;

                return [
                    ...$config,
                    'color' => $resolvedColors[$index],
                    'label' => $config['label'] ?? $parameter->name,
                    'system_name' => $parameter->monitoredSystem?->name ?? ($config['system_name'] ?? null),
                    'category' => $parameter->category?->value,
                    'tag' => $parameter->tag,
                    'decimals' => $parameter->decimals ?? 2,
                    'unit' => $parameter->unit,
                    'min_val' => $resolvedMin,
                    'max_val' => $resolvedMax,
                    'parameter_min' => $parameterMin,
                    'parameter_max' => $parameterMax,
                    'show_limits' => $showLimits,
                    'smooth' => array_key_exists('smooth', $config) ? (bool) $config['smooth'] : (($config['chart_type'] ?? 'line') === 'line'),
                    'data' => $values->get($parameter->id, collect())->map(fn (ParameterValue $value): array => [
                        'timestamp' => $value->measured_at->format('Y-m-d\TH:i:s'),
                        'formatted_time' => $value->measured_at->format('d/m H:i'),
                        'value' => $value->value,
                    ])->values()->all(),
                ];
            })
            ->all();

        return array_values($builtSeries);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, array<string, mixed>>
     */
    private function collectChartConfigsFromDocument(array $node): array
    {
        $configs = [];

        if (($node['type'] ?? null) === 'reportChart' && is_array($node['attrs'] ?? null)) {
            $chartId = (string) ($node['attrs']['id'] ?? '');

            if ($chartId !== '') {
                $configs[$chartId] = $node['attrs'];
            }
        }

        foreach ($node['content'] ?? [] as $child) {
            if (is_array($child)) {
                $configs += $this->collectChartConfigsFromDocument($child);
            }
        }

        return $configs;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function collectChartConfigsFromHtml(string $html): array
    {
        $configs = [];

        if (preg_match_all('/<div\b([^>]*\bdata-report-chart\b[^>]*)>/i', $html, $matches)) {
            foreach ($matches[1] as $attributes) {
                if (! preg_match('/\bdata-chart-config=(["\'])(.*?)\1/is', $attributes, $configMatch)) {
                    continue;
                }

                $decoded = json_decode(html_entity_decode($configMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

                if (! is_array($decoded)) {
                    continue;
                }

                $chartId = (string) ($decoded['id'] ?? '');

                if ($chartId === '' && preg_match('/\bdata-(?:chart-id|report-chart)=(["\'])([^"\']*)\1/i', $attributes, $idMatch)) {
                    $chartId = $idMatch[2];
                }

                if ($chartId !== '') {
                    $configs[$chartId] = $decoded;
                }
            }
        }

        return $configs;
    }

    public function recipient(string $token): ReportRecipient
    {
        $recipient = ReportRecipient::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->whereHas('report')
            ->with(['report.team'])
            ->firstOrFail();

        abort_unless($recipient->report->status === 'completed', 404);

        return $recipient;
    }

    /** @return array<string, mixed> */
    public function publicView(ReportRecipient $recipient): array
    {
        return $this->buildClientReportView(
            team: $recipient->report->team,
            report: $recipient->report,
            currentRecipient: $recipient,
            currentUser: null,
            isPreview: false,
        );
    }

    /** @return array<string, mixed> */
    public function previewView(Team $team, Report $report, User $adminUser): array
    {
        abort_unless($report->team_id === $team->id, 404);
        $this->ensureRecipientsInitialized($team, $report);

        $view = $this->buildClientReportView(
            team: $team,
            report: $report,
            currentRecipient: null,
            currentUser: $adminUser,
            isPreview: true,
        );

        return [
            ...$view,
            ...$this->deliveryProps($report),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildClientReportView(
        Team $team,
        Report $report,
        ?ReportRecipient $currentRecipient = null,
        ?User $currentUser = null,
        bool $isPreview = false,
    ): array {
        $items = $this->sortReportItemsBySystemOrder(
            ReportItem::query()
                ->whereBelongsTo($report)
                ->where('show_data_results', true)
                ->whereNull('parent_report_item_id')
                ->with([
                    'monitoredSystem:id,team_id,name,sort_order',
                    'childReportItems.monitoredSystem:id,team_id,name,sort_order',
                    'comments' => fn ($query) => $query
                        ->with([
                            'user:id,name,is_admin',
                            'recipient:id,name,email',
                            'revisions' => fn ($revisionQuery) => $revisionQuery->oldest('id'),
                        ])
                        ->oldest(),
                ])
                ->get()
                ->filter(fn (ReportItem $item): bool => $this->hasMeaningfulItemContent($item) || ! empty($item->metadata['legacy_id'])),
        );

        $dataBySystem = $items->mapWithKeys(function (ReportItem $item) use ($team, $report): array {
            $system = $item->monitoredSystem;

            return $system ? [$system->id => $this->dailyDataForSystem($team, $report, $system)] : [];
        })->all();

        $recipients = $report->recipients()
            ->whereNull('revoked_at')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'last_sent_at', 'send_count'])
            ->map(fn (ReportRecipient $recipient): array => [
                'id' => $recipient->id,
                'name' => $recipient->name,
                'email' => $recipient->email,
                'last_sent_at' => $recipient->last_sent_at?->toIso8601String(),
                'send_count' => $recipient->send_count,
            ])->all();

        $recipientInfo = null;
        if ($currentRecipient) {
            $recipientInfo = [
                'name' => $currentRecipient->name,
                'email' => $currentRecipient->email,
                'is_admin' => false,
            ];
        } elseif ($currentUser) {
            $recipientInfo = [
                'name' => $currentUser->name,
                'email' => $currentUser->email,
                'is_admin' => (bool) $currentUser->is_admin,
            ];
        }

        $report->loadMissing(['creator:id,name', 'finisher:id,name']);

        return [
            'report' => [
                'id' => $report->id,
                'title' => $report->title,
                'status' => $report->status,
                'date_reference' => $report->date_reference?->format('Y-m-d'),
                'team_name' => $team->name,
                'team_logo_url' => $team->logoUrl(),
                'finished_at' => $report->finished_at?->toIso8601String(),
                'emailed_at' => $report->emailed_at?->toIso8601String(),
                'email_count' => $report->email_count,
                'issuer_name' => $report->finisher?->name ?? $report->creator?->name ?? $currentUser?->name,
            ],
            'isPreview' => $isPreview,
            'recipient' => $recipientInfo,
            'recipients' => $recipients,
            'dataBySystem' => $dataBySystem,
            'systems' => $items->map(function (ReportItem $item) use ($team, $currentRecipient, $currentUser): array {
                $orderedChildren = $this->sortReportItemsBySystemOrder($item->childReportItems);
                $combinedTitle = $this->formatCombinedSystemTitle(
                    $item->monitoredSystem?->name ?? 'Sistema',
                    $orderedChildren,
                );

                return [
                    'id' => $item->monitored_system_id,
                    'name' => $combinedTitle,
                    'sort_order' => $item->monitoredSystem?->sort_order ?? $item->sort_order,
                    'item' => [
                        'id' => $item->id,
                        'show_data_results' => $item->show_data_results,
                        'hide_data' => $item->hide_data,
                        'is_stopped' => $item->is_stopped,
                        'comment' => $item->comment,
                        'document' => $item->metadata['editor']['document'] ?? null,
                        'charts' => $this->resolveItemCharts($team, $item),
                        'comments' => $item->comments->map(fn (ReportComment $comment): array => [
                            'id' => $comment->id,
                            'author' => $comment->user_id
                                ? $comment->user->name
                                : ($comment->report_recipient_id ? $comment->recipient->name : 'Destinatário'),
                            'body' => $comment->body,
                            'is_consucal' => $comment->user_id !== null && (bool) $comment->user?->is_admin,
                            'is_own' => $currentRecipient !== null
                                ? $comment->report_recipient_id === $currentRecipient->id
                                : ($currentUser !== null && $comment->user_id === $currentUser->id),
                            'notified_at' => $comment->notified_at?->toIso8601String(),
                            'created_at' => $comment->created_at?->toIso8601String(),
                            'updated_at' => $comment->updated_at?->toIso8601String(),
                            'history' => $comment->revisions->map(fn (ReportCommentRevision $revision): array => [
                                'id' => $revision->id,
                                'body' => $revision->body,
                                'created_at' => ($revision->previous_created_at ?? $revision->created_at)?->toIso8601String(),
                            ])->all(),
                        ])->all(),
                    ],
                ];
            })->all(),
        ];
    }

    /**
     * @param  Collection<int, ReportItem>  $children
     */
    private function formatCombinedSystemTitle(string $parentName, Collection $children): string
    {
        if ($children->isEmpty()) {
            return $parentName;
        }

        $names = array_merge(
            [$parentName],
            $children->map(fn (ReportItem $child) => $child->monitoredSystem?->name)->filter()->values()->all()
        );

        if (count($names) <= 1) {
            return $names[0] ?? $parentName;
        }

        if (count($names) === 2) {
            return "{$names[0]} e {$names[1]}";
        }

        $last = array_pop($names);

        return implode(', ', $names).' e '.$last;
    }

    public function recordPublicAccess(ReportRecipient $recipient, ?string $ip = null, ?string $userAgent = null): void
    {
        $this->accessLogs->persistTokenAccess($recipient, $ip, $userAgent);
    }

    /**
     * @param  Collection<int, ReportRecipient>|null  $recipients
     * @return array{
     *     recipients: list<array<string, mixed>>,
     *     activeRecipientsCount: int,
     *     deliveryHistory: list<array<string, mixed>>,
     *     accessLogs: list<array<string, mixed>>,
     *     accessSummary: array{
     *         total_accesses: int,
     *         unique_visitors: int,
     *         token_accesses: int,
     *         authenticated_accesses: int,
     *         token_unique_visitors: int,
     *         authenticated_unique_visitors: int
     *     }
     * }
     */
    private function deliveryProps(Report $report, ?Collection $recipients = null): array
    {
        $recipients ??= $report->recipients()->orderBy('name')->get();
        $deliveryActivities = $report->activities()
            ->whereIn('action', ['delivery.queued', 'delivery.sent', 'delivery.failed'])
            ->with(['user:id,name', 'recipient:id,name,email'])
            ->latest('id')
            ->limit(100)
            ->get();

        $pendingRecipientIds = $this->pendingQueuedRecipientIds($report, $recipients);
        $accessData = $this->accessLogs->deliveryAccessProps($report);
        $channelCounts = $accessData['recipientChannelCounts'];

        return [
            'recipients' => array_values(
                $recipients->map(
                    fn (ReportRecipient $recipient): array => $this->serializeRecipient(
                        $recipient,
                        isset($pendingRecipientIds[$recipient->id]) && $recipient->revoked_at === null,
                        $channelCounts[$recipient->id]['token'] ?? 0,
                        $channelCounts[$recipient->id]['authenticated'] ?? 0,
                    ),
                )->all(),
            ),
            'activeRecipientsCount' => $recipients->whereNull('revoked_at')->count(),
            'deliveryHistory' => $this->formatDeliveryHistory($deliveryActivities),
            'accessLogs' => $accessData['accessLogs'],
            'accessSummary' => $accessData['accessSummary'],
        ];
    }

    /**
     * @param  Collection<int, ReportRecipient>  $recipients
     * @return array<int, true>
     */
    private function pendingQueuedRecipientIds(Report $report, Collection $recipients): array
    {
        $cutoff = now()->subMinutes(30);
        $activities = $report->activities()
            ->whereIn('action', ['delivery.queued', 'delivery.sent', 'delivery.failed'])
            ->where('created_at', '>=', $cutoff)
            ->latest('id')
            ->get(['id', 'report_recipient_id', 'action', 'metadata', 'created_at']);

        $completedByBatch = [];
        foreach ($activities as $activity) {
            if (! in_array($activity->action, ['delivery.sent', 'delivery.failed'], true)) {
                continue;
            }

            $metadata = is_array($activity->metadata) ? $activity->metadata : [];
            $batch = is_string($metadata['batch'] ?? null) ? $metadata['batch'] : '';

            if ($batch !== '' && $activity->report_recipient_id !== null) {
                $completedByBatch[$batch][(int) $activity->report_recipient_id] = true;
            }
        }

        $recipientsById = $recipients->keyBy('id');
        $pending = [];

        foreach ($activities as $activity) {
            if ($activity->action !== 'delivery.queued' || $activity->created_at === null) {
                continue;
            }

            $metadata = is_array($activity->metadata) ? $activity->metadata : [];
            $batch = is_string($metadata['batch'] ?? null) ? $metadata['batch'] : '';

            if ($batch === '') {
                continue;
            }

            $targetIds = [];
            if (is_array($metadata['recipient_ids'] ?? null)) {
                $targetIds = array_map('intval', $metadata['recipient_ids']);
            } elseif ($activity->report_recipient_id !== null) {
                $targetIds = [(int) $activity->report_recipient_id];
            }

            foreach ($targetIds as $recipientId) {
                if ($recipientId <= 0 || isset($completedByBatch[$batch][$recipientId])) {
                    continue;
                }

                $recipient = $recipientsById->get($recipientId);
                if ($recipient !== null && (
                    ($recipient->last_sent_at !== null && $recipient->last_sent_at->gt($activity->created_at))
                    || ($recipient->last_failed_at !== null && $recipient->last_failed_at->gt($activity->created_at))
                )) {
                    continue;
                }

                $pending[$recipientId] = true;
            }
        }

        return $pending;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRecipient(
        ReportRecipient $recipient,
        bool $isQueued = false,
        int $tokenAccessCount = 0,
        int $authenticatedAccessCount = 0,
    ): array {
        return [
            'id' => $recipient->id,
            'user_id' => $recipient->user_id,
            'name' => $recipient->name,
            'email' => $recipient->email,
            'access_token' => $recipient->access_token,
            'public_url' => route('reports.public.show', ['token' => $recipient->access_token]),
            'revoked_at' => $recipient->revoked_at?->toIso8601String(),
            'first_accessed_at' => $recipient->first_accessed_at?->toIso8601String(),
            'first_accessed_ip' => $recipient->first_accessed_ip,
            'last_accessed_at' => $recipient->last_accessed_at?->toIso8601String(),
            'last_accessed_ip' => $recipient->last_accessed_ip,
            'access_count' => $recipient->access_count,
            'token_access_count' => $tokenAccessCount,
            'authenticated_access_count' => $authenticatedAccessCount,
            'last_sent_at' => $recipient->last_sent_at?->toIso8601String(),
            'last_failed_at' => $recipient->last_failed_at?->toIso8601String(),
            'send_count' => $recipient->send_count,
            'is_queued' => $isQueued,
        ];
    }

    /**
     * @param  Collection<int, ReportActivity>  $activities
     * @return list<array<string, mixed>>
     */
    private function formatDeliveryHistory(Collection $activities): array
    {
        return array_values(
            $activities
                ->map(function (ReportActivity $activity): array {
                    $metadata = is_array($activity->metadata) ? $activity->metadata : [];
                    $status = match ($activity->action) {
                        'delivery.sent' => 'sent',
                        'delivery.failed' => 'failed',
                        default => 'queued',
                    };

                    return [
                        'id' => $activity->id,
                        'action' => $activity->action,
                        'status' => $status,
                        'delivery_type' => is_string($metadata['delivery_type'] ?? null)
                            ? $metadata['delivery_type']
                            : (! empty($metadata['individual']) ? 'resend_individual' : 'initial'),
                        'recipient_name' => $activity->recipient?->name ?? (is_string($metadata['recipient_name'] ?? null) ? $metadata['recipient_name'] : null),
                        'recipient_email' => $activity->recipient?->email ?? (is_string($metadata['email'] ?? null) ? $metadata['email'] : null),
                        'recipient_count' => isset($metadata['recipient_count']) ? (int) $metadata['recipient_count'] : null,
                        'actor' => $activity->user?->name ?? 'Sistema',
                        'error' => is_string($metadata['error'] ?? null) ? $metadata['error'] : null,
                        'batch' => is_string($metadata['batch'] ?? null) ? $metadata['batch'] : null,
                        'created_at' => $activity->created_at?->toIso8601String(),
                    ];
                })
                ->all(),
        );
    }

    public function addPublicComment(ReportRecipient $recipient, int $itemId, string $body): ReportComment
    {
        $item = ReportItem::query()
            ->whereBelongsTo($recipient->report)
            ->whereKey($itemId)
            ->where('show_data_results', true)
            ->firstOrFail();

        $userId = $recipient->user_id ?? auth()->id();

        $comment = ReportComment::query()->create([
            'team_id' => $recipient->team_id,
            'report_id' => $recipient->report_id,
            'report_item_id' => $item->id,
            'report_recipient_id' => $recipient->id,
            'user_id' => $userId,
            'body' => trim($body),
        ]);
        $this->record($recipient->report, 'comment.created', item: $item, recipient: $recipient, metadata: [
            'comment_id' => $comment->id,
        ]);

        return $comment;
    }

    public function addComment(Team $team, Report $report, User $user, int $itemId, string $body): ReportComment
    {
        $item = ReportItem::query()->whereBelongsTo($report)->whereKey($itemId)->firstOrFail();

        $recipient = ReportRecipient::query()
            ->whereBelongsTo($report)
            ->where('user_id', $user->id)
            ->first();

        $comment = ReportComment::query()->create([
            'team_id' => $team->id,
            'report_id' => $report->id,
            'report_item_id' => $item->id,
            'user_id' => $user->id,
            'report_recipient_id' => $recipient?->id,
            'body' => trim($body),
        ]);
        $this->record($report, 'comment.created', $user, $item, metadata: ['comment_id' => $comment->id]);

        return $comment;
    }

    public function updateComment(
        Team $team,
        Report $report,
        User $user,
        ReportComment $comment,
        string $body,
    ): ReportComment {
        abort_unless($comment->team_id === $team->id && $comment->report_id === $report->id, 404);
        abort_unless($comment->user_id !== null && $comment->user_id === $user->id, 403);

        return $this->applyCommentUpdate($report, $comment, $body, user: $user);
    }

    public function updatePublicComment(
        ReportRecipient $recipient,
        ReportComment $comment,
        string $body,
    ): ReportComment {
        abort_unless(
            $comment->team_id === $recipient->team_id && $comment->report_id === $recipient->report_id,
            404,
        );
        abort_unless(
            $comment->report_recipient_id !== null && $comment->report_recipient_id === $recipient->id,
            403,
        );

        return $this->applyCommentUpdate($recipient->report, $comment, $body, recipient: $recipient);
    }

    private function applyCommentUpdate(
        Report $report,
        ReportComment $comment,
        string $body,
        ?User $user = null,
        ?ReportRecipient $recipient = null,
    ): ReportComment {
        $trimmed = trim($body);

        if ($trimmed === $comment->body) {
            return $comment;
        }

        return DB::transaction(function () use ($report, $comment, $trimmed, $user, $recipient): ReportComment {
            ReportCommentRevision::query()->create([
                'report_comment_id' => $comment->id,
                'edited_by_user_id' => $user?->id,
                'edited_by_recipient_id' => $recipient?->id,
                'body' => $comment->body,
                'previous_created_at' => $comment->updated_at ?? $comment->created_at,
            ]);

            $comment->update([
                'body' => $trimmed,
                'notified_at' => null,
            ]);

            $comment->loadMissing('reportItem');

            $this->record(
                $report,
                'comment.updated',
                user: $user,
                item: $comment->reportItem,
                recipient: $recipient,
                metadata: ['comment_id' => $comment->id],
            );

            return $comment->refresh();
        });
    }

    public function isPubliclyVisible(ReportItem $item): bool
    {
        return (bool) $item->show_data_results;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeReport(Report $report): array
    {
        return [
            'id' => $report->id,
            'title' => $report->title,
            'status' => $report->status,
            'date_reference' => $report->date_reference?->format('Y-m-d'),
            'finished_at' => $report->finished_at?->toIso8601String(),
            'emailed_at' => $report->emailed_at?->toIso8601String(),
            'email_count' => $report->email_count,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeItem(ReportItem $item, ?Team $team = null): array
    {
        return [
            'id' => $item->id,
            'parent_report_item_id' => $item->parent_report_item_id,
            'parent_monitored_system_id' => $item->parentReportItem?->monitored_system_id,
            'show_data_results' => $item->show_data_results,
            'hide_data' => $item->hide_data,
            'is_stopped' => $item->is_stopped,
            'comment' => $item->comment,
            'document' => $item->metadata['editor']['document'] ?? null,
            'charts' => $team ? $this->resolveItemCharts($team, $item) : [],
            'updated_at' => $item->updated_at?->toIso8601String(),
            'comments' => $item->comments->map(fn ($comment): array => [
                'id' => $comment->id,
                'author' => $comment->user_id
                    ? $comment->user->name
                    : ($comment->report_recipient_id ? $comment->recipient->name : 'Destinatário'),
                'body' => $comment->body,
                'is_consucal' => $comment->user_id !== null,
                'created_at' => $comment->created_at?->toIso8601String(),
            ])->all(),
            'suggestions' => $item->suggestions->map(fn ($suggestion): array => [
                'id' => $suggestion->id,
                'mode' => $suggestion->mode,
                'original_text' => $suggestion->original_text,
                'replacement_text' => $suggestion->replacement_text,
                'reason' => $suggestion->reason,
                'diff' => $this->textDiff->segments($suggestion->original_text, $suggestion->replacement_text),
                'preview_html' => $this->textProcessor->previewHtml($item->comment, $suggestion->original_text, $suggestion->replacement_text),
            ])->all(),
        ];
    }
}
