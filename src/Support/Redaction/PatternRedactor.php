<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Support\Redaction;

use RefactorCircus\Heckler\Heckler;

/**
 * The default redactor: regular expressions for common secrets and personal
 * data, then the host's rules from `Heckler::redactUsing()`. It lowers the
 * risk of leaking them; it does not guarantee their removal.
 *
 * Patterns run in order, most specific first, and never match inside a
 * marker an earlier pattern left. Card numbers must pass Luhn and IBANs
 * their mod-97 check, so order numbers and the like are left alone.
 */
final readonly class PatternRedactor implements Redactor
{
    /**
     * Each kind's pattern, in the order they run.
     *
     * @var array<string, string>
     */
    private const array PATTERNS = [
        'private_key' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s',
        'bearer' => '/\bBearer\s+[A-Za-z0-9\-._~+\/]{12,}=*/i',
        'jwt' => '/\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+/',
        'aws_key' => '/\b(?:AKIA|ASIA|AGPA|AIDA|AROA|ANPA|ANVA|AIPA)[A-Z0-9]{16}\b/',
        'secret' => '/\b([A-Za-z0-9_-]*?(?:key|secret|token|password|passwd|pwd))(\s*[:=]\s*)(?!\[redacted:)("[^"]*"|\'[^\']*\'|[^\s,;]+)/i',
        'email' => '/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/',
        'iban' => '/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){2,7}(?: ?[A-Z0-9]{1,3})?\b/',
        'card' => '/(?<![\w-])(?:\d[ -]?){12,18}\d(?!\w)(?![ -]\d)/',
        'ssn' => '/\b(?!000|666|9\d\d)\d{3}-(?!00)\d{2}-(?!0000)\d{4}\b/',
        'phone' => '/(?<![\w+])(?<!\d[\s().-])(?!\d{4}-\d{2}-\d{2}(?!\d))\+?\d(?:[\s().-]*\d){6,14}(?!\w)(?![\s().-]\d)/',
    ];

    private const string MARKER = '[redacted:';

    /**
     * @param  Heckler|null  $heckler  where the host's rules are kept; none runs only the defaults
     * @param  bool  $enabled  off, text passes through untouched (`heckler.redaction.enabled`)
     */
    public function __construct(
        private ?Heckler $heckler = null,
        private bool $enabled = true,
    ) {}

    public function redact(string $text, string $field = 'message'): Redacted
    {
        if (! $this->enabled || $text === '') {
            return new Redacted($text, 0);
        }

        $count = 0;

        foreach (self::PATTERNS as $kind => $pattern) {
            $text = (string) preg_replace_callback($pattern, function (array $match) use ($kind, &$count): string {
                $replacement = $this->replace($kind, $match);

                if ($replacement !== $match[0]) {
                    $count++;
                }

                return $replacement;
            }, $text);
        }

        foreach ($this->heckler?->redactionRules() ?? [] as $rule) {
            $before = substr_count($text, self::MARKER);
            $text = $rule($text, $field);
            $count += max(0, substr_count($text, self::MARKER) - $before);
        }

        return new Redacted($text, $count);
    }

    /**
     * The replacement for one match: the marker, or the match itself when a
     * check rules it out.
     *
     * @param  array<int|string, string>  $match
     */
    private function replace(string $kind, array $match): string
    {
        $marker = self::MARKER.$kind.']';

        return match ($kind) {
            // Keep the label so the reader knows what was there.
            'secret' => $match[1].$match[2].$marker,
            'card' => self::passesLuhn($match[0]) ? $marker : $match[0],
            'iban' => self::isIban($match[0]) ? $marker : $match[0],
            default => $marker,
        };
    }

    private static function passesLuhn(string $number): bool
    {
        $digits = (string) preg_replace('/\D/', '', $number);
        $length = strlen($digits);

        if ($length < 13 || $length > 19) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < $length; $i++) {
            $digit = (int) $digits[$length - 1 - $i];

            if ($i % 2 === 1) {
                $digit *= 2;
                $digit = $digit > 9 ? $digit - 9 : $digit;
            }

            $sum += $digit;
        }

        return $sum % 10 === 0;
    }

    private static function isIban(string $candidate): bool
    {
        $iban = str_replace(' ', '', $candidate);

        if (strlen($iban) < 15 || strlen($iban) > 34) {
            return false;
        }

        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $remainder = 0;

        foreach (str_split($rearranged) as $character) {
            $value = ctype_alpha($character) ? (string) (ord($character) - 55) : $character;

            foreach (str_split($value) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % 97;
            }
        }

        return $remainder === 1;
    }
}
