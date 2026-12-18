<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Exceptions;

use RefactorCircus\Heckler\Exceptions\HecklerException;

/**
 * Base of every failure a tracker driver raises, so a caller can catch the
 * tracker's errors apart from Heckler's others.
 */
abstract class TrackerException extends HecklerException {}
