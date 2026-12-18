<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Contracts;

/**
 * A tracker that takes NewIssue::$idempotencyKey itself, so a retried create
 * cannot make a second issue (Linear's `issueCreate(id: …)`). Drivers
 * without it find earlier creates with Tracker::findByIdempotencyKey().
 */
interface NativeIdempotency {}
