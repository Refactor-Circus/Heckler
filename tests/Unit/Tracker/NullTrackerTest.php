<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerNotConfiguredException;
use RefactorCircus\Heckler\Domains\Tracker\Services\NullTracker;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;

/*
 * The null tracker (criterion 51).
 */

it('finds nothing and supports nothing', function (): void {
    $tracker = new NullTracker;

    expect($tracker->name())->toBe('null')
        ->and($tracker->target()->driver)->toBe('null')
        ->and($tracker->searchOpen('export', 5))->toBe([])
        ->and($tracker->find('FB-1'))->toBeNull()
        ->and($tracker->findByIdempotencyKey('key'))->toBeNull()
        ->and(array_filter(TrackerCapability::cases(), $tracker->supports(...)))->toBe([]);
});

it('refuses to write', function (Closure $write): void {
    expect(fn (): mixed => $write(new NullTracker))->toThrow(TrackerNotConfiguredException::class, 'HECKLER_TRACKER');
})->with([
    'create' => [fn (NullTracker $tracker): mixed => $tracker->create(new NewIssue('s', IssueBody::make(), null, [], null, 'k'))],
    'comment' => [fn (NullTracker $tracker): mixed => $tracker->comment('FB-1', IssueBody::make())],
]);
