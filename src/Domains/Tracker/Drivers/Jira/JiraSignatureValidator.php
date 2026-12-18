<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira;

use Illuminate\Http\Request;
use RefactorCircus\Impex\Domains\Channel\Contracts\SignatureValidator;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;

/**
 * Checks the signature of a Jira admin-registered webhook:
 * `X-Hub-Signature: sha256={hex}`, an HMAC-SHA256 of the raw body keyed by
 * the webhook's secret.
 *
 * It fails closed with no secret, accepts only `sha256`, compares in
 * constant time and accepts the channel's current or any previous secret,
 * so a secret can be rotated without refusing deliveries. OAuth 2.0 app
 * webhooks, signed with a bearer JWT, are not supported.
 */
final class JiraSignatureValidator implements SignatureValidator
{
    public const string HEADER = 'X-Hub-Signature';

    public function isValid(Request $request, ChannelConfig $config): bool
    {
        $secrets = $config->secrets();

        if ($secrets === []) {
            return false;
        }

        $header = $request->header(self::HEADER);

        if (! is_string($header) || preg_match('/^([A-Za-z0-9-]+)=([0-9A-Fa-f]+)$/', trim($header), $matches) !== 1) {
            return false;
        }

        if (strtolower($matches[1]) !== 'sha256') {
            return false;
        }

        $provided = strtolower($matches[2]);
        $body = $request->getContent();

        foreach ($secrets as $secret) {
            if (hash_equals(hash_hmac('sha256', $body, $secret), $provided)) {
                return true;
            }
        }

        return false;
    }
}
