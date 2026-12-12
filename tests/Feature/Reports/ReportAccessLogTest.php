<?php

use App\Features\Reports\Enums\ReportAccessMethod;
use App\Features\Reports\Events\ReportDeliveryUpdatedEvent;
use App\Features\Reports\Support\UserAgentParser;
use App\Models\MonitoredSystem;
use App\Models\Report;
use App\Models\ReportAccessLog;
use App\Models\ReportActivity;
use App\Models\ReportItem;
use App\Models\ReportRecipient;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true, 'name' => 'Consultor Admin']);
    $this->member = User::factory()->create(['is_admin' => false, 'name' => 'Operador Planta', 'email' => 'operador@cliente.com']);
    $this->otherMember = User::factory()->create(['is_admin' => false, 'name' => 'Gestor Novo', 'email' => 'gestor@cliente.com']);

    $this->team = Team::factory()->create();
    $this->team->members()->attach($this->admin, ['role' => 'admin']);
    $this->team->members()->attach($this->member, ['role' => 'member']);
    $this->team->members()->attach($this->otherMember, ['role' => 'member']);
    $this->admin->update(['current_team_id' => $this->team->id]);
    $this->member->update(['current_team_id' => $this->team->id]);
    $this->otherMember->update(['current_team_id' => $this->team->id]);

    $this->system = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Caldeira 01',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->report = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório 10/12/2026',
        'date_reference' => '2026-12-10',
        'status' => 'completed',
        'finished_at' => now(),
    ]);

    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $this->report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-12-10',
        'show_data_results' => true,
        'comment' => '<p>Operação dentro dos limites.</p>',
    ]);
});

test('every distinct public token access is recorded with detailed metadata while reloads are ignored', function () {
    $token = 'token-multi-access-123';
    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $this->report->id,
        'user_id' => $this->member->id,
        'name' => $this->member->name,
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    // First access (Desktop Chrome on Windows)
    $firstResponse = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get(route('reports.public.show', $token), [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Referer' => 'https://mail.google.com/',
        ])
        ->assertOk();

    $inertiaVersion = (string) ($firstResponse->viewData('page')['version'] ?? '');

    // Reload attempts (must be ignored)
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get(route('reports.public.show', $token), ['Cache-Control' => 'max-age=0'])
        ->assertOk();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get(route('reports.public.show', $token), ['Pragma' => 'no-cache'])
        ->assertOk();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get(route('reports.public.show', $token), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $inertiaVersion,
        ])
        ->assertOk();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get(route('reports.public.show', $token), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $inertiaVersion,
            'X-Inertia-Partial-Data' => 'systems',
            'X-Inertia-Partial-Component' => 'Reports/Public',
        ])
        ->assertOk();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get(route('reports.public.show', $token), ['Sec-Purpose' => 'prefetch'])
        ->assertOk();

    expect(ReportAccessLog::query()->whereBelongsTo($this->report)->count())->toBe(1);

    // Second genuine access later from mobile Safari on iOS
    $this->travel(10)->minutes();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
        ->get(route('reports.public.show', $token), [
            'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
        ])
        ->assertOk();

    $logs = ReportAccessLog::query()
        ->whereBelongsTo($this->report)
        ->orderBy('id')
        ->get();

    expect($logs)->toHaveCount(2)
        ->and($logs[0]->access_method)->toBe(ReportAccessMethod::Token)
        ->and($logs[0]->ip_address)->toBe('203.0.113.10')
        ->and($logs[0]->device_type)->toBe('desktop')
        ->and($logs[0]->browser)->toBe('Chrome')
        ->and($logs[0]->os)->toBe('Windows')
        ->and($logs[0]->referer)->toBe('https://mail.google.com/')
        ->and($logs[1]->access_method)->toBe(ReportAccessMethod::Token)
        ->and($logs[1]->ip_address)->toBe('198.51.100.42')
        ->and($logs[1]->device_type)->toBe('mobile')
        ->and($logs[1]->browser)->toBe('Safari')
        ->and($logs[1]->os)->toBe('iOS');

    $recipient->refresh();
    expect($recipient->access_count)->toBe(2)
        ->and($recipient->first_accessed_ip)->toBe('203.0.113.10')
        ->and($recipient->last_accessed_ip)->toBe('198.51.100.42');
});

