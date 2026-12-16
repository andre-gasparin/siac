<?php

use App\Features\Reports\Agents\Support\ReportCommentTextProcessor;
use App\Features\Reports\Agents\Support\ReportTextDiff;

function feedbackCommentHtml(): string
{
    return '<p><span class="report-icon report-icon-info" data-report-icon="info">i</span> Olha eu achei muito bom mesmo, agente tava precisando de uma coisa assim faz tempo. '
        .'No começo eu fiquei meio em duvida se ia funcionar direito mais depois que comecei '
        .'<em><span style="color: #e11d48">a usar vi que facilita bastante no dia a dia</span></em>. '
        .'O pessoal que fez ta de parabens, concerteza vou recomendar pros meus amigos.</p>'
        .'<p></p>'
        .'<p><span class="report-icon report-icon-error" data-report-icon="error">x</span> Unica coisa que eu acho que podia melhorar e a parte de carregar as coisa quando a internet ta meio lenta, '
        .'as vezes demora um pouco pra abrir. <strong>Fora</strong> isso ta tudo otimo, eles foi muito atencioso quando eu precisei tirar uma duvida '
        .'e resolveram rapidinho. Valeu apena demais!</p>';
}

function feedbackCorrectedText(): string
{
    return 'Olha, eu achei muito bom mesmo, a gente estava precisando de uma coisa assim faz tempo. No começo eu fiquei meio em dúvida se ia funcionar direito, '
        .'mas depois que comecei a usar vi que facilita bastante no dia a dia. O pessoal que fez está de parabéns, com certeza vou recomendar pros meus amigos. '
        .'A única coisa que eu acho que podia melhorar é a parte de carregar as coisas quando a internet está meio lenta, às vezes demora um pouco pra abrir. '
        .'Fora isso, está tudo ótimo; eles foram muito atenciosos quando eu precisei tirar uma dúvida e resolveram rapidinho. Valeu a pena demais!';
}

test('diff shows only the changed words and ignores line break differences', function () {
    $segments = (new ReportTextDiff)->segments(
        "Os resultado está normal.\nValeu apena demais!",
        'Os resultados estão normais. Valeu a pena demais!',
    );

    expect($segments)->toBe([
        ['type' => 'equal', 'text' => 'Os '],
        ['type' => 'delete', 'text' => 'resultado está normal'],
        ['type' => 'insert', 'text' => 'resultados estão normais'],
        ['type' => 'equal', 'text' => ".\nValeu "],
        ['type' => 'delete', 'text' => 'apena'],
        ['type' => 'insert', 'text' => 'a pena'],
        ['type' => 'equal', 'text' => ' demais!'],
    ]);
});

test('applying diff hunks keeps the original paragraphs', function () {
    $diff = new ReportTextDiff;
    $original = "Linha um ta certa.\n\nLinha dois tambem.";

    expect($diff->apply($original, $diff->hunks($original, 'Linha um está certa. Linha dois também.')))
        ->toBe("Linha um está certa.\n\nLinha dois também.");
});

test('replacing the whole comment changes only wrong words and keeps paragraphs, icons and formatting', function () {
    $processor = new ReportCommentTextProcessor;
    $html = feedbackCommentHtml();

    $result = $processor->replaceInHtml($html, $processor->extractPlainText($html), feedbackCorrectedText());

    expect($result)->not->toBeNull()
        ->and(substr_count($result, '<p>'))->toBe(3)
        ->and($result)->toContain('data-report-icon="info">i</span> Olha, eu achei muito bom mesmo, a gente estava precisando')
        ->and($result)->toContain('<em><span style="color: #e11d48">a usar vi que facilita bastante no dia a dia</span></em>')
        ->and($result)->toContain('data-report-icon="error">x</span> A única coisa que eu acho que podia melhorar é a parte')
        ->and($result)->toContain('<strong>Fora</strong> isso, está tudo ótimo; eles foram muito atenciosos')
        ->and($result)->toContain('Valeu a pena demais!</p>')
        ->and($processor->extractPlainText($result))->toBe(
            'Olha, eu achei muito bom mesmo, a gente estava precisando de uma coisa assim faz tempo. No começo eu fiquei meio em dúvida se ia funcionar direito, '
            .'mas depois que comecei a usar vi que facilita bastante no dia a dia. O pessoal que fez está de parabéns, com certeza vou recomendar pros meus amigos.'
            ."\n"
            .'A única coisa que eu acho que podia melhorar é a parte de carregar as coisas quando a internet está meio lenta, às vezes demora um pouco pra abrir. '
            .'Fora isso, está tudo ótimo; eles foram muito atenciosos quando eu precisei tirar uma dúvida e resolveram rapidinho. Valeu a pena demais!',
        );
});

