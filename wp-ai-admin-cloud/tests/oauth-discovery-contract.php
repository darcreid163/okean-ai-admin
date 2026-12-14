<?php
declare(strict_types=1);

namespace WPAICloudGateway {
    function home_url(string $path = ''): string {
        return 'https://wpaiadmin.ru' . $path;
    }
    function rest_url(string $path = ''): string {
        return 'https://wpaiadmin.ru/wp-json/' . ltrim($path, '/');
    }
    final class Settings {
        public static function endpoint(): string {
            return 'https://wpaiadmin.ru/mcp';
        }
    }
}

namespace {
    require dirname(__DIR__) . '/src/Surface.php';

    $checks = 0;
    $assert = static function (bool $condition, string $message) use (&$checks): void {
        ++$checks;
        if (!$condition) {
            throw new RuntimeException($message);
        }
    };

    $resource = \WPAICloudGateway\Surface::resourceMetadata();
    $authorization = \WPAICloudGateway\Surface::authorizationMetadata();
    $surfaceSource = file_get_contents(dirname(__DIR__) . '/src/Surface.php');
    $assert(is_string($surfaceSource)
        && str_contains($surfaceSource, "wp_redirect(\$redirect,303,'WP AI Admin')")
        && !str_contains($surfaceSource, 'self::navigate($redirect)'),
        'OAuth consent must return to the registered client with an HTTP 303 redirect, not meta refresh');

    $assert(($resource['scopes_supported'] ?? null) === ['mcp:read', 'mcp:write'],
        'Protected-resource metadata must advertise only supported MCP scopes');
    $assert(($authorization['scopes_supported'] ?? null) === ['mcp:read', 'mcp:write'],
        'Authorization-server metadata must advertise only supported MCP scopes');
    $assert(($authorization['grant_types_supported'] ?? null) === ['authorization_code', 'refresh_token'],
        'Authorization-server metadata must advertise rotating refresh-token grants');
    $assert(($authorization['response_types_supported'] ?? null) === ['code'],
        'Authorization-server metadata must expose only authorization-code responses');
    $assert(($authorization['code_challenge_methods_supported'] ?? null) === ['S256'],
        'Authorization-server metadata must require PKCE S256');
    $assert(!str_contains(json_encode([$resource, $authorization], JSON_THROW_ON_ERROR), 'offline_access'),
        'OAuth discovery must not advertise offline_access');
    $assert(in_array('refresh_token', $authorization['grant_types_supported'] ?? [], true),
        'OAuth discovery must expose the refresh-token grant for session recovery');

    echo "PASS {$checks} OAuth discovery policy assertions\n";
}
