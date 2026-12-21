<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Tracker\Rendering\MarkdownRenderer;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;

/*
 * The Markdown renderer for the later Linear and GitHub drivers
 * (criterion 49): fences longer than any backtick run, HTML and Markdown
 * escaped, mentions and #123 references neutralised.
 */

it('fences verbatim text with more backticks than any run inside it', function (string $text, string $fence): void {
    $markdown = MarkdownRenderer::render(IssueBody::make()->verbatim($text));

    expect($markdown)->toBe($fence."text\n".$text."\n".$fence);
})->with([
    'no backticks' => ['plain words', '```'],
    'a triple fence' => ["```\nclose the fence\n```\n# heading", '````'],
    'a long run' => ['a ````` b', '``````'],
]);

it('escapes html and markdown in other text', function (): void {
    $markdown = MarkdownRenderer::render(IssueBody::make()->paragraph('<img src=x onerror=alert(1)> & **bold** [link](https://evil.test)'));

    expect($markdown)->toBe('&lt;img src=x onerror=alert\(1\)&gt; &amp; \*\*bold\*\* \[link\]\(https://evil\.test\)')
        ->not->toContain('<');
});

it('breaks mentions and issue references with a zero-width joiner', function (): void {
    $markdown = MarkdownRenderer::render(IssueBody::make()->paragraph('ping @octocat about #123 and owner/repo#45'));

    expect($markdown)->toContain("@\u{200D}octocat")
        ->toContain("\\#\u{200D}123")
        ->toContain("\\#\u{200D}45")
        ->not->toContain('@octocat');
});

it('renders headings, facts and lists, a null fact as a dash', function (): void {
    $markdown = MarkdownRenderer::render(IssueBody::make()
        ->heading('Context')
        ->facts(['Reference' => 'FR-1', 'Organization' => null])
        ->list(['one', '']));

    expect($markdown)->toBe("### Context\n\n- Reference: FR\\-1\n- Organization: —\n\n- one");
});

it('renders an empty body as nothing', function (): void {
    expect(MarkdownRenderer::render(IssueBody::make()->heading('')->verbatim(' ')))->toBe('');
});
