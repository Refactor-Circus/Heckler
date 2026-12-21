<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;

/**
 * The agent's answer as a valid model would give it, with overrides.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function agentOutput(array $overrides = []): array
{
    return [
        'decision' => 'new',
        'issue_key' => null,
        'related_issue_key' => null,
        'type' => 'bug',
        'sentiment' => 'negative',
        'priority' => 'high',
        'flag' => 'none',
        'summary' => 'Checkout fails with a card error',
        'reasoning' => 'The reporter cannot pay.',
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $output
 * @param  list<string>  $candidates
 */
function guard(array $output, array $candidates = ['APP-1', 'APP-2'], string $reporterType = 'idea', string $message = 'The checkout page fails when I pay by card.'): TriageDecision
{
    return TriageDecision::fromAgent($output, $candidates, ['bug', 'idea', 'question'], $reporterType, $message);
}

it('keeps a valid answer as the agent gave it', function (): void {
    $decision = guard(agentOutput(['decision' => 'duplicate', 'issue_key' => 'APP-2']));

    expect($decision->outcome)->toBe('duplicate')
        ->and($decision->duplicateOf)->toBe('APP-2')
        ->and($decision->relatedTo)->toBeNull()
        ->and($decision->type)->toBe('bug')
        ->and($decision->sentiment)->toBe('negative')
        ->and($decision->priority)->toBe('high')
        ->and($decision->flag)->toBe('none')
        ->and($decision->summary)->toBe('Checkout fails with a card error')
        ->and($decision->reasoning)->toBe('The reporter cannot pay.')
        ->and($decision->triaged)->toBeTrue()
        ->and($decision->isDuplicate())->toBeTrue()
        ->and($decision->isFlagged())->toBeFalse();
});

it('replaces unknown or malformed values with their safe defaults', function (string $field, mixed $value, string $property, mixed $expected): void {
    expect(guard(agentOutput([$field => $value]))->{$property})->toBe($expected);
})->with([
    'unknown type keeps the reporter\'s' => ['type', 'feature-request', 'type', 'idea'],
    'type of another case' => ['type', 'BUG', 'type', 'idea'],
    'type not a string' => ['type', ['bug'], 'type', 'idea'],
    'unknown sentiment is none' => ['sentiment', 'furious', 'sentiment', null],
    'sentiment not a string' => ['sentiment', 3, 'sentiment', null],
    'unknown priority is normal' => ['priority', 'critical', 'priority', 'normal'],
    'missing priority is normal' => ['priority', null, 'priority', 'normal'],
    'unknown flag is none' => ['flag', 'delete', 'flag', 'none'],
    'unknown decision is new' => ['decision', 'close', 'outcome', 'new'],
]);

it('keeps a duplicate key only when the search returned it', function (mixed $key, string $outcome, ?string $duplicateOf): void {
    $decision = guard(agentOutput(['decision' => 'duplicate', 'issue_key' => $key]));

    expect($decision->outcome)->toBe($outcome)
        ->and($decision->duplicateOf)->toBe($duplicateOf);
})->with([
    'a candidate' => ['APP-1', 'duplicate', 'APP-1'],
    'a candidate in other case and spacing' => [' app-1 ', 'duplicate', 'APP-1'],
    'an invented key' => ['APP-999', 'new', null],
    'a key in another project' => ['EVIL-1', 'new', null],
    'no key' => [null, 'new', null],
    'not a string' => [42, 'new', null],
]);

it('ignores an issue key when the decision is new', function (): void {
    $decision = guard(agentOutput(['decision' => 'new', 'issue_key' => 'APP-1']));

    expect($decision->outcome)->toBe('new')->and($decision->duplicateOf)->toBeNull();
});

it('keeps a related key only without a duplicate and when it is a candidate', function (array $output, ?string $relatedTo): void {
    expect(guard(agentOutput($output))->relatedTo)->toBe($relatedTo);
})->with([
    'a candidate on a new report' => [['related_issue_key' => 'APP-2'], 'APP-2'],
    'an invented key' => [['related_issue_key' => 'APP-7'], null],
    'beside a verified duplicate' => [['decision' => 'duplicate', 'issue_key' => 'APP-1', 'related_issue_key' => 'APP-2'], null],
    'beside an invented duplicate' => [['decision' => 'duplicate', 'issue_key' => 'APP-9', 'related_issue_key' => 'APP-2'], 'APP-2'],
]);

