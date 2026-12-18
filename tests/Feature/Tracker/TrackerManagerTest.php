<?php

declare(strict_types=1);

use Illuminate\Contracts\Container\Container;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraTracker;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerNotConfiguredException;
use RefactorCircus\Heckler\Domains\Tracker\Services\NullTracker;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Domains\Tracker\Testing\FakeTracker;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * The manager (criterion 50): `heckler.tracker.driver` resolves to jira,
 * null or a registered driver, per call; an unknown name throws.
 */

it('is a singleton that resolves the null tracker by default', function (): void {
    expect(app(TrackerManager::class))->toBe(app(TrackerManager::class))
        ->and(app(Tracker::class))->toBeInstanceOf(NullTracker::class);
});

it('resolves the jira driver', function (): void {
    config(['heckler.tracker.driver' => 'jira']);

    expect(app(Tracker::class))->toBeInstanceOf(JiraTracker::class)
        ->and(app(TrackerManager::class)->driver('null'))->toBeInstanceOf(NullTracker::class);
});

it('reads the driver on every resolve', function (): void {
    expect(app(Tracker::class))->toBeInstanceOf(NullTracker::class);

    config(['heckler.tracker.driver' => 'jira']);

    expect(app(Tracker::class))->toBeInstanceOf(JiraTracker::class);
});

it('resolves a driver registered with extendTracker', function (): void {
    $linear = new FakeTracker(name: 'linear');
    Heckler::extendTracker('linear', function (Container $app) use ($linear): Tracker {
        expect($app)->toBe(app());

        return $linear;
    });

    config(['heckler.tracker.driver' => 'linear']);

    expect(app(Tracker::class))->toBe($linear)
        ->and(app(TrackerManager::class)->names())->toBe(['jira', 'null', 'linear']);
});

it('throws for an unknown driver, naming it', function (): void {
    config(['heckler.tracker.driver' => 'trello']);

    expect(fn (): Tracker => app(Tracker::class))->toThrow(TrackerNotConfiguredException::class, '[trello]');
});

it('swaps in the fake for every name', function (): void {
    config(['heckler.tracker.driver' => 'jira']);

    $fake = Heckler::fakeTracker();

    expect(app(Tracker::class))->toBe($fake)
        ->and(app(TrackerManager::class)->driver('null'))->toBe($fake);
});
