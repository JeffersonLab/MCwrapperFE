<?php
// Failed-log retrieval requests, fulfilled on the submit hosts by MCLogLibrarian.py. Access (analyze=1 is foreman-only): see logsAuth.php.
//   POST scope=project&projID=N                       every failed OSG attempt of the project
//   POST scope=window&from=..&to=..[&modes[]=..]      failures completed in a window ("YYYY-MM-DD HH:MM" JLab time,
//                                                     empty to = now); modes are exact Health-tab cause names
//   POST scope=held&from=..&to=..                     condor_q's JobStatus/HoldReason for every held OSG attempt created in
//                                                     the window, as the Health KPI counts them
//                                                     (Kind=held_reasons; fulfilled by MCHeldReasons.py)
//   either POST may add analyze=1: the librarian then emails an AI analysis of the tarball to the requester
//   Each POST queues one LogRequests row per submit host that holds matching failures (condor_history is per schedd).
//   GET  ids=1,2,3                                    status of the caller's requests
mysqli_report(MYSQLI_REPORT_OFF);
require_once "writerConnection.php";
require_once "logsAuth.php";

header('Content-Type: application/json');
header('Cache-Control: private, no-store');

$SCAN_DAYS     = 10;  // must match MCFailedLogs.py --scan-days
$MAX_SPAN      = 93 * 86400;
$MAX_MODES     = 200;
$MAX_MODE_LEN  = 255;
$MAX_PENDING   = 10;
$DT_RE = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/';
$FAILED_OSG = "BatchSystem = 'OSG' AND Status != '3' AND ((ExitCode IS NOT NULL AND ExitCode != 0) OR Status = '6')";
// Attempts.SubmitHost holds both "scosg2201" and "scosg2201.jlab.org"; one request per machine, not per spelling
$HOST_SQL = "SUBSTRING_INDEX(a.SubmitHost, '.', 1)";

function reply($code, $obj)
{
    http_response_code($code);
    echo json_encode($obj, JSON_UNESCAPED_SLASHES);
    exit;
}

function scalar($conn, $sql)
{
    $res = $conn->query($sql);
    $row = $res ? $res->fetch_row() : null;
    return $row ? $row[0] : null;
}

// same buckets as health.php failureCause / MCFailedLogs.py failure_mode
function failureCause($status, $exit, $pf)
{
    if ($exit === null) return "lost (status " . $status . ")";
    $exit = intval($exit);
    if ($exit == 999) return "condor";
    if ($exit == 404) return "missing output";
    if ($exit == -232) return "randoms (retried)";
    if ($pf !== null && $pf !== "") return (string)$pf;
    return "exit " . $exit;
}

// Smallest Attempts.ID created at or after local time $when ("Y-m-d H:i:s"): binary search on the primary key.
function firstIdSince($conn, $maxID, $when)
{
    $lo = 1;
    $hi = $maxID + 1;
    while ($lo < $hi) {
        $mid = intdiv($lo + $hi, 2);
        $res = $conn->query("SELECT ID, Creation_Time FROM Attempts WHERE ID >= " . intval($mid) . " ORDER BY ID LIMIT 1");
        $row = $res ? $res->fetch_assoc() : null;
        if (!$row || ($row["Creation_Time"] !== null && strcmp($row["Creation_Time"], $when) >= 0)) {
            $hi = $mid;
        } else {
            $lo = intval($row["ID"]) + 1;
        }
    }
    return $lo;
}

if (!isset($conn) || !$conn) reply(500, array("error" => "database unavailable"));

$user = logs_authorized_user($conn);
if ($user === null) reply(403, array("error" => "not allowed"));

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $ids = array();
    foreach (explode(",", isset($_GET["ids"]) ? (string)$_GET["ids"] : "") as $s) {
        if (ctype_digit($s)) $ids[] = intval($s);
    }
    $ids = array_slice(array_values(array_unique($ids)), 0, 100);
    if (!$ids) reply(200, array("requests" => array()));
    // any request, not just the caller's: "AI analyze" can be run on archive bundles others requested
    $stmt = $conn->prepare("SELECT ID, SubmitHost, Status, NAttempts, NFilesCopied, NFilesMissing, ResultPath, AnalysisRequested, LEFT(Message, 1000) Message
                            FROM LogRequests WHERE ID IN (" . implode(",", $ids) . ")");
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    reply(200, array("requests" => $rows));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405, array("error" => "POST or GET only"));
// basic-auth credentials ride along on cross-site posts; a custom header cannot be sent cross-site without CORS
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] !== 'XMLHttpRequest') {
    reply(403, array("error" => "bad request origin"));
}
if (isset($_POST["analyze"]) && $_POST["analyze"] === "1" && !logs_is_foreman($conn, $user)) {
    reply(403, array("error" => "AI log analysis is limited to foremen"));
}

