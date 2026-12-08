<?php

// Router for `php -S`, used by NativeHttpClientTest. Paths:
//   /status/<code>  responds with that status code
//   /slow           waits 3 seconds before responding

declare(strict_types=1);

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if (preg_match('#^/status/(\d{3})$#', $path, $matches)) {
    http_response_code((int) $matches[1]);
    echo '{"status":'.$matches[1].'}';

    return true;
}

if ($path === '/slow') {
    sleep(3);
    echo 'late';

    return true;
}

http_response_code(404);
echo 'not found';

return true;
