<?php
// Usage history for the Records "Stats" popup: per-day core/CPU hours of attempts (by creation date, JLab time) and
// per-project size, submitter, events and generator (by submit date). Binning and windows are done in the browser.
// Attempts has no time index, so daily totals are rolled up once by primary-key chunks into a cache file; attempts
// newer than $FREEZE_DAYS are re-summed on each refresh. A cold build spans several requests ("building": true).
mysqli_report(MYSQLI_REPORT_OFF);
require_once "readerConnection.php";

header('Content-Type: application/json');
header('Cache-Control: private, no-store');

$FREEZE_DAYS = 30;      // attempts created before this are treated as final
$CHUNK       = 1000000; // Attempts IDs per rollup query (~1-2 s each)
$BUDGET      = 20;      // seconds of rollup work per request
$REFRESH     = 600;     // seconds between re-summing the recent tail and project sizes
// unset times were written as the epoch, which reads back as 1969-12-31 in JLab time
define("UNRECORDED_BEFORE", "1970-01-02");

$cacheFile = sys_get_temp_dir() . "/mcwrapper_stats_" . md5(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : "") . ".json";

function fail_json($msg)
{
    echo json_encode(array("error" => $msg));
    exit;
}

function scalar($conn, $sql)
{
    $res = $conn->query($sql);
    if (!$res) return null;
    $row = $res->fetch_row();
    return $row ? $row[0] : null;
}

// Smallest Attempts.ID created at or after unix time $ts (IDs grow with Creation_Time).
function firstIdSince($conn, $maxID, $ts)
{
    $lo = 1;
    $hi = $maxID + 1;
    while ($lo < $hi) {
        $mid = (int)floor(($lo + $hi) / 2);
        $res = $conn->query("SELECT ID, UNIX_TIMESTAMP(Creation_Time) ct FROM Attempts WHERE ID >= " . intval($mid) . " ORDER BY ID LIMIT 1");
        $row = $res ? $res->fetch_assoc() : null;
        if (!$row) {
            $hi = $mid;
        } elseif ($row["ct"] !== null && intval($row["ct"]) >= $ts) {
            $hi = $mid;
        } else {
            $lo = intval($row["ID"]) + 1;
        }
    }
    return $lo;
}

// Adds per-day [core seconds, cpu seconds, attempts] for IDs in [$a, $b) into $days. Core = wall x cores requested.
function rollup($conn, $a, $b, &$days)
{
    $res = $conn->query(
        "SELECT DATE(Creation_Time) d,
                SUM(TIME_TO_SEC(WallTime) * GREATEST(IFNULL(ThreadsRequested, 1), 1)) core,
                SUM(TIME_TO_SEC(CPUTime)) cpu, COUNT(*) n
         FROM Attempts
         WHERE ID >= " . intval($a) . " AND ID < " . intval($b) . " AND Status != '3' AND Creation_Time IS NOT NULL
         GROUP BY d"
    );
    if (!$res) return false;
    while ($r = $res->fetch_assoc()) {
        $d = $r["d"];
        if (!isset($days[$d])) $days[$d] = array(0, 0, 0);
        $days[$d][0] += floatval($r["core"]);
        $days[$d][1] += floatval($r["cpu"]);
        $days[$d][2] += intval($r["n"]);
    }
    $res->free();
    return true;
}

// du -h style size ("511G", "2.2T", "4.0K") to bytes
function duBytes($s)
{
    if ($s === null || !preg_match('/^\s*([\d.]+)\s*([KMGTPE]?)/i', $s, $m)) return null;
    $exp = $m[2] === "" ? 0 : strpos("KMGTPE", strtoupper($m[2])) + 1;
    return floatval($m[1]) * pow(1024, $exp);
}

