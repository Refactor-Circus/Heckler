<?php

declare(strict_types=1);

use PHPUnit\Framework\AssertionFailedError;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;
use RefactorCircus\Heckler\Domains\Tracker\Values\AttachmentUpload;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * The recording fake (criterion 62) that later tests drive the pipeline and
 * sync with.
 */

function fakeNewIssue(string $idempotencyKey = '01JKEY'): NewIssue
{
    return new NewIssue('Export is broken', IssueBody::make()->verbatim('It broke'), 'Bug', [], 'high', $idempotencyKey);
}

it('supports only the capabilities it is given', function (): void {
    $fake = Heckler::fakeTracker([TrackerCapability::LinksIssues]);

    expect($fake->supports(TrackerCapability::LinksIssues))->toBeTrue()
        ->and($fake->supports(TrackerCapability::UploadsAttachments))->toBeFalse()
        ->and(app(Tracker::class))->toBe($fake);
});

it('records creates and finds them by key and idempotency key', function (): void {
    $fake = Heckler::fakeTracker();

    $issue = $fake->create(fakeNewIssue());

    expect($fake->find($issue->key))->toBe($issue)
        ->and($fake->findByIdempotencyKey('01JKEY'))->toBe($issue)
        ->and($fake->findByIdempotencyKey('other'))->toBeNull();

    $fake->assertCreated();
    $fake->assertCreated(fn (NewIssue $new): bool => $new->trackerType === 'Bug');

    expect(fn () => $fake->assertCreated(fn (NewIssue $new): bool => $new->trackerType === 'Story'))->toThrow(AssertionFailedError::class);
});

it('records comments, links, attachments and redactions on seeded issues', function (): void {
    $fake = Heckler::fakeTracker();
    $fake->seed('FAKE-7', summary: 'Export is broken');
    $fake->seed('FAKE-8');

    $commentId = $fake->comment('FAKE-7', IssueBody::make()->paragraph('Reported again'));
    $fake->linkRelated('FAKE-8', 'FAKE-7');
    $fake->attach('FAKE-7', new AttachmentUpload('a.png', 'image/png', fopen('php://memory', 'r'), 0));
    $fake->redactComment('FAKE-7', $commentId, IssueBody::make()->paragraph('erased'));

    $fake->assertCommented('FAKE-7', fn (IssueBody $body): bool => $body->toPlainText() === 'Reported again');
    $fake->assertLinked('FAKE-8', 'FAKE-7');

    expect($fake->attachments())->toHaveCount(1)
        ->and($fake->redactions()[0]['commentId'])->toBe($commentId)
        ->and(fn () => $fake->assertCommented('FAKE-8'))->toThrow(AssertionFailedError::class)
        ->and(fn () => $fake->assertNothingWritten())->toThrow(AssertionFailedError::class);
});

it('refuses writes to issues outside its target', function (): void {
    $fake = Heckler::fakeTracker();
    $fake->seed('FAKE-7');
    $fake->lose('FAKE-7');

    expect(fn (): string => $fake->comment('FAKE-7', IssueBody::make()))->toThrow(TrackerTargetViolationException::class)
        ->and(fn () => $fake->linkRelated('FAKE-7', 'OTHER-1'))->toThrow(TrackerTargetViolationException::class)
        ->and($fake->find('FAKE-7'))->toBeNull();

    $fake->assertNothingWritten();
});

it('transitions an issue, as sync tests need', function (): void {
    $fake = Heckler::fakeTracker();
    $fake->seed('FAKE-7');

    $fake->transition('FAKE-7', IssueStateCategory::Done);

    expect($fake->find('FAKE-7')?->state)->toBe(IssueStateCategory::Done)
        ->and($fake->find('FAKE-7')?->resolution)->toBe(IssueResolution::Completed);

    $fake->transition('FAKE-7', IssueStateCategory::Cancelled, IssueResolution::Duplicate);

    expect($fake->find('FAKE-7')?->resolution)->toBe(IssueResolution::Duplicate);

    $fake->transition('FAKE-7', IssueStateCategory::Started);

    expect($fake->find('FAKE-7')?->resolution)->toBeNull()
        ->and($fake->find('FAKE-7')?->isOpen())->toBeTrue();
});

it('searches seeded open issues and records the search', function (): void {
    $fake = Heckler::fakeTracker();
    $fake->seed('FAKE-7', summary: 'Export is broken');
    $fake->seed('FAKE-8', IssueStateCategory::Done);

    expect(array_map(fn ($issue): string => $issue->key, $fake->searchOpen('export', 5)))->toBe(['FAKE-7'])
        ->and($fake->searchOpen('', 5))->toBe([])
        ->and($fake->searches())->toBe([['terms' => 'export', 'limit' => 5], ['terms' => '', 'limit' => 5]]);
});

it('throws a rate limit on the next call only', function (): void {
    $fake = Heckler::fakeTracker();
    $fake->rateLimitNext(42);

    expect(fn () => $fake->searchOpen('export', 5))->toThrow(fn (TrackerRateLimitedException $exception) => expect($exception->retryAfterSeconds)->toBe(42))
        ->and($fake->searchOpen('export', 5))->toBe([]);
});

it('passes assertNothingWritten when only reads happened', function (): void {
    $fake = Heckler::fakeTracker();
    $fake->find('FAKE-1');
    $fake->searchOpen('x', 1);

    $fake->assertNothingWritten();
});
