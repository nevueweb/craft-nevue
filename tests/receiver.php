<?php

declare(strict_types=1);

// Takes the place of Nevue in the tests. It writes down what arrives. While /tmp/nevue.down is there, it is out of order.
if (is_file('/tmp/nevue.down')) {
    http_response_code(503);

    return;
}

file_put_contents((string)getenv('NEVUE_LOG'), json_encode([
    'path' => $_SERVER['REQUEST_URI'],
    'key' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'event' => json_decode((string)file_get_contents('php://input'), true),
]) . "\n", FILE_APPEND);

http_response_code(202);
header('Content-Type: application/json');
echo '{"accepted":1}';