test('authenticated non-admin accesses are logged, update matching recipients, and ignore reloads', function () {
    Event::fake([ReportDeliveryUpdatedEvent::class]);

    $token = 'token-for-linked-member';
    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $this->report->id,
        'user_id' => $this->member->id,
        'name' => $this->member->name,
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $userShowUrl = route('reports.user.show', [$this->team, $this->report]);
    $userIndexUrl = route('reports.user.index', $this->team);

    // First authenticated access by member linked to a recipient
    $firstResponse = $this->actingAs($this->member)
        ->withServerVariables(['REMOTE_ADDR' => '192.0.2.15'])
        ->get($userShowUrl, [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
            'Referer' => $userIndexUrl,
        ])
        ->assertOk();

    $inertiaVersion = (string) ($firstResponse->viewData('page')['version'] ?? '');

    // Reload via F5 header (ignored)
    $this->actingAs($this->member)
        ->withServerVariables(['REMOTE_ADDR' => '192.0.2.15'])
        ->get($userShowUrl, ['Cache-Control' => 'max-age=0'])
        ->assertOk();

    // Reload via same-URL referer (e.g. redirect back after comment or router.reload) (ignored)
    $this->actingAs($this->member)
        ->withServerVariables(['REMOTE_ADDR' => '192.0.2.15'])
        ->get($userShowUrl, ['Referer' => $userShowUrl])
        ->assertOk();

    // Partial reload (ignored)
    $this->actingAs($this->member)
        ->withServerVariables(['REMOTE_ADDR' => '192.0.2.15'])
        ->get($userShowUrl, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $inertiaVersion,
            'X-Inertia-Partial-Data' => 'systems',
            'X-Inertia-Partial-Component' => 'Reports/UserShow',
        ])
        ->assertOk();

    expect(ReportAccessLog::query()->whereBelongsTo($this->report)->count())->toBe(1);

    // Navigating again from user index counts as a new access
    $this->actingAs($this->member)
        ->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])
        ->get($userShowUrl, ['Referer' => $userIndexUrl])
        ->assertOk();

    // Member who is NOT in report_recipients also gets logged
    $this->actingAs($this->otherMember)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
        ->get($userShowUrl, ['Referer' => $userIndexUrl])
        ->assertOk();

    $recipient->refresh();
    expect($recipient->access_count)->toBe(2)
        ->and($recipient->first_accessed_ip)->toBe('192.0.2.15')
        ->and($recipient->last_accessed_ip)->toBe('192.0.2.99');

    $logs = ReportAccessLog::query()->whereBelongsTo($this->report)->orderBy('id')->get();
    expect($logs)->toHaveCount(3)
        ->and($logs[0]->access_method)->toBe(ReportAccessMethod::Authenticated)
        ->and($logs[0]->report_recipient_id)->toBe($recipient->id)
        ->and($logs[0]->user_id)->toBe($this->member->id)
        ->and($logs[0]->browser)->toBe('Edge')
        ->and($logs[0]->os)->toBe('Windows')
        ->and($logs[2]->access_method)->toBe(ReportAccessMethod::Authenticated)
        ->and($logs[2]->report_recipient_id)->toBeNull()
        ->and($logs[2]->user_id)->toBe($this->otherMember->id)
        ->and($logs[2]->visitor_email)->toBe($this->otherMember->email);

    expect(ReportActivity::query()->whereBelongsTo($this->report)->where('action', 'user.accessed')->count())->toBe(3);

    Event::assertDispatched(ReportDeliveryUpdatedEvent::class, 3);
});

test('administrators accessing report routes do not generate access logs', function () {
    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $this->report]))
        ->assertOk();

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $this->report]))
        ->assertOk();

    $this->actingAs($this->admin)
        ->get(route('reports.user.show', [$this->team, $this->report]))
        ->assertOk();

    expect(ReportAccessLog::query()->whereBelongsTo($this->report)->count())->toBe(0)
        ->and(ReportActivity::query()->whereBelongsTo($this->report)->whereIn('action', ['public.accessed', 'user.accessed'])->count())->toBe(0);
});

test('access logs and summaries are exposed only to administrators and hidden from client views', function () {
    $token = 'token-visibility-check';
    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $this->report->id,
        'user_id' => $this->member->id,
        'name' => $this->member->name,
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    // 1 token access + 1 authenticated access by same member + 1 authenticated access by non-recipient member
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])
        ->get(route('reports.public.show', $token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Public')
            ->missing('accessLogs')
            ->missing('accessSummary')
            ->missing('recipients.0.last_accessed_at')
            ->missing('recipients.0.first_accessed_at')
            ->missing('recipients.0.access_count'));

    $this->actingAs($this->member)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.2'])
        ->get(route('reports.user.show', [$this->team, $this->report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/UserShow')
            ->missing('accessLogs')
            ->missing('accessSummary')
            ->missing('recipients.0.last_accessed_at')
            ->missing('recipients.0.access_count'));

    $this->actingAs($this->otherMember)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.3'])
        ->get(route('reports.user.show', [$this->team, $this->report]))
        ->assertOk();

    // Admin sees full logs and summaries on Show and Preview
    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $this->report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->has('accessLogs', 3)
            ->where('accessSummary.total_accesses', 3)
            ->where('accessSummary.unique_visitors', 2)
            ->where('accessSummary.token_accesses', 1)
            ->where('accessSummary.authenticated_accesses', 2)
            ->where('recipients.0.id', $recipient->id)
            ->where('recipients.0.access_count', 2)
            ->where('recipients.0.token_access_count', 1)
            ->where('recipients.0.authenticated_access_count', 1));

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $this->report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->has('accessLogs', 3)
            ->where('accessSummary.total_accesses', 3));
});

test('user agent parser identifies desktop, mobile, tablet, and bot clients accurately', function (
    ?string $userAgent,
    string $expectedDevice,
    ?string $expectedBrowser,
    ?string $expectedOs,
) {
    $parsed = UserAgentParser::parse($userAgent);

    expect($parsed['device_type'])->toBe($expectedDevice)
        ->and($parsed['browser'])->toBe($expectedBrowser)
        ->and($parsed['os'])->toBe($expectedOs);
})->with([
    'windows chrome' => [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        'desktop',
        'Chrome',
        'Windows',
    ],
    'macos safari' => [
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15',
        'desktop',
        'Safari',
        'macOS',
    ],
    'android mobile chrome' => [
        'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        'mobile',
        'Chrome',
        'Android',
    ],
    'ipad tablet' => [
        'Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
        'tablet',
        'Safari',
        'iOS',
    ],
    'whatsapp preview bot' => [
        'WhatsApp/2.24.20 A',
        'bot',
        'WhatsApp Preview',
        null,
    ],
    'empty user agent' => [
        null,
        'unknown',
        null,
        null,
    ],
]);