test('replacing text in the editor document keeps marks, paragraphs and parameter references', function () {
    $document = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'parameterReference', 'attrs' => ['ids' => [1], 'label' => 'Turbidez']],
                    ['type' => 'text', 'text' => ': os resultado '],
                    ['type' => 'text', 'text' => 'ta', 'marks' => [['type' => 'bold']]],
                    ['type' => 'text', 'text' => ' normal.'],
                ],
            ],
            [
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => 'Valeu apena.', 'marks' => [['type' => 'italic']]]],
            ],
        ],
    ];

    $updated = (new ReportCommentTextProcessor)->replaceInDocument(
        $document,
        "Turbidez: os resultado ta normal.\nValeu apena.",
        'Turbidez: os resultados estão normais. Valeu a pena.',
    );

    expect($updated['content'][0]['content'])->toBe([
        ['type' => 'parameterReference', 'attrs' => ['ids' => [1], 'label' => 'Turbidez']],
        ['type' => 'text', 'text' => ': os resultados '],
        ['type' => 'text', 'text' => 'estão', 'marks' => [['type' => 'bold']]],
        ['type' => 'text', 'text' => ' normais.'],
    ])->and($updated['content'][1]['content'])->toBe([
        ['type' => 'text', 'text' => 'Valeu a pena.', 'marks' => [['type' => 'italic']]],
    ]);
});

test('plain text replacement matches whole words only', function () {
    $processor = new ReportCommentTextProcessor;

    expect($processor->replaceInPlainText('agente tava ali e ta bom', 'ta', 'está'))
        ->toBe('agente tava ali e está bom')
        ->and($processor->replaceInPlainText('nada aqui', 'ta', 'está'))->toBeNull();
});

test('preview html marks removed and new words inside the original formatting', function () {
    $processor = new ReportCommentTextProcessor;
    $html = feedbackCommentHtml();

    $preview = $processor->previewHtml($html, $processor->extractPlainText($html), feedbackCorrectedText());

    expect($preview)->not->toBeNull()
        ->and(substr_count($preview, '<p>'))->toBe(3)
        ->and($preview)->toContain('data-report-icon="info">i</span> Olha<ins>,</ins> eu achei muito bom mesmo, <del>agente tava</del><ins>a gente estava</ins> precisando')
        ->and($preview)->toContain('<em><span style="color: #e11d48">a usar vi que facilita bastante no dia a dia</span></em>')
        ->and($preview)->toContain('<del>Unica</del><ins>A única</ins> coisa')
        ->and($preview)->toContain('<strong>Fora</strong> isso<del> ta</del><ins>, está</ins> tudo')
        ->and($preview)->toContain('Valeu <del>apena</del><ins>a pena</ins> demais!');
});

test('preview keeps each word in its own formatting when a change crosses marks', function () {
    $processor = new ReportCommentTextProcessor;
    $html = '<p>Os <strong>resultado</strong> está normal.</p>';

    expect($processor->previewHtml($html, 'Os resultado está normal.', 'Os resultados estão normal.'))
        ->toBe('<p>Os <strong><del>resultado</del><ins>resultados</ins></strong> <del>está</del><ins>estão</ins> normal.</p>')
        ->and($processor->previewHtml(null, '', "Novo texto.\nSegunda linha."))
        ->toBe('<p><ins>Novo texto.</ins></p><p><ins>Segunda linha.</ins></p>')
        ->and($processor->previewHtml($html, 'texto inexistente', 'outro'))->toBeNull();
});
