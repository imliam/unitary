<?php

declare(strict_types=1);

namespace Unitary\Currency\Http;

/**
 * Strips credentials out of URLs and error text before they reach an exception
 * message or a log.
 *
 * @internal
 */
final class Redactor
{
    public const MASK = '[redacted]';

    /** Query parameters that commonly carry credentials. */
    private const SECRET_PARAMETERS = 'app_id|appid|api_key|apikey|access_key|access_token|token|key|secret|client_secret|password|signature|sig';

    /**
     * @param  list<string|null>  $secrets  values to mask wherever they appear
     */
    public static function redact(string $text, array $secrets = []): string
    {
        foreach ($secrets as $secret) {
            if ($secret === null || $secret === '') {
                continue;
            }

            $text = str_replace(array_unique([rawurlencode($secret), urlencode($secret), $secret]), self::MASK, $text);
        }

        // user:password@host
        $text = (string) preg_replace('#(?<=://)[^/\s:@]+:[^/\s@]*@#', self::MASK.'@', $text);

        return (string) preg_replace('/([?&;](?:'.self::SECRET_PARAMETERS.')=)[^&#\s"\'),]+/i', '$1'.self::MASK, $text);
    }
}
