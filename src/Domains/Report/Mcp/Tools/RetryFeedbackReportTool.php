<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Heckler\Domains\Report\Mcp\Requests\RetryFeedbackReportMcpRequest;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\Concerns\RegistersForReviewers;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Send a deferred or failed report, or one stuck in triage or filing, back through the pipeline.')]
final class RetryFeedbackReportTool extends Tool
{
    use RegistersForReviewers;

    public function handle(RetryFeedbackReportMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'report' => $schema->string()->description('The report\'s reference.')->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ReportResource::structuredSchema($schema);
    }
}
