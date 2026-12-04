<?php
// Log bundles still on disk in $LOGS_DIR (MCLogLibrarian.py names them R<request id>_*.tar.gz, R<id>_failmail.log, or
// R<id>_held.txt), described from their LogRequests rows so any log-authorized user can find and download them.
// Access: see logsAuth.php.
mysqli_report(MYSQLI_REPORT_OFF);
require_once "writerConnection.php";
require_once "logsAuth.php";

header('Content-Type: application/json');
header('Cache-Control: private, no-store');

$MAX_FILES = 500;

function reply($code, $obj)
{
    http_response_code($code);
    echo json_encode($obj, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function describe($r)
{
    if (isset($r["Kind"]) && $r["Kind"] === "held_reasons") {
        return "running/held job reasons" . ($r["SubmitHost"] ? " on " . $r["SubmitHost"] : "");
    }
    $projects = $r["Projects"] ? json_decode($r["Projects"], true) : null;
    if (is_array($projects) && $projects) {
        return "every failed attempt of project " . implode(", ", array_map("intval", $projects));
    }
    $modes = $r["Modes"] ? json_decode($r["Modes"], true) : null;
    if (is_array($modes) && count($modes) == 1) $what = "\"" . $modes[0] . "\" failures";
    elseif (is_array($modes) && $modes) $what = count($modes) . " failure causes";
    else $what = "all failures";
    return $what . ", " . ($r["WindowStart"] ?: "?") . " \u{2013} " . ($r["WindowEnd"] ?: "request time");
}

if (!isset($conn) || !$conn) reply(500, array("error" => "database unavailable"));
if (logs_authorized_user($conn) === null) reply(403, array("error" => "not allowed"));

$dir = realpath($LOGS_DIR);
if ($dir === false) reply(500, array("error" => "the web server cannot see " . $LOGS_DIR));
$names = scandir($dir);
if ($names === false) reply(500, array("error" => "cannot list " . $dir));

$files = array();
foreach ($names as $name) {
    if (!preg_match('/^R(\d+)(?:(?:[_.-][A-Za-z0-9_.()+-]*)?\.tar\.gz|_failmail\.log|_held\.txt)$/', $name, $m)) continue;
    $path = $dir . "/" . $name;
    if (!is_file($path)) continue;
    $files[] = array("id" => intval($m[1]), "name" => $name, "size" => filesize($path),
                     "mtime" => date("Y-m-d H:i", filemtime($path)), "path" => $path, "downloadable" => false);
}
usort($files, function ($a, $b) { return $b["id"] - $a["id"]; });
$total = count($files);
$files = array_slice($files, 0, $MAX_FILES);

$ids = array_values(array_unique(array_map(function ($f) { return $f["id"]; }, $files)));
$rows = array();
if ($ids) {
    $res = $conn->query("SELECT ID, RequestedBy, SubmitHost, Status, WindowStart, WindowEnd, Modes, Projects, NAttempts,
                                ResultPath, AnalysisRequested, Purged, Kind, DATE_FORMAT(Completed_Time, '%Y-%m-%d %H:%i') Completed
                         FROM LogRequests WHERE ID IN (" . implode(",", array_map("intval", $ids)) . ")");
    if (!$res) reply(500, array("error" => "query failed"));
    while ($r = $res->fetch_assoc()) $rows[intval($r["ID"])] = $r;
}

foreach ($files as &$f) {
    if (!isset($rows[$f["id"]])) continue;
    $r = $rows[$f["id"]];
    $resultName = $r["ResultPath"] ? basename(preg_replace('/^[^:\/]*:/', '', $r["ResultPath"])) : "";
    // downloadLogs.php serves the file named by ResultPath, so only that file is downloadable by ID
    $f["downloadable"] = $r["Status"] === "done" && !$r["Purged"] && $resultName === $f["name"];
    if ($f["downloadable"]) $f["path"] = preg_replace('/^[^:\/]*:/', '', $r["ResultPath"]);
    $f["by"] = $r["RequestedBy"];
    $f["host"] = $r["SubmitHost"];
    $f["completed"] = $r["Completed"];
    $f["nAttempts"] = $r["NAttempts"] === null ? null : intval($r["NAttempts"]);
    $f["ai"] = intval($r["AnalysisRequested"]);
    $f["desc"] = describe($r);
}
unset($f);
$conn->close();
reply(200, array("files" => $files, "total" => $total));
