<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Heckler\Domains\Report\Mcp\Requests\DismissFeedbackReportMcpRequest;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\Concerns\RegistersForReviewers;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Dismiss a report without filing it; its sender sees it as closed. A filed report is closed through its issue instead.')]
final class DismissFeedbackReportTool extends Tool
{
    use RegistersForReviewers;

    public function handle(DismissFeedbackReportMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'report' => $schema->string()->description('The report\'s reference.')->required(),
            'reason' => $schema->string()->description('Why, for the audit log.'),
            'public_note' => $schema->string()->description('A note the sender is shown.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ReportResource::structuredSchema($schema);
    }
}
