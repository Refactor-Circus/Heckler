<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Tracker\Rendering\AdfRenderer;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;

/*
 * The Jira renderer (criterion 49): text nodes only, no marks; verbatim as
 * a codeBlock; no empty nodes; a null fact as "—".
 */

/**
 * Every inline node of an ADF document.
 *
 * @param  array<array-key, mixed>  $node
 * @return list<array<array-key, mixed>>
 */
function adfInlineNodes(array $node): array
{
    $found = [];

    foreach ((array) ($node['content'] ?? []) as $child) {
        if (! is_array($child)) {
            continue;
        }

        if (! isset($child['content'])) {
            $found[] = $child;
        }

        array_push($found, ...adfInlineNodes($child));
    }

    return $found;
}

it('renders every block as plain text nodes with no marks', function (): void {
    $document = AdfRenderer::render(IssueBody::make()
        ->heading('Report')
        ->paragraph('See **bold** and [a link](https://evil.test) and @here')
        ->verbatim("line one\nline two")
        ->facts(['Reference' => 'FR-1', 'Page' => '/settings'])
        ->list(['first', 'second']));

    $inline = adfInlineNodes($document);

    expect($document['type'])->toBe('doc')
        ->and($document['version'])->toBe(1)
        ->and($inline)->not->toBeEmpty()
        ->and(array_unique(array_map(fn (array $node): mixed => $node['type'], $inline)))->toBe(['text'])
        ->and(array_filter($inline, fn (array $node): bool => array_key_exists('marks', $node)))->toBeEmpty()
        ->and(array_map(fn (array $node): mixed => $node['text'], $inline))->toBe([
            'Report',
            'See **bold** and [a link](https://evil.test) and @here',
            "line one\nline two",
            'Reference: FR-1',
            'Page: /settings',
            'first',
            'second',
        ]);
});

it('puts verbatim text in a code block, as written', function (): void {
    $document = AdfRenderer::render(IssueBody::make()->verbatim("<script>alert(1)</script>\n  indented"));

    expect($document['content'])->toBe([
        ['type' => 'codeBlock', 'content' => [['type' => 'text', 'text' => "<script>alert(1)</script>\n  indented"]]],
    ]);
});

it('gives no node for empty text', function (IssueBody $body): void {
    expect(AdfRenderer::render($body)['content'])->toBe([]);
})->with([
    'heading' => [IssueBody::make()->heading('')],
    'whitespace heading' => [IssueBody::make()->heading("  \n ")],
    'paragraph' => [IssueBody::make()->paragraph('')],
    'verbatim' => [IssueBody::make()->verbatim('')],
    'list' => [IssueBody::make()->list(['', ' '])],
    'facts' => [IssueBody::make()->facts([])],
]);

it('renders a null or empty fact as a dash', function (): void {
    $document = AdfRenderer::render(IssueBody::make()->facts(['Organization' => null, 'Client' => '']));

    expect(array_map(fn (array $node): mixed => $node['text'], adfInlineNodes($document)))->toBe(['Organization: —', 'Client: —']);
});

it('splits a multi-line paragraph into paragraphs and strips control characters', function (): void {
    $document = AdfRenderer::render(IssueBody::make()->paragraph("one\r\n\r\ntwo\x07"));

    expect($document['content'])->toBe([
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'one']]],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'two']]],
    ]);
});
