<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Domains\Tracker\Testing\FakeTracker;
use RefactorCircus\Heckler\Domains\Triage\Contracts\Triager;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Domains\Triage\Testing\FakeTriager;
use RefactorCircus\Heckler\Support\Organization;
use RefactorCircus\Keystone\Features\Features;
use Throwable;
use UnitEnum;

/**
 * Heckler's entry point for application code: the host hooks.
 *
 * Each hook is a closure the host sets once, at boot, from a service
 * provider. Heckler calls it every time it needs the answer, so nothing a
 * request decides is kept in this singleton (Octane-safe):
 *
 *     Heckler::gateUsing(fn (string $switch, ?Authenticatable $user): bool => $user === null || Plans::allow($user, $switch));
 *     Heckler::organizationUsing(fn (Authenticatable $user): ?Model => $user->currentTeam);
 */
class Heckler
{
    public const string FEEDBACK = 'feedback';

    public const string SUBMIT = 'submit';

    public const string FILING = 'filing';

    /**
     * The switches a gate is asked about: `feedback` (the whole feature),
     * `submit` (new reports) and `filing` (tracker writes).
     *
     * @var list<string>
     */
    public const array SWITCHES = [self::FEEDBACK, self::SUBMIT, self::FILING];

    /**
     * @var (Closure(string, Authenticatable|null): bool)|null
     */
    private ?Closure $gate = null;

    /**
     * @var (Closure(Authenticatable): (Model|array{type: string, id: int|string, name?: string|null}|null))|null
     */
    private ?Closure $organization = null;

    /**
     * @var (Closure(Model): array<array-key, mixed>)|null
     */
    private ?Closure $facts = null;

    /**
     * @var list<Closure(string, string): string>
     */
    private array $redactionRules = [];

    private ?Closure $scanner = null;

    /**
     * @var (Closure(Model): ?string)|null
     */
    private ?Closure $reportUrl = null;

    private ?Closure $notifier = null;

    /**
     * Decide the `feedback`, `submit` and `filing` switches. The gate is
     * given the switch and the user (null where there is none, such as a
     * queued job) and asked on every check. With no gate every switch
     * passes; with `heckler.enabled` off none does.
     *
     * @param  Closure(string, Authenticatable|null): bool  $gate
     */
    public function gateUsing(Closure $gate): static
    {
        $this->gate = $gate;

        return $this;
    }

    /**
     * Whether a switch is on for the user: the `feedback` feature first
     * (`heckler.enabled` without Pennant), then the host's gate.
     *
     * @throws InvalidArgumentException for a switch Heckler does not have
     */
    public function allows(string $switch, ?Authenticatable $user): bool
    {
        if (! in_array($switch, self::SWITCHES, true)) {
            throw new InvalidArgumentException("Heckler has no [{$switch}] switch; use one of: ".implode(', ', self::SWITCHES).'.');
        }

        if (! app(Features::class)->activeFor('heckler.feedback', $user)) {
            return false;
        }

        return $this->gate === null || ($this->gate)($switch, $user) === true;
    }

    /**
     * Resolve the organization a reporter belongs to, for the per-organization
     * rate limit, the report's scope and the tracker's display name. The
     * closure returns a model (its morph class and key; its `name` attribute
     * as the display name), an array `['type' => ..., 'id' => ..., 'name' => ...]`,
     * or null for none.
     *
     * @param  (Closure(Authenticatable $user): (Model|array{type: string, id: int|string, name?: string|null}|null))|null  $resolver
     */
    public function organizationUsing(?Closure $resolver): static
    {
        $this->organization = $resolver;

        return $this;
    }

    /**
     * The reporter's organization, or null when the host resolves none.
     */
    public function organizationFor(Authenticatable $user): ?Organization
    {
        $organization = $this->organization === null ? null : ($this->organization)($user);

        if ($organization instanceof Model) {
            $name = $organization->getAttribute('name');

            return new Organization($organization->getMorphClass(), (string) $organization->getKey(), is_string($name) ? $name : null);
        }

        if (! is_array($organization)) {
            return null;
        }

        $name = $organization['name'] ?? null;

        return new Organization((string) $organization['type'], (string) $organization['id'], is_string($name) ? $name : null);
    }

    /**
     * Add facts about a report to the issue body (plan, account, region):
     * label => value, a null value rendering as "—". They are redacted with
     * the rest before filing.
     *
     * @param  (Closure(Model $report): array<string, ?string>)|null  $facts  given the ReportModel
     */
    public function factsUsing(?Closure $facts): static
    {
        $this->facts = $facts;

        return $this;
    }