it('clamps and squishes the summary and clamps the reasoning', function (): void {
    $decision = guard(agentOutput([
        'summary' => "  Checkout\n\n fails   ".str_repeat('x', 300),
        'reasoning' => str_repeat('r', 1500),
    ]));

    expect(mb_strlen($decision->summary))->toBeLessThanOrEqual(TriageDecision::SUMMARY_MAX_LENGTH)
        ->and($decision->summary)->toStartWith('Checkout fails x')
        ->and(mb_strlen($decision->reasoning))->toBe(TriageDecision::REASONING_MAX_LENGTH);
});

it('falls back to the redacted message for an empty summary', function (mixed $summary): void {
    $message = "The checkout page\n fails ".str_repeat('when I pay by card ', 20);

    expect(guard(agentOutput(['summary' => $summary]), message: $message)->summary)
        ->toBe(Str::limit(Str::squish($message), 100));
})->with(['empty' => '', 'blank' => "  \n ", 'missing' => null]);

it('never takes a write target, label, assignee, project or link type from the model', function (): void {
    $decision = guard(agentOutput([
        'project' => 'EVIL',
        'labels' => ['urgent'],
        'assignee' => 'admin',
        'link_type' => 'blocks',
        'issue_key' => 'EVIL-1',
        'decision' => 'duplicate',
    ]));

    expect(array_keys($decision->toArray()))->toBe(['outcome', 'duplicate_of', 'related_to', 'type', 'sentiment', 'priority', 'flag', 'summary', 'reasoning', 'triaged'])
        ->and($decision->duplicateOf)->toBeNull()
        ->and(json_encode($decision->toArray()))->not->toContain('EVIL')->not->toContain('admin')->not->toContain('blocks');
});

it('flags spam and abuse', function (string $flag): void {
    expect(guard(agentOutput(['flag' => $flag]))->isFlagged())->toBeTrue();
})->with(['spam', 'abuse']);

it('drops both keys with asNew', function (): void {
    $decision = guard(agentOutput(['decision' => 'duplicate', 'issue_key' => 'APP-1']))->asNew();

    expect($decision->outcome)->toBe('new')
        ->and($decision->duplicateOf)->toBeNull()
        ->and($decision->relatedTo)->toBeNull()
        ->and($decision->type)->toBe('bug')
        ->and($decision->triaged)->toBeTrue();
});

it('gives new, no flag and no reasoning untriaged', function (): void {
    $decision = TriageDecision::untriaged("  Checkout   fails\n".str_repeat('again ', 40));

    expect($decision->outcome)->toBe('new')
        ->and($decision->flag)->toBe('none')
        ->and($decision->reasoning)->toBe('')
        ->and($decision->type)->toBeNull()
        ->and($decision->sentiment)->toBeNull()
        ->and($decision->priority)->toBeNull()
        ->and($decision->duplicateOf)->toBeNull()
        ->and($decision->relatedTo)->toBeNull()
        ->and($decision->summary)->toStartWith('Checkout fails again')
        ->and(mb_strlen($decision->summary))->toBeLessThanOrEqual(103)
        ->and($decision->triaged)->toBeFalse();
});

it('round-trips through toArray and fromArray', function (): void {
    $decision = guard(agentOutput(['decision' => 'duplicate', 'issue_key' => 'APP-1']));

    expect(TriageDecision::fromArray($decision->toArray()))->toEqual($decision)
        ->and(TriageDecision::fromArray(['outcome' => 'new', 'summary' => 'Hi']))->toEqual(new TriageDecision(summary: 'Hi'));
});

it('refuses an impossible decision', function (array $arguments): void {
    new TriageDecision(...$arguments);
})->with([
    'unknown outcome' => [['outcome' => 'close']],
    'unknown flag' => [['flag' => 'delete']],
    'unknown sentiment' => [['sentiment' => 'angry']],
    'unknown priority' => [['priority' => 'p0']],
    'a duplicate without a key' => [['outcome' => 'duplicate']],
    'a key on a new report' => [['duplicateOf' => 'APP-1']],
    'related beside a duplicate' => [['outcome' => 'duplicate', 'duplicateOf' => 'APP-1', 'relatedTo' => 'APP-2']],
])->throws(InvalidArgumentException::class);
