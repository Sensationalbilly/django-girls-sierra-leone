<?php
// Serves an uploaded file (profile photo or PDF resource) from the stored_files table.
// Names are random 32-character ids, so a file can only be opened by someone given its link.
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';
session_write_close(); // nothing to change in the session; do not hold it open while sending the file

$name = (string)($_GET['f'] ?? '');
if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $name)) { http_response_code(404); exit; }

// The same name always holds the same bytes, so browsers may keep it.
$etag = '"' . $name . '"';
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }

try {
    $stmt = db()->prepare('SELECT mime, data FROM stored_files WHERE name = :n');
    $stmt->execute(['n' => $name]);
    $row = $stmt->fetch();
} catch (PDOException $ex) { $row = false; }
if (!$row) { http_response_code(404); exit; }

$data = is_resource($row['data']) ? stream_get_contents($row['data']) : (string)$row['data'];
header('Content-Type: ' . $row['mime']);
header('Content-Length: ' . strlen($data));
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
if ($row['mime'] === 'application/pdf') header('Content-Disposition: inline; filename="resource.pdf"');
echo $data;