    /**
     * The host's facts about a report; entries that are not a string label
     * with a string or null value are dropped.
     *
     * @return array<string, ?string>
     */
    public function facts(Model $report): array
    {
        if ($this->facts === null) {
            return [];
        }

        $facts = [];

        foreach (($this->facts)($report) as $label => $value) {
            if (is_string($label) && ($value === null || is_string($value))) {
                $facts[$label] = $value;
            }
        }

        return $facts;
    }

    /**
     * Add a redaction rule, run after the default patterns on every text
     * that is redacted. It is given the text and the field (`message`,
     * `page`, `public_note`, `metadata.{key}`) and returns the text; mark
     * what it removes `[redacted:{kind}]` so it is counted. Rules run in the
     * order they were added.
     *
     * @param  Closure(string $text, string $field): string  $rule
     */
    public function redactUsing(Closure $rule): static
    {
        $this->redactionRules[] = $rule;

        return $this;
    }

    /**
     * The host's redaction rules, in the order they were added.
     *
     * @return list<Closure(string, string): string>
     */
    public function redactionRules(): array
    {
        return $this->redactionRules;
    }

    /**
     * Scan each stored attachment, queued. The closure is given the
     * AttachmentModel and returns a ScanResult (clean or infected). With no
     * scanner every attachment is `unscanned`.
     */
    public function scanAttachmentsUsing(?Closure $scanner): static
    {
        $this->scanner = $scanner;

        return $this;
    }

    /**
     * The host's attachment scanner, or null.
     */
    public function attachmentScanner(): ?Closure
    {
        return $this->scanner;
    }

    /**
     * Link a reporter's notification to the report in the host's UI.
     *
     * @param  (Closure(Model $report): ?string)|null  $url  given the ReportModel
     */
    public function reportUrlUsing(?Closure $url): static
    {
        $this->reportUrl = $url;

        return $this;
    }

    /**
     * The report's URL in the host's UI, or null.
     */
    public function reportUrl(Model $report): ?string
    {
        $url = $this->reportUrl === null ? null : ($this->reportUrl)($report);

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Send the host's own message when a report's public status changes.
     * The closure is given the ReportModel and the PublicStatus it moved
     * from and to; returning true skips Heckler's notification.
     */
    public function notifyUsing(?Closure $notifier): static
    {
        $this->notifier = $notifier;

        return $this;
    }

    /**
     * The host's notifier, or null.
     */
    public function notifier(): ?Closure
    {
        return $this->notifier;
    }

    /**
     * Whether the host's notifier sent its own message for this change (and
     * so Heckler's is skipped). False with no notifier.
     */
    public function notifiedByHost(Model $report, UnitEnum $from, UnitEnum $to): bool
    {
        return $this->notifier !== null && ($this->notifier)($report, $from, $to) === true;
    }

    /**
     * Register an issue tracker driver, chosen by naming it in
     * `heckler.tracker.driver`. The closure is given the container and
     * called on every resolve, so the driver reads its config per call:
     *
     *     Heckler::extendTracker('linear', fn (Container $app): Tracker => $app->make(LinearTracker::class));
     *
     * @param  Closure(Container): Tracker  $creator
     */
    public function extendTracker(string $name, Closure $creator): static
    {
        app(TrackerManager::class)->extend($name, $creator);

        return $this;
    }

    /**
     * Answer every tracker resolve with a recording fake, for tests, and
     * return it. It supports only the capabilities given.
     *
     * @param  list<TrackerCapability>  $capabilities
     */
    public function fakeTracker(array $capabilities = [], string $name = 'fake'): FakeTracker
    {
        $fake = new FakeTracker($capabilities, $name);

        app(TrackerManager::class)->swap($fake);

        return $fake;
    }

    /**
     * Answer every triage with scripted decisions, for tests, and return
     * the fake. No model is called. Each entry is a `TriageDecision`, an
     * array as `TriageDecision::fromArray()` reads it, or a `Throwable` to
     * throw; once they run out, reports are untriaged. To test the agent
     * and its output guard instead, use `HecklerTriageAgent::fake()`.
     *
     * @param  array<array-key, TriageDecision|array<array-key, mixed>|Throwable>  $decisions
     */
    public function fakeTriage(array $decisions = []): FakeTriager
    {
        $fake = new FakeTriager($decisions);

        app()->instance(Triager::class, $fake);

        return $fake;
    }
}
