<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Support\Redaction;

/**
 * Takes secrets and personal data out of text before it leaves Heckler for
 * the model or the tracker. Bound to `PatternRedactor`; a host may bind its
 * own, or add rules with `Heckler::redactUsing()`.
 */
interface Redactor
{
    /**
     * Replace what is found with `[redacted:{kind}]` and count it.
     *
     * @param  string  $field  What the text is: `message`, `page`, `public_note` or `metadata.{key}`.
     */
    public function redact(string $text, string $field = 'message'): Redacted;
}
