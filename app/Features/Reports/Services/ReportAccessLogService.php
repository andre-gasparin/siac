<?php

namespace App\Features\Reports\Services;

use App\Features\Reports\Enums\ReportAccessMethod;
use App\Features\Reports\Events\ReportDeliveryUpdatedEvent;
use App\Features\Reports\Support\UserAgentParser;
use App\Models\Report;
use App\Models\ReportAccessLog;
use App\Models\ReportActivity;
use App\Models\ReportRecipient;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

class ReportAccessLogService
{
    public function recordTokenAccess(ReportRecipient $recipient, Request $request): ?ReportAccessLog
    {
        $report = $recipient->report;

        if ($this->shouldIgnoreAsReload($request, $report, ReportAccessMethod::Token, recipient: $recipient)) {
            return null;
        }

        return $this->persistTokenAccess(
            recipient: $recipient,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            referer: $this->extractReferer($request),
        );
    }

    public function persistTokenAccess(
        ReportRecipient $recipient,
        ?string $ip = null,
        ?string $userAgent = null,
        ?string $referer = null,
    ): ReportAccessLog {
        $now = now();
        $truncatedIp = $ip !== null ? mb_substr($ip, 0, 45) : null;
        $truncatedUa = $userAgent !== null ? mb_substr($userAgent, 0, 512) : null;
        $parsed = UserAgentParser::parse($truncatedUa);

        $this->touchRecipientAccessSummary($recipient, $now, $truncatedIp);

        $log = ReportAccessLog::query()->create([
            'team_id' => $recipient->team_id,
            'report_id' => $recipient->report_id,
            'report_recipient_id' => $recipient->id,
            'user_id' => $recipient->user_id,
            'access_method' => ReportAccessMethod::Token,
            'visitor_name' => $recipient->name,
            'visitor_email' => $recipient->email,
            'ip_address' => $truncatedIp,
            'user_agent' => $truncatedUa,
            'device_type' => $parsed['device_type'],
            'browser' => $parsed['browser'],
            'os' => $parsed['os'],
            'referer' => $referer,
            'accessed_at' => $now,
        ]);

        ReportActivity::query()->create([
            'team_id' => $recipient->team_id,
            'report_id' => $recipient->report_id,
            'report_recipient_id' => $recipient->id,
            'action' => 'public.accessed',
            'metadata' => $this->activityMetadata(
                ip: $truncatedIp,
                userAgent: $truncatedUa,
                parsed: $parsed,
                email: $recipient->email,
                method: ReportAccessMethod::Token,
            ),
        ]);

        ReportDeliveryUpdatedEvent::dispatchSafely(
            reportId: $recipient->report_id,
            recipientId: $recipient->id,
            status: 'accessed',
            recipientName: $recipient->name,
            recipientEmail: $recipient->email,
        );

        return $log;
    }

    public function recordAuthenticatedAccess(Report $report, User $user, Request $request): ?ReportAccessLog
    {
        if ($user->is_admin) {
            return null;
        }

        if ($this->shouldIgnoreAsReload($request, $report, ReportAccessMethod::Authenticated, user: $user)) {
            return null;
        }

        $now = now();
        $truncatedIp = $request->ip() !== null ? mb_substr((string) $request->ip(), 0, 45) : null;
        $truncatedUa = $request->userAgent() !== null ? mb_substr((string) $request->userAgent(), 0, 512) : null;
        $referer = $this->extractReferer($request);
        $parsed = UserAgentParser::parse($truncatedUa);

        $matchedRecipient = ReportRecipient::query()
            ->whereBelongsTo($report)
            ->whereNull('revoked_at')
            ->where(function ($query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->orWhereRaw('LOWER(email) = ?', [mb_strtolower($user->email)]);
            })
            ->first();

        if ($matchedRecipient !== null) {
            $this->touchRecipientAccessSummary($matchedRecipient, $now, $truncatedIp);
        }

        $log = ReportAccessLog::query()->create([
            'team_id' => $report->team_id,
            'report_id' => $report->id,
            'report_recipient_id' => $matchedRecipient?->id,
            'user_id' => $user->id,
            'access_method' => ReportAccessMethod::Authenticated,
            'visitor_name' => $user->name,
            'visitor_email' => $user->email,
            'ip_address' => $truncatedIp,
            'user_agent' => $truncatedUa,
            'device_type' => $parsed['device_type'],
            'browser' => $parsed['browser'],
            'os' => $parsed['os'],
            'referer' => $referer,
            'accessed_at' => $now,
        ]);

        ReportActivity::query()->create([
            'team_id' => $report->team_id,
            'report_id' => $report->id,
            'report_recipient_id' => $matchedRecipient?->id,
            'user_id' => $user->id,
            'action' => 'user.accessed',
            'metadata' => $this->activityMetadata(
                ip: $truncatedIp,
                userAgent: $truncatedUa,
                parsed: $parsed,
                email: $user->email,
                method: ReportAccessMethod::Authenticated,
            ),
        ]);

        ReportDeliveryUpdatedEvent::dispatchSafely(
            reportId: $report->id,
            recipientId: $matchedRecipient?->id,
            status: 'accessed',
            recipientName: $user->name,
            recipientEmail: $user->email,
        );

        return $log;
    }

