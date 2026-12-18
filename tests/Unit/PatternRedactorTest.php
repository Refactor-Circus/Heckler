<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Redaction\PatternRedactor;
use RefactorCircus\Heckler\Support\Redaction\Redacted;

/*
 * Redaction (criterion 70): each default pattern is replaced with
 * `[redacted:{kind}]` and counted; host rules run after the defaults;
 * switched off, the text passes through untouched.
 */

it('redacts every default pattern', function (string $text, string $expected): void {
    $redacted = (new PatternRedactor)->redact($text);

    expect($redacted)->toBeInstanceOf(Redacted::class)
        ->and($redacted->text)->toBe($expected)
        ->and($redacted->count)->toBe(1);
})->with([
    'email' => ['Write to ada.lovelace+test@example.co.uk please.', 'Write to [redacted:email] please.'],
    'phone with separators' => ['Call me on +1 (555) 123-4567 today.', 'Call me on [redacted:phone] today.'],
    'phone, plain digits' => ['Ring 07700900123 after six.', 'Ring [redacted:phone] after six.'],
    'card passing luhn' => ['My card 4111 1111 1111 1111 was charged twice.', 'My card [redacted:card] was charged twice.'],
    'card with dashes' => ['Card 5500-0000-0000-0004 failed.', 'Card [redacted:card] failed.'],
    'iban' => ['Pay GB82 WEST 1234 5698 7654 32 now.', 'Pay [redacted:iban] now.'],
    'compact iban' => ['IBAN DE89370400440532013000.', 'IBAN [redacted:iban].'],
    'us ssn' => ['SSN 123-45-6789 on file.', 'SSN [redacted:ssn] on file.'],
    'jwt' => ['Token eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0In0.dBjftJeZ4CVPmB92K27uhbUJU1p1r_wW1gFWFOEjXk4 leaked.', 'Token [redacted:jwt] leaked.'],
    'bearer token' => ['Header Authorization: Bearer abcDEF123456ghiJKL789 sent.', 'Header Authorization: [redacted:bearer] sent.'],
    'aws access key id' => ['Key AKIAIOSFODNN7EXAMPLE in logs.', 'Key [redacted:aws_key] in logs.'],
    'pem private key' => ["Here:\n-----BEGIN RSA PRIVATE KEY-----\nMIIBOgIBAAJBAKj34GkxFhD90vcNLYLInFEX6Ppy1tPf9Cnzj4p4WGeKLs1Pt8Qu\n-----END RSA PRIVATE KEY-----\nthanks", "Here:\n[redacted:private_key]\nthanks"],
    'password assignment' => ['Login failed with password=hunter2 again.', 'Login failed with password=[redacted:secret] again.'],
    'secret with a colon' => ['client_secret: s3cr3t-value', 'client_secret: [redacted:secret]'],
    'api key' => ['api_key = "abc def"', 'api_key = [redacted:secret]'],
    'token' => ['TOKEN:xyz', 'TOKEN:[redacted:secret]'],
    'passwd' => ['passwd=letmein', 'passwd=[redacted:secret]'],
    'pwd' => ["pwd: 'p@ss'", 'pwd: [redacted:secret]'],
]);

it('leaves text without anything sensitive alone', function (string $text): void {
    $redacted = (new PatternRedactor)->redact($text);

    expect($redacted->text)->toBe($text)
        ->and($redacted->count)->toBe(0);
})->with([
    'plain prose' => ['The export button does nothing when I click it.'],
    'a date' => ['It broke on 2026-12-18 at noon.'],
    'a short number' => ['Order 12345 is late.'],
    'a version' => ['Since version 3.1.0 the page is blank.'],
    'a keyboard shortcut' => ['The keyboard: shortcut is missing.'],
    'bearer as a word' => ['The bearer of bad news.'],
]);

it('does not call a number failing luhn a card', function (): void {
    expect((new PatternRedactor)->redact('Ref 4111 1111 1111 1112 here.')->text)->not->toContain('[redacted:card]');
});

it('counts every match', function (): void {
    $redacted = (new PatternRedactor)->redact('ada@example.com and grace@example.com, password=x, SSN 123-45-6789');

    expect($redacted->count)->toBe(4)
        ->and($redacted->text)->toBe('[redacted:email] and [redacted:email], password=[redacted:secret], SSN [redacted:ssn]');
});

it('does not redact twice what one pattern already took', function (): void {
    $redacted = (new PatternRedactor)->redact('token: eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0In0.dBjftJeZ4CVPmB92K27uhbUJU1p1r_wW1gFWFOEjXk4');

    expect($redacted->text)->toBe('token: [redacted:jwt]')
        ->and($redacted->count)->toBe(1);
});

it('runs host rules after the defaults, with the field, and counts their markers', function (): void {
    $heckler = new Heckler;
    $seen = [];

    $heckler->redactUsing(function (string $text, string $field) use (&$seen): string {
        $seen[] = [$text, $field];

        return str_replace('ACME-42', '[redacted:customer]', $text);
    });

    $redacted = (new PatternRedactor($heckler))->redact('Customer ACME-42 at ada@example.com', 'metadata.customer');

    expect($seen)->toBe([['Customer ACME-42 at [redacted:email]', 'metadata.customer']])
        ->and($redacted->text)->toBe('Customer [redacted:customer] at [redacted:email]')
        ->and($redacted->count)->toBe(2);
});

it('runs every host rule in the order they were added', function (): void {
    $heckler = (new Heckler)
        ->redactUsing(fn (string $text): string => $text.' one')
        ->redactUsing(fn (string $text): string => $text.' two');

    expect((new PatternRedactor($heckler))->redact('start')->text)->toBe('start one two');
});

it('passes text through untouched when switched off', function (): void {
    $heckler = (new Heckler)->redactUsing(fn (string $text): string => '[redacted:all]');

    $redacted = (new PatternRedactor($heckler, enabled: false))->redact('ada@example.com');

    expect($redacted->text)->toBe('ada@example.com')
        ->and($redacted->count)->toBe(0);
});
