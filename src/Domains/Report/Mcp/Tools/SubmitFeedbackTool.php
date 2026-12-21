<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Tools;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Heckler\Domains\Report\Data\SubmitReportData;
use RefactorCircus\Heckler\Domains\Report\Mcp\Requests\SubmitFeedbackMcpRequest;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Domains\Report\Support\Submissions;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * Log the signed-in user's feedback (criterion 35). Its description is
 * product-neutral; a host rewrites it in Cortex. It is offered only while
 * the user may send feedback (criterion 36), whether or not filing is on.
 */
#[Description(
    'Record feedback from the signed-in user about this product: a problem, an idea, a question or praise. '.
    'This logs it for the team and answers with a reference; it is a receipt, not a resolution, so do not tell the user it is fixed. '.
    'Pick the type that fits, or other. '.
    'Set contact_consent to true only when the user has said they agree to be contacted about this report; otherwise leave it false. '.
    'Use the user\'s own words: do not invent details they did not give, and leave out passwords, card numbers and other secrets. '.
    'Submit once per distinct problem.',
)]
final class SubmitFeedbackTool extends Tool
{
    public function handle(SubmitFeedbackMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function shouldRegister(): bool
    {
        return Submissions::open(Auth::user());
    }

    public function schema(JsonSchema $schema): array
    {
        $types = array_map('strval', array_keys((array) app(Repository::class)->get('heckler.types', [])));

        return [
            'message' => $schema->string()->description('What the user said, in their words.')->required(),
            'type' => $schema->string()->enum($types)->description('The kind of feedback; other when none fits.'),
            'contact_consent' => $schema->boolean()->default(false)->description('True only when the user agreed to be told when its status changes.'),
            'page' => $schema->string()->description('The page or screen the user was on, if known.'),
            'metadata' => $schema->object()->description('Up to '.SubmitReportData::MAX_METADATA_KEYS.' short string values (keys a-z, 0-9, dot, dash, underscore), such as an app version.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ReportResource::structuredSchema($schema);
    }
}
