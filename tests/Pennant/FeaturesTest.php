<?php

declare(strict_types=1);

use Laravel\Pennant\Feature;
use RefactorCircus\Heckler\Domains\Attachment\Support\AttachmentRules;
use RefactorCircus\Heckler\Domains\Report\Support\Submissions;
use RefactorCircus\Heckler\Domains\Sync\Flows\SyncIssueFlow;
use RefactorCircus\Heckler\Facades\Heckler;
use RefactorCircus\Keystone\Features\Features;

it('defines a flag for each of its features', function (): void {
    expect(Feature::defined())->toContain('heckler.api', 'heckler.mcp', 'heckler.history.api', 'heckler.history.mcp', 'heckler.cortex', 'heckler.feedback', 'heckler.submissions', 'heckler.attachments', 'heckler.triage', 'heckler.filing', 'heckler.notifications', 'heckler.sync-webhooks');
});

it('takes reports from the one user whose flag is on', function (): void {
    $user = user();
    Feature::for(null)->deactivate('heckler.submissions');
    Feature::for($user)->activate('heckler.submissions');

    expect(Submissions::open($user))->toBeTrue()
        ->and(Submissions::open(user('Grace Hopper')))->toBeFalse();

    Feature::for(null)->deactivate('heckler.feedback');
    Feature::for($user)->deactivate('heckler.feedback');

    expect(Submissions::open($user))->toBeFalse();
});

it('still asks the host gate while the flag is on', function (): void {
    Heckler::gateUsing(fn (): bool => false);

    expect(Heckler::allows('feedback', user()))->toBeFalse();
});

it('accepts files only while the attachments flag is on', function (): void {
    expect(AttachmentRules::forUpload())->toBe(['attachments' => ['prohibited']]);

    Feature::for(null)->activate('heckler.attachments');

    expect(AttachmentRules::forUpload())->toHaveKey('attachments.*');
});

it('does nothing with a tracker webhook while its flag is off', function (): void {
    Feature::for(null)->deactivate('heckler.sync-webhooks');

    expect(app(SyncIssueFlow::class)->handle(['issue' => ['key' => 'ABC-1']]))->toBe(['event' => null, 'issue' => null, 'synced' => false]);
});

it('keeps the unsubscribe link open while the API flag is off', function (): void {
    $route = app('router')->getRoutes()->getByName('heckler.reports.unsubscribe');

    expect($route)->not->toBeNull()
        ->and($route?->gatherMiddleware())->not->toContain(...app(Features::class)->middleware('heckler.api'));
});
