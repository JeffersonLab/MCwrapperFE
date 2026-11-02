<?php
// Streams the tarball of a finished LogRequests row (?id=N) from $LOGS_DIR to its requester and stamps Downloaded
// once the whole file went out; MCLogLibrarian.py deletes it some hours later.
mysqli_report(MYSQLI_REPORT_OFF);
require_once "writerConnection.php";
require_once "logsAuth.php";

function fail($code, $msg)
{
    http_response_code($code);
    header('Content-Type: text/plain');
    echo $msg;
    exit;
}

if (!isset($conn) || !$conn) fail(500, "database unavailable");
$user = logs_authorized_user($conn);
if ($user === null) fail(403, "not allowed");

$id = isset($_GET["id"]) && ctype_digit((string)$_GET["id"]) ? intval($_GET["id"]) : 0;
if ($id <= 0) fail(400, "bad request ID");
$stmt = $conn->prepare("SELECT ResultPath, Purged FROM LogRequests WHERE ID = ? AND RequestedBy = ? AND Status = 'done'");
$stmt->bind_param("is", $id, $user);
$stmt->execute();
$stmt->bind_result($resultPath, $purged);
$found = $stmt->fetch();
$stmt->close();
if (!$found || !$resultPath) fail(404, "no finished tarball for request " . $id);
if ($purged) fail(410, "the tarball for request " . $id . " was cleaned up at " . $purged . "; queue the request again");

// ResultPath is user@host:/dir/name.tar.gz; only the file name is trusted, and only inside $LOGS_DIR
$name = basename(preg_replace('/^[^:\/]*:/', '', $resultPath));
if (!preg_match('/^[A-Za-z0-9_.()+-]+\.tar\.gz$/', $name)) fail(404, "unexpected tarball name");
$dir = realpath($LOGS_DIR);
if ($dir === false) fail(500, "the web server cannot see " . $LOGS_DIR);
$path = realpath($dir . "/" . $name);
if ($path === false || dirname($path) !== $dir || !is_file($path)) fail(404, $name . " is no longer in " . $dir);
if (!is_readable($path)) fail(403, $name . " exists but the web server cannot read it");

header('Content-Type: application/gzip');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
while (ob_get_level()) ob_end_clean();
$sent = readfile($path);
flush();
if ($sent === filesize($path) && !connection_aborted()) {
    $stmt = $conn->prepare("UPDATE LogRequests SET Downloaded = NOW() WHERE ID = ? AND Downloaded IS NULL");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
}
$conn->close();
