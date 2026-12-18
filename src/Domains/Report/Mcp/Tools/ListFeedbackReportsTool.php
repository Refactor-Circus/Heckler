<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Tools;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Heckler\Domains\Report\Data\ListReportsData;
use RefactorCircus\Heckler\Domains\Report\Enums\Flag;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\Sentiment;
use RefactorCircus\Heckler\Domains\Report\Mcp\Requests\ListFeedbackReportsMcpRequest;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description(
    'List the signed-in user\'s feedback reports with their public status, newest first. Cursor paginated. '.
    'Reviewers (view-any) may set all to list every report, and filter by status, flag, sentiment, priority, tracker, issue_key, older_than_hours and overdue.',
)]
final class ListFeedbackReportsTool extends Tool
{
    public function handle(ListFeedbackReportsMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array
    {
        $values = fn (array $cases): array => array_column($cases, 'value');
        $types = array_map('strval', array_keys((array) app(Repository::class)->get('heckler.types', [])));

        return [
            'all' => $schema->boolean()->description('Every report, not only your own (view-any).'),
            'status' => $schema->string()->enum($values(ReportStatus::cases()))->description('The internal status (view-any).'),
            'public_status' => $schema->string()->enum($values(PublicStatus::cases())),
            'type' => $schema->string()->enum($types),
            'flag' => $schema->string()->enum($values(Flag::cases()))->description('view-any.'),
            'sentiment' => $schema->string()->enum($values(Sentiment::cases()))->description('view-any.'),
            'priority' => $schema->string()->enum($values(Priority::cases()))->description('view-any.'),
            'tracker' => $schema->string()->description('The tracker it was filed in (view-any).'),
            'issue_key' => $schema->string()->description('The issue it was filed as (view-any).'),
            'older_than_hours' => $schema->integer()->min(0)->description('Sent more than this many hours ago (view-any).'),
            'overdue' => $schema->boolean()->description('Waiting for action longer than the review SLA (view-any).'),
            'sort' => $schema->string()->enum(ListReportsData::SORTS)->description('-submitted_at (newest first, the default), submitted_at, age or -age (oldest first).'),
            ...ListReportsData::pagination()->schema($schema),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ReportResource::collectionSchema($schema, ListReportsData::pagination());
    }
}
