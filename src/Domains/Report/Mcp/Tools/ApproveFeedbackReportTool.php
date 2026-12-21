<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Mcp\Requests\ApproveFeedbackReportMcpRequest;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\Concerns\RegistersForReviewers;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Approve a report waiting for review, flagged, deferred or failed, so it is filed in the tracker. Optionally override its type, summary, priority, the decision (new, or duplicate of an issue key) and the public note.')]
final class ApproveFeedbackReportTool extends Tool
{
    use RegistersForReviewers;

    public function handle(ApproveFeedbackReportMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'report' => $schema->string()->description('The report\'s reference.')->required(),
            'type' => $schema->string()->description('A configured type key.'),
            'summary' => $schema->string()->description('The issue title.'),
            'priority' => $schema->string()->enum(array_column(Priority::cases(), 'value')),
            'decision' => $schema->string()->enum(array_column(TriageOutcome::cases(), 'value')),
            'duplicate_of' => $schema->string()->description('The issue key, with decision duplicate.'),
            'public_note' => $schema->string()->description('A note the sender is shown.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ReportResource::structuredSchema($schema);
    }
}