// POST analyzeID=N: AI-analyze the already-shipped result of a finished request (never analyzed, or the analysis failed);
// the librarian picks it up and emails the report to the caller
if (isset($_POST["analyzeID"])) {
    if (!logs_is_foreman($conn, $user)) reply(403, array("error" => "AI log analysis is limited to foremen"));
    $aid = ctype_digit((string)$_POST["analyzeID"]) ? intval($_POST["analyzeID"]) : 0;
    if ($aid <= 0) reply(400, array("error" => "bad request ID"));
    $stmt = $conn->prepare("UPDATE LogRequests SET AnalysisRequested = 1, AnalysisBy = ?
                            WHERE ID = ? AND Status = 'done' AND ResultPath IS NOT NULL AND Purged IS NULL AND AnalysisRequested IN (0, -1)");
    $stmt->bind_param("si", $user, $aid);
    if (!$stmt->execute()) reply(500, array("error" => "update failed"));
    if ($stmt->affected_rows !== 1) reply(409, array("error" => "request " . $aid . " is not finished, was cleaned up, or is already analyzed"));
    $stmt->close();
    $conn->close();
    reply(200, array("ok" => true, "id" => $aid));
}

$stmt = $conn->prepare("SELECT COUNT(*) FROM LogRequests WHERE RequestedBy = ? AND Status IN ('queued', 'running')");
$stmt->bind_param("s", $user);
$stmt->execute();
$stmt->bind_result($pending);
$stmt->fetch();
$stmt->close();
if ($pending >= $MAX_PENDING) reply(429, array("error" => "you already have " . $pending . " log requests pending"));

$scope = isset($_POST["scope"]) ? (string)$_POST["scope"] : "";
$hosts = array();  // SubmitHost => matching failures
$windowStart = null;
$windowEnd = null;
$modesJson = null;
$projectsJson = null;

if ($scope === "project") {
    $pid = isset($_POST["projID"]) && ctype_digit((string)$_POST["projID"]) ? intval($_POST["projID"]) : 0;
    if ($pid <= 0) reply(400, array("error" => "bad project ID"));
    $stmt = $conn->prepare("SELECT " . $HOST_SQL . " h, COUNT(*) n, DATE_FORMAT(MIN(a.Creation_Time), '%Y-%m-%d %H:%i') t0
                            FROM Attempts a JOIN Jobs j ON j.ID = a.Job_ID
                            WHERE j.Project_ID = ? AND a.SubmitHost IS NOT NULL AND a.Completed_Time IS NOT NULL
                              AND a.BatchSystem = 'OSG' AND a.Status != '3'
                              AND ((a.ExitCode IS NOT NULL AND a.ExitCode != 0) OR a.Status = '6')
                            GROUP BY h");
    $stmt->bind_param("i", $pid);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $hosts[$r["h"]] = intval($r["n"]);
        if ($windowStart === null || strcmp($r["t0"], $windowStart) < 0) $windowStart = $r["t0"];
    }
    $stmt->close();
    if (!$hosts && scalar($conn, "SELECT Tested FROM Project WHERE ID = " . $pid) === "-1") {
        // nothing failed on OSG, but the librarian still ships the project's test-failure email
        $h = scalar($conn, "SELECT Host FROM MCLibrarian ORDER BY LastBeat DESC LIMIT 1");
        if ($h) $hosts[$h] = 0;
    }
    $projectsJson = json_encode(array($pid));
    $none = "project " . $pid . " has no failed OSG attempts";
} elseif ($scope === "window") {
    $from = isset($_POST["from"]) ? (string)$_POST["from"] : "";
    $to = isset($_POST["to"]) ? (string)$_POST["to"] : "";
    if (!preg_match($DT_RE, $from) || ($to !== "" && !preg_match($DT_RE, $to))) reply(400, array("error" => "bad time window"));
    $nowLocal = scalar($conn, "SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')");
    $fromTs = strtotime($from . ":00 UTC");
    $toTs = strtotime(($to === "" ? $nowLocal : $to . ":00") . " UTC");
    if ($fromTs === false || $toTs === false || $toTs <= $fromTs || $toTs - $fromTs > $MAX_SPAN) {
        reply(400, array("error" => "window must be under 93 days with the start before the end"));
    }

    $modes = array();
    $rawModes = isset($_POST["modes"]) ? $_POST["modes"] : array();
    if (!is_array($rawModes) || count($rawModes) > $MAX_MODES) reply(400, array("error" => "too many failure modes"));
    foreach ($rawModes as $m) {
        $m = is_string($m) ? trim($m) : "";
        if ($m === "" || strlen($m) > $MAX_MODE_LEN || preg_match('/[\x00-\x1F\x7F]/', $m)) reply(400, array("error" => "bad failure mode"));
        $modes[strtolower($m)] = $m;
    }

    $maxID = intval(scalar($conn, "SELECT MAX(ID) FROM Attempts"));
    $scanFrom = firstIdSince($conn, $maxID, gmdate("Y-m-d H:i:s", $fromTs - $SCAN_DAYS * 86400));
    $toID = $to === "" ? $maxID + 1 : firstIdSince($conn, $maxID, $to . ":00");
    $fromSql = $from . ":00";
    $toSql = $to === "" ? $nowLocal : $to . ":00";
    $stmt = $conn->prepare("SELECT " . $HOST_SQL . " h, Status, ExitCode, IF(ExitCode = 404, NULL, ProgramFailed) pf, COUNT(*) n
                            FROM Attempts a
                            WHERE ID >= " . intval($scanFrom) . " AND ID < " . intval($toID) . " AND SubmitHost IS NOT NULL
                              AND Completed_Time >= ? AND Completed_Time <= ? AND " . $FAILED_OSG . "
                            GROUP BY h, Status, ExitCode, pf");
    $stmt->bind_param("ss", $fromSql, $toSql);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        if ($modes && !isset($modes[strtolower(failureCause($r["Status"], $r["ExitCode"], $r["pf"]))])) continue;
        $hosts[$r["h"]] = (isset($hosts[$r["h"]]) ? $hosts[$r["h"]] : 0) + intval($r["n"]);
    }
    $stmt->close();
    $windowStart = $from;
    $windowEnd = $to === "" ? null : $to;
    if ($modes) {
        $modesJson = json_encode(array_values($modes), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($modesJson) > 65000) reply(400, array("error" => "failure mode list too long"));
    }
    $none = "no matching OSG failures in that window";
} elseif ($scope === "held") {
    // one row per submit host that has a held OSG attempt from the window; that host's librarian runs
    // MCHeldReasons.py without --any-host, so it only reports its own schedd's queue
    $from = isset($_POST["from"]) ? (string)$_POST["from"] : "";
    $to = isset($_POST["to"]) ? (string)$_POST["to"] : "";
    if (!preg_match($DT_RE, $from) || ($to !== "" && !preg_match($DT_RE, $to))) reply(400, array("error" => "bad time window"));
    $nowLocal = scalar($conn, "SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')");
    $fromSql = $from . ":00";
    $toSql = $to === "" ? $nowLocal : $to . ":00";
    if (strcmp($fromSql, $toSql) >= 0) reply(400, array("error" => "window start must be before its end"));
    $stmt = $conn->prepare("SELECT " . $HOST_SQL . " h, COUNT(*) n FROM Attempts a
                            WHERE BatchSystem = 'OSG' AND SubmitHost IS NOT NULL
                              AND Status = '5' AND Creation_Time >= ? AND Creation_Time < ?
                            GROUP BY h");
    $stmt->bind_param("ss", $fromSql, $toSql);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $hosts[$r["h"]] = intval($r["n"]);
    }
    $stmt->close();
    $windowStart = $from;
    $windowEnd = $to === "" ? null : $to;
    $none = "no held OSG attempts from that window";
} else {
    reply(400, array("error" => "scope must be project, window, or held"));
}

if (!$hosts) reply(200, array("ok" => true, "requests" => array(), "message" => $none));

$kind = $scope === "held" ? "held_reasons" : "failed_logs";
$stmt = $conn->prepare("INSERT INTO LogRequests (RequestedBy, SubmitHost, WindowStart, WindowEnd, Modes, Projects, AnalysisRequested, Kind) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$analysis = isset($_POST["analyze"]) && $_POST["analyze"] === "1" ? 1 : 0;
$out = array();
foreach ($hosts as $h => $n) {
    $stmt->bind_param("ssssssis", $user, $h, $windowStart, $windowEnd, $modesJson, $projectsJson, $analysis, $kind);
    if (!$stmt->execute()) reply(500, array("error" => "insert failed", "requests" => $out));
    $out[] = array("id" => $stmt->insert_id, "host" => $h, "failures" => $n);
}
$stmt->close();
$conn->close();
reply(200, array("ok" => true, "requests" => $out, "failures" => array_sum($hosts)));