function output($state)
{
    $days = $state["frozen"];
    foreach ($state["tail"] as $d => $v) {
        if (!isset($days[$d])) $days[$d] = array(0, 0, 0);
        $days[$d][0] += $v[0];
        $days[$d][1] += $v[1];
        $days[$d][2] += $v[2];
    }
    ksort($days);
    $rows = array();
    foreach ($days as $d => $v) {
        if ($d < UNRECORDED_BEFORE) continue;
        $rows[] = array($d, round($v[0] / 3600, 2), round($v[1] / 3600, 2), $v[2]);
    }
    $span = max(1, $state["target"] - $state["minID"]);
    echo json_encode(array(
        "generated" => $state["tailAt"] ? date("c", $state["tailAt"]) : null,
        "core" => array(
            "building" => !$state["done"],
            "progress" => $state["done"] ? 1 : round(max(0, $state["frozenID"] - $state["minID"]) / $span, 3),
            "days" => $state["done"] ? $rows : array()
        ),
        "projects" => isset($state["projects"]) ? $state["projects"] : array("gens" => array(), "rows" => array())
    ));
}

$lock = fopen($cacheFile . ".lock", "c");
if (!$lock || !flock($lock, LOCK_EX)) fail_json("cache lock");

$state = is_file($cacheFile) ? json_decode(file_get_contents($cacheFile), true) : null;
if (!is_array($state) || !isset($state["v"]) || $state["v"] !== 1) {
    $state = array("v" => 1, "minID" => 0, "frozenID" => 0, "target" => 0, "done" => false,
                   "frozen" => array(), "tail" => array(), "tailAt" => 0, "projects" => array("gens" => array(), "rows" => array()));
}

if ($state["done"] && isset($state["projects"]) && time() - $state["tailAt"] < $REFRESH) {
    output($state);
    exit;
}

if (!isset($conn) || !$conn) fail_json("database unavailable");
$t0 = microtime(true);

$dbNow = intval(scalar($conn, "SELECT UNIX_TIMESTAMP()"));
$maxID = intval(scalar($conn, "SELECT MAX(ID) FROM Attempts"));
if (!$dbNow || !$maxID) fail_json("db query");
if (!$state["minID"]) {
    $state["minID"] = intval(scalar($conn, "SELECT MIN(ID) FROM Attempts"));
    $state["frozenID"] = $state["minID"];
}
$state["target"] = max($state["frozenID"], firstIdSince($conn, $maxID, $dbNow - $FREEZE_DAYS * 86400));

while ($state["frozenID"] < $state["target"] && microtime(true) - $t0 < $BUDGET) {
    $end = min($state["frozenID"] + $CHUNK, $state["target"]);
    if (!rollup($conn, $state["frozenID"], $end, $state["frozen"])) fail_json("db query");
    $state["frozenID"] = $end;
}
$state["done"] = $state["frozenID"] >= $state["target"];

if ($state["done"]) {
    $tail = array();
    if (!rollup($conn, $state["frozenID"], $maxID + 1, $tail)) fail_json("db query");
    $state["tail"] = $tail;
    $state["tailAt"] = time();

    // [submit day, output bytes or null when never measured, user #, events requested, generator #];
    // users are numbered so the page can count them without seeing usernames
    $rows = array();
    $users = array();
    $gens = array();
    $res = $conn->query("SELECT DATE(Submit_Time) d, TotalSizeOut, UName, NumEvents, Generator FROM Project WHERE Submit_Time >= '" . UNRECORDED_BEFORE . "' ORDER BY Submit_Time");
    if (!$res) fail_json("db query");
    while ($r = $res->fetch_assoc()) {
        $u = (string)$r["UName"];
        if (!isset($users[$u])) $users[$u] = count($users);
        $g = trim((string)$r["Generator"]);
        if ($g === "") $g = "unknown";
        if (!isset($gens[$g])) $gens[$g] = count($gens);
        $rows[] = array($r["d"], duBytes($r["TotalSizeOut"]), $users[$u], floatval($r["NumEvents"]), $gens[$g]);
    }
    $res->free();
    $state["projects"] = array("gens" => array_keys($gens), "rows" => $rows);
    unset($state["disk"]);
}
$conn->close();

$tmp = $cacheFile . "." . getmypid();
if (file_put_contents($tmp, json_encode($state)) !== false) rename($tmp, $cacheFile);
flock($lock, LOCK_UN);

output($state);
?>
