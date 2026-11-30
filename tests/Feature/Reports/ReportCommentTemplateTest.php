<?php

use App\Models\ReportCommentTemplate;
use App\Models\Team;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->regularUser = User::factory()->create(['is_admin' => false]);

    $this->team = Team::factory()->create();
    $this->otherTeam = Team::factory()->create();

    $this->team->members()->attach([$this->admin->id, $this->regularUser->id], ['role' => 'admin']);
    $this->otherTeam->members()->attach([$this->admin->id], ['role' => 'admin']);
});

test('admin can list global comment templates across teams', function () {
    $second = ReportCommentTemplate::factory()->create([
        'created_by' => $this->admin->id,
        'body' => 'Valores dentro dos limites estabelecidos.',
    ]);

    $first = ReportCommentTemplate::factory()->create([
        'created_by' => $this->admin->id,
        'body' => 'Apresentou elevação pontual no período.',
    ]);

    $responseTeamA = $this->actingAs($this->admin)
        ->getJson(route('reports.comment-templates.index', ['current_team' => $this->team]));

    $responseTeamA->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.id', $first->id)
        ->assertJsonPath('0.body', 'Apresentou elevação pontual no período.')
        ->assertJsonPath('1.id', $second->id)
        ->assertJsonPath('1.body', 'Valores dentro dos limites estabelecidos.');

    $responseTeamB = $this->actingAs($this->admin)
        ->getJson(route('reports.comment-templates.index', ['current_team' => $this->otherTeam]));

    $responseTeamB->assertOk()
        ->assertJsonCount(2);
});

test('admin can store a new global comment template with status and parameter names', function () {
    $response = $this->actingAs($this->admin)
        ->postJson(route('reports.comment-templates.store', ['current_team' => $this->team]), [
            'status' => 'warning',
            'parameter_names' => [' pH ', 'Turbidez', 'pH'],
            'body' => '  Necessário ajuste de dosagem do produto químico.  ',
        ]);

    $response->assertCreated()
        ->assertJsonPath('status', 'warning')
        ->assertJsonPath('parameter_names', ['pH', 'Turbidez'])
        ->assertJsonPath('body', 'Necessário ajuste de dosagem do produto químico.');

    $template = ReportCommentTemplate::query()->firstOrFail();

    expect($template->created_by)->toBe($this->admin->id)
        ->and($template->status)->toBe('warning')
        ->and($template->parameter_names)->toBe(['pH', 'Turbidez'])
        ->and($template->body)->toBe('Necessário ajuste de dosagem do produto químico.');
});

test('admin can update an existing comment template', function () {
    $template = ReportCommentTemplate::factory()->create([
        'created_by' => $this->admin->id,
        'status' => 'info',
        'parameter_names' => ['pH'],
        'body' => 'Texto antigo',
    ]);

    $response = $this->actingAs($this->admin)
        ->putJson(route('reports.comment-templates.update', [
            'current_team' => $this->team,
            'comment_template' => $template->id,
        ]), [
            'status' => 'error',
            'parameter_names' => ['Cloro', 'Condutividade'],
            'body' => 'Texto atualizado para o relatório.',
        ]);

    $response->assertOk()
        ->assertJsonPath('id', $template->id)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('parameter_names', ['Cloro', 'Condutividade'])
        ->assertJsonPath('body', 'Texto atualizado para o relatório.');

    $template->refresh();

    expect($template->status)->toBe('error')
        ->and($template->parameter_names)->toBe(['Cloro', 'Condutividade'])
        ->and($template->body)->toBe('Texto atualizado para o relatório.');
});

test('comment template rejects invalid status', function () {
    $this->actingAs($this->admin)
        ->postJson(route('reports.comment-templates.store', ['current_team' => $this->team]), [
            'status' => 'invalid-status',
            'body' => 'Texto válido.',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
});

test('admin can delete a comment template', function () {
    $template = ReportCommentTemplate::factory()->create([
        'created_by' => $this->admin->id,
        'body' => 'Comentário temporário',
    ]);

    $response = $this->actingAs($this->admin)
        ->deleteJson(route('reports.comment-templates.destroy', [
            'current_team' => $this->team,
            'comment_template' => $template->id,
        ]));

    $response->assertNoContent();

    $this->assertDatabaseMissing('report_comment_templates', [
        'id' => $template->id,
    ]);
});

test('comment template body cannot be empty or whitespace only', function (string $invalidBody) {
    $this->actingAs($this->admin)
        ->postJson(route('reports.comment-templates.store', ['current_team' => $this->team]), [
            'body' => $invalidBody,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body']);
})->with([
    'empty' => '',
    'spaces' => '   ',
    'newlines' => "\n\t  ",
]);

test('non-admin user cannot access comment templates endpoints', function () {
    $template = ReportCommentTemplate::factory()->create([
        'created_by' => $this->admin->id,
        'body' => 'Comentário restrito',
    ]);

    $this->actingAs($this->regularUser)
        ->getJson(route('reports.comment-templates.index', ['current_team' => $this->team]))
        ->assertForbidden();

    $this->actingAs($this->regularUser)
        ->postJson(route('reports.comment-templates.store', ['current_team' => $this->team]), [
            'body' => 'Tentativa não autorizada',
        ])
        ->assertForbidden();

    $this->actingAs($this->regularUser)
        ->putJson(route('reports.comment-templates.update', [
            'current_team' => $this->team,
            'comment_template' => $template->id,
        ]), [
            'body' => 'Tentativa de edição',
        ])
        ->assertForbidden();

    $this->actingAs($this->regularUser)
        ->deleteJson(route('reports.comment-templates.destroy', [
            'current_team' => $this->team,
            'comment_template' => $template->id,
        ]))
        ->assertForbidden();
});
