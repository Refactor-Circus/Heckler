<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Heckler\Domains\Report\Mcp\Requests\UpdateFeedbackConsentMcpRequest;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('Give or withdraw the signed-in user\'s consent to be told when one of their own reports changes status. Only on the user\'s say-so.')]
final class UpdateFeedbackConsentTool extends Tool
{
    public function handle(UpdateFeedbackConsentMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'report' => $schema->string()->description('The report\'s reference.')->required(),
            'contact_consent' => $schema->boolean()->description('True to be told about status changes, false to stop.')->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ReportResource::structuredSchema($schema);
    }
}
