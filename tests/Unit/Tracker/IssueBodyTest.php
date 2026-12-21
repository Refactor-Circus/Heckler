<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueBlockType;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;

/*
 * IssueBody (criterion 49): a readonly list of blocks built fluently, with
 * no vendor format.
 */

it('builds blocks in order, each call returning a new body', function (): void {
    $empty = IssueBody::make();
    $body = $empty->heading('Report')->paragraph('p')->verbatim('v')->facts(['A' => null])->list(['x']);

    expect($empty->isEmpty())->toBeTrue()
        ->and($body->isEmpty())->toBeFalse()
        ->and(array_map(fn ($block): IssueBlockType => $block->type, $body->blocks))->toBe([
            IssueBlockType::Heading,
            IssueBlockType::Paragraph,
            IssueBlockType::Verbatim,
            IssueBlockType::Facts,
            IssueBlockType::List,
        ])
        ->and($body->blocks[3]->facts)->toBe(['A' => null])
        ->and($body->blocks[4]->items)->toBe(['x']);
});

it('appends another body and flattens to plain text', function (): void {
    $body = IssueBody::make()->heading('Reported again')->append(IssueBody::make()->verbatim('msg')->facts(['Type' => 'bug', 'Org' => null]));

    expect($body->toPlainText())->toBe("Reported again\nmsg\nType: bug\nOrg: —");
});
