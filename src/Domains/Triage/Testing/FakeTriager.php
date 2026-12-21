<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Testing;

use Closure;
use PHPUnit\Framework\Assert;
use RefactorCircus\Heckler\Domains\Triage\Contracts\Triager;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use Throwable;

/**
 * Scripted triage for tests (`Heckler::fakeTriage()`); no model is called.
 *
 * Each triage takes the next entry of the script: a `TriageDecision` as it
 * is, an array as `TriageDecision::fromArray()` reads it, or a `Throwable`,
 * which is thrown (a provider error, say). Once the script runs out, each
 * report is `TriageDecision::untriaged()`. Scripted decisions are not
 * passed through the output guard; script the agent with
 * `HecklerTriageAgent::fake()` to test that.
 */
final class FakeTriager implements Triager
{
    /** @var list<TriageDecision|array<array-key, mixed>|Throwable> */
    private array $script;

    /** @var list<array{message: string, type: string, page: string|null}> */
    private array $triaged = [];

    /**
     * @param  array<array-key, TriageDecision|array<array-key, mixed>|Throwable>  $script
     */
    public function __construct(array $script = [])
    {
        $this->script = array_values($script);
    }

    public function triage(string $redactedMessage, string $type, ?string $pagePath): TriageDecision
    {
        $this->triaged[] = ['message' => $redactedMessage, 'type' => $type, 'page' => $pagePath];

        $next = array_shift($this->script);

        return match (true) {
            $next instanceof Throwable => throw $next,
            $next instanceof TriageDecision => $next,
            is_array($next) => TriageDecision::fromArray($next),
            default => TriageDecision::untriaged($redactedMessage),
        };
    }

    /**
     * What each triage was given, in order.
     *
     * @return list<array{message: string, type: string, page: string|null}>
     */
    public function triaged(): array
    {
        return $this->triaged;
    }

    /**
     * @param  (Closure(string, string, string|null): bool)|null  $callback  Given the redacted message, the type and the page path.
     */
    public function assertTriaged(?Closure $callback = null): void
    {
        $matching = array_filter(
            $this->triaged,
            fn (array $call): bool => $callback === null || $callback($call['message'], $call['type'], $call['page']),
        );

        Assert::assertNotEmpty($matching, 'No report was triaged'.($callback === null ? '.' : ' that matches the callback.'));
    }

    public function assertTriagedTimes(int $times): void
    {
        Assert::assertCount($times, $this->triaged, "Expected {$times} triages, got ".count($this->triaged).'.');
    }

    public function assertNothingTriaged(): void
    {
        Assert::assertSame([], $this->triaged, 'A report was triaged.');
    }
}
