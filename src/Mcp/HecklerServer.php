<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\ApproveFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\DismissFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\ListFeedbackReportsTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\RetryFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\ShowFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\SubmitFeedbackTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\UpdateFeedbackConsentTool;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Mcp\Server;

#[Name('Heckler')]
#[Version('1.0.0')]
#[Instructions(
    'Product feedback. Log what the signed-in user says about the product (a bug, an idea, a question, praise) once per distinct '.
    'problem, and tell them the reference it was logged as; it is a receipt, not a fix. They can ask for its status by that reference '.
    'at any time. Never invent details they did not give, and leave out passwords, card numbers and other secrets. '.
    'Reviewers also list every report and approve, retry or dismiss them.',
)]
final class HecklerServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        SubmitFeedbackTool::class,
        ListFeedbackReportsTool::class,
        ShowFeedbackReportTool::class,
        UpdateFeedbackConsentTool::class,
        ApproveFeedbackReportTool::class,
        RetryFeedbackReportTool::class,
        DismissFeedbackReportTool::class,
    ];

    /**
     * @var array<int, class-string<Tool>|Tool>
     */
    protected array $tools = self::TOOLS;

    /**
     * Heckler's tools plus Keen's `list-heckler-history-tool` while
     * `heckler.keen.history.mcp` is on and Heckler is audited. Assigned from
     * `TOOLS`, so building the context twice adds the tool once.
     */
    public function createContext(): ServerContext
    {
        $this->tools = [...self::TOOLS, ...Keen::historyTools('heckler')];

        return parent::createContext();
    }
}