    /**
     * @return array{
     *     accessLogs: list<array<string, mixed>>,
     *     accessSummary: array{
     *         total_accesses: int,
     *         unique_visitors: int,
     *         token_accesses: int,
     *         authenticated_accesses: int,
     *         token_unique_visitors: int,
     *         authenticated_unique_visitors: int
     *     },
     *     recipientChannelCounts: array<int, array{token: int, authenticated: int}>
     * }
     */
    public function deliveryAccessProps(Report $report): array
    {
        $logs = $report->accessLogs()
            ->orderByDesc('accessed_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $summaryRow = ReportAccessLog::query()
            ->whereBelongsTo($report)
            ->selectRaw('COUNT(*) as total_accesses')
            ->selectRaw('COUNT(DISTINCT LOWER(visitor_email)) as unique_visitors')
            ->selectRaw('SUM(CASE WHEN access_method = ? THEN 1 ELSE 0 END) as token_accesses', [ReportAccessMethod::Token->value])
            ->selectRaw('SUM(CASE WHEN access_method = ? THEN 1 ELSE 0 END) as authenticated_accesses', [ReportAccessMethod::Authenticated->value])
            ->selectRaw('COUNT(DISTINCT CASE WHEN access_method = ? THEN LOWER(visitor_email) END) as token_unique_visitors', [ReportAccessMethod::Token->value])
            ->selectRaw('COUNT(DISTINCT CASE WHEN access_method = ? THEN LOWER(visitor_email) END) as authenticated_unique_visitors', [ReportAccessMethod::Authenticated->value])
            ->first();

        $channelRows = ReportAccessLog::query()
            ->whereBelongsTo($report)
            ->whereNotNull('report_recipient_id')
            ->selectRaw('report_recipient_id, access_method, COUNT(*) as aggregate')
            ->groupBy('report_recipient_id', 'access_method')
            ->get();

        $recipientChannelCounts = [];
        foreach ($channelRows as $row) {
            $recipientId = (int) $row->report_recipient_id;
            $recipientChannelCounts[$recipientId] ??= ['token' => 0, 'authenticated' => 0];

            if ($row->access_method === ReportAccessMethod::Token) {
                $recipientChannelCounts[$recipientId]['token'] = (int) $row->getAttribute('aggregate');
            } elseif ($row->access_method === ReportAccessMethod::Authenticated) {
                $recipientChannelCounts[$recipientId]['authenticated'] = (int) $row->getAttribute('aggregate');
            }
        }

        return [
            'accessLogs' => array_values(
                $logs->map(fn (ReportAccessLog $log): array => [
                    'id' => $log->id,
                    'access_method' => $log->access_method->value,
                    'visitor_name' => $log->visitor_name,
                    'visitor_email' => $log->visitor_email,
                    'report_recipient_id' => $log->report_recipient_id,
                    'user_id' => $log->user_id,
                    'ip_address' => $log->ip_address,
                    'device_type' => $log->device_type ?? 'unknown',
                    'browser' => $log->browser,
                    'os' => $log->os,
                    'user_agent' => $log->user_agent,
                    'referer' => $log->referer,
                    'accessed_at' => $log->accessed_at->toIso8601String(),
                ])->all(),
            ),
            'accessSummary' => [
                'total_accesses' => (int) ($summaryRow?->getAttribute('total_accesses') ?? 0),
                'unique_visitors' => (int) ($summaryRow?->getAttribute('unique_visitors') ?? 0),
                'token_accesses' => (int) ($summaryRow?->getAttribute('token_accesses') ?? 0),
                'authenticated_accesses' => (int) ($summaryRow?->getAttribute('authenticated_accesses') ?? 0),
                'token_unique_visitors' => (int) ($summaryRow?->getAttribute('token_unique_visitors') ?? 0),
                'authenticated_unique_visitors' => (int) ($summaryRow?->getAttribute('authenticated_unique_visitors') ?? 0),
            ],
            'recipientChannelCounts' => $recipientChannelCounts,
        ];
    }

    private function touchRecipientAccessSummary(
        ReportRecipient $recipient,
        CarbonInterface $now,
        ?string $ip,
    ): void {
        $attributes = [
            'last_accessed_at' => $now,
            'last_accessed_ip' => $ip,
            'access_count' => $recipient->access_count + 1,
        ];

        if ($recipient->first_accessed_at === null) {
            $attributes['first_accessed_at'] = $now;
            $attributes['first_accessed_ip'] = $ip;
        }

        $recipient->update($attributes);
    }

    /**
     * @param  array{device_type: string, browser: ?string, os: ?string}  $parsed
     * @return array<string, string>
     */
    private function activityMetadata(
        ?string $ip,
        ?string $userAgent,
        array $parsed,
        string $email,
        ReportAccessMethod $method,
    ): array {
        return array_filter([
            'ip' => $ip,
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            'device_type' => $parsed['device_type'],
            'browser' => $parsed['browser'],
            'os' => $parsed['os'],
            'email' => $email,
            'access_method' => $method->value,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }

    private function shouldIgnoreAsReload(
        Request $request,
        Report $report,
        ReportAccessMethod $method,
        ?ReportRecipient $recipient = null,
        ?User $user = null,
    ): bool {
        if ($this->isPrefetchRequest($request) || $this->isInertiaPartialReload($request)) {
            return true;
        }

        if (! $this->hasPreviousAccess($report, $method, $recipient, $user)) {
            return false;
        }

        if ($this->hasBrowserReloadHeaders($request)) {
            return true;
        }

        if ($this->isSameUrlReferer($request)) {
            return true;
        }

        if ($method === ReportAccessMethod::Token && $request->headers->has('X-Inertia')) {
            return true;
        }

        if ($method === ReportAccessMethod::Authenticated && $request->headers->has('X-Inertia') && $this->hasPostActionRedirectFlash($request)) {
            return true;
        }

        return false;
    }

    private function isPrefetchRequest(Request $request): bool
    {
        foreach (['Purpose', 'Sec-Purpose', 'X-Purpose', 'X-Moz'] as $header) {
            $value = strtolower((string) $request->header($header, ''));

            if (str_contains($value, 'prefetch')) {
                return true;
            }
        }

        return false;
    }

    private function isInertiaPartialReload(Request $request): bool
    {
        return $request->headers->has('X-Inertia-Partial-Data')
            || $request->headers->has('X-Inertia-Partial-Component');
    }

    private function hasBrowserReloadHeaders(Request $request): bool
    {
        $cacheControl = strtolower((string) $request->header('Cache-Control', ''));
        $pragma = strtolower((string) $request->header('Pragma', ''));

        return str_contains($cacheControl, 'max-age=0')
            || str_contains($cacheControl, 'no-cache')
            || str_contains($pragma, 'no-cache');
    }

    private function isSameUrlReferer(Request $request): bool
    {
        $referer = (string) $request->header('Referer', '');

        if ($referer === '') {
            return false;
        }

        $refererPath = parse_url($referer, PHP_URL_PATH);

        if (! is_string($refererPath) || $refererPath === '') {
            return false;
        }

        return rtrim($refererPath, '/') === rtrim($request->getPathInfo(), '/');
    }

    private function hasPostActionRedirectFlash(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        return $request->session()->has('success')
            || $request->session()->has('errors')
            || $request->session()->has('error');
    }

    private function hasPreviousAccess(
        Report $report,
        ReportAccessMethod $method,
        ?ReportRecipient $recipient = null,
        ?User $user = null,
    ): bool {
        $query = ReportAccessLog::query()
            ->whereBelongsTo($report)
            ->where('access_method', $method->value);

        if ($method === ReportAccessMethod::Token && $recipient !== null) {
            $query->where('report_recipient_id', $recipient->id);
        } elseif ($method === ReportAccessMethod::Authenticated && $user !== null) {
            $query->where('user_id', $user->id);
        } else {
            return false;
        }

        return $query->exists();
    }

    private function extractReferer(Request $request): ?string
    {
        $referer = trim((string) $request->header('Referer', ''));

        if ($referer === '') {
            return null;
        }

        return mb_substr($referer, 0, 500);
    }
}
