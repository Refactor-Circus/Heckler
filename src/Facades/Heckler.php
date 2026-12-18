<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Facades;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Facade;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Testing\FakeTracker;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Domains\Triage\Testing\FakeTriager;
use RefactorCircus\Heckler\Support\Organization;
use Throwable;
use UnitEnum;

/**
 * @method static \RefactorCircus\Heckler\Heckler gateUsing(Closure $gate)
 * @method static bool allows(string $switch, ?Authenticatable $user)
 * @method static \RefactorCircus\Heckler\Heckler organizationUsing(?Closure $resolver)
 * @method static Organization|null organizationFor(Authenticatable $user)
 * @method static \RefactorCircus\Heckler\Heckler factsUsing(?Closure $facts)
 * @method static array<string, ?string> facts(Model $report)
 * @method static \RefactorCircus\Heckler\Heckler redactUsing(Closure $rule)
 * @method static list<Closure(string, string): string> redactionRules()
 * @method static \RefactorCircus\Heckler\Heckler scanAttachmentsUsing(?Closure $scanner)
 * @method static Closure|null attachmentScanner()
 * @method static \RefactorCircus\Heckler\Heckler reportUrlUsing(?Closure $url)
 * @method static string|null reportUrl(Model $report)
 * @method static \RefactorCircus\Heckler\Heckler notifyUsing(?Closure $notifier)
 * @method static Closure|null notifier()
 * @method static bool notifiedByHost(Model $report, UnitEnum $from, UnitEnum $to)
 * @method static \RefactorCircus\Heckler\Heckler extendTracker(string $name, Closure $creator)
 * @method static FakeTracker fakeTracker(array<int, TrackerCapability> $capabilities = [], string $name = 'fake')
 * @method static FakeTriager fakeTriage(array<array-key, TriageDecision|array<array-key, mixed>|Throwable> $decisions = [])
 *
 * @see \RefactorCircus\Heckler\Heckler
 */
class Heckler extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\Heckler\Heckler::class;
    }
}
