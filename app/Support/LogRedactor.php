<?php

namespace App\Support;

/** Removes credentials, network addresses, emails and home folder names from text that came from a player's computer. */
final class LogRedactor
{
    private const PATTERNS = [
        '/\beyJ[\w-]{5,}\.[\w-]{5,}(?:\.[\w-]*)?/' => '[hidden]',
        '/\b\d{1,18}\|[A-Za-z0-9]{20,}/' => '[hidden]',
        '/\bBearer\s+\S+/i' => 'Bearer [hidden]',
        '/(authorization[\\\\"\']*\s*[=:]\s*[\\\\"\']*)(?:\w+\s+(?=\S{8}))?[^\s"\'\\\\,;]+/i' => '$1[hidden]',
        '/([\w.-]*(?:token|secret|password|passwd|session|api[_-]?key)[\w.-]*(?:\\\\*["\'])?(?:\s*[=:]\s*|\s*,\s*(?=[^\s,]*\d)(?=[^\s,]{16})|\s+(?=\S{16})))(?:\\\\*"[^"]*"|\'[^\']*\'|[^\s,;]+)/i' => '$1[hidden]',
        '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/' => '[email]',
        '/(?<![\d.])(?:\d{1,3}\.){3}\d{1,3}(?!\.?\d)/' => '[address]',
        // Java prints a server as name/address:port, and the name may have no dot.
        '~(?<![\w.-])[\w.-]*\w\.?(?=/(?:\[address\]|\[[0-9a-f:.%\w]+\]|<unresolved>):\d)~i' => '[address]',
        '/((?:Can\'t ping|Unknown host|UnknownHostException:)\s+["\']?)[\w.-]+/i' => '$1[address]',
        // A name with a port, or in front of a resolved address; "LevelRenderer.java:1042" is a line of code.
        '~(?<![\w.-])(?:[\w-]+\.)+(?!(?:java|kt|scala|groovy|js|json|jar|class)\b)[a-z]{2,24}\.?(?=:\d{2,5}\b|/\[address\])~i' => '[address]',
        '~((?:/home/|/Users/|[A-Z]:[\\\\/]+Users[\\\\/]+))(?:[^\\\\/:*?"<>|\r\n]{1,64}(?=[\\\\/])|[^\\\\/:*?"<>|\r\n(]{1,64}?(?=\s*(?:[(:"\'\r\n]|$))|[^\\\\/\s:"\']+)~i' => '$1[user]',
        '/(?<![\w-])(?=[\w-]*\d)(?=[\w-]*[A-Za-z])[\w-]{40,}(?![\w-])/' => '[hidden]',
    ];

    public static function redact(string $text): string
    {
        $text = (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);

        // Times such as 21:00:01 look like the start of an IPv6 address: let PHP decide.
        return (string) preg_replace_callback(
            '/(?<![\w:])[0-9a-f:]{3,45}(?![\w:])/i',
            fn (array $match) => filter_var(rtrim($match[0], ':'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) || filter_var($match[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
                ? '[address]' : $match[0],
            $text,
        );
    }
}
