<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Arr;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Name;
use RefactorCircus\Heckler\Domains\Report\Actions\SubmitReportAction;
use RefactorCircus\Heckler\Domains\Report\Data\SubmitReportData;
use RefactorCircus\Heckler\Domains\Report\Exceptions\SubmissionsClosedException;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Domains\Report\Support\Submissions;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Heckler\Mcp\Requests\Request;
use RefactorCircus\Keystone\Support\Surface;
use ReflectionClass;

/**
 * The submit tool's call (criteria 34, 35): the same checks, rules and
 * action as `POST reports`, without attachments. The report is always the
 * signed-in user's own: no argument names another reporter, and the
 * serving server's name is added here, never taken from the client.
 */
final class SubmitFeedbackMcpRequest extends Request
{
    /**
     * @throws SubmissionsClosedException
     */
    protected function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        if (! Submissions::open($this->user())) {
            throw SubmissionsClosedException::make();
        }

        return $this->allows('create', ReportModel::class);
    }

    /**
     * The JSON API's rules, with attachments refused: MCP takes none in v1.
     */
    protected function rules(): array
    {
        return [
            ...Arr::except(SubmitReportData::rules(), ['attachments', 'attachments.*']),
            'attachments' => ['prohibited'],
        ];
    }

    protected function handle(array $validated): ResponseFactory
    {
        /** @var Authenticatable $user */
        $user = $this->user();

        $data = SubmitReportData::fromValidated([...$validated, 'server' => self::serverName()]);
        $report = app(SubmitReportAction::class)->execute($data, $user);

        $text = "Thanks — we've logged this as {$report->reference}. You can ask for its status at any time.";

        if ($report->contact_consent) {
            $text .= " We'll let you know when its status changes.";
        }

        return Response::make(Response::text($text))
            ->withStructuredContent((new ReportResource($report->load('attachments')))->toStructuredResponse()->getStructuredContent() ?? []);
    }

    /**
     * The serving MCP server's name: Cortex's name for it while Cortex runs
     * the tool (`heckler.cortex.server`), else the `#[Name]` of Heckler's
     * server, else its class basename.
     */
    public static function serverName(): string
    {
        $cortex = config('heckler.cortex.server');

        if (app(Surface::class)->current() === 'cortex' && is_string($cortex) && $cortex !== '') {
            return $cortex;
        }

        $names = (new ReflectionClass(HecklerServer::class))->getAttributes(Name::class);

        return $names === [] ? class_basename(HecklerServer::class) : $names[0]->newInstance()->value;
    }
}
