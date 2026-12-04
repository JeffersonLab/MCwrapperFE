<?php
// Read-only listing of every project for Records.html. Leaves out submitter IPs/usernames, wallet and config blobs;
// "Mine" says whether the caller submitted the project.
require_once "readerConnection.php";

header('Content-Type: application/json');
header('Cache-Control: private, no-store');

if (!isset($conn) || !$conn) {
    http_response_code(500);
    echo json_encode(array("data" => array(), "error" => "database unavailable"));
    exit;
}

$user = "";
foreach (array('PHP_AUTH_USER', 'REMOTE_USER', 'REDIRECT_REMOTE_USER') as $k) {
    if (!empty($_SERVER[$k])) { $user = preg_replace('/@.*$/', '', (string)$_SERVER[$k]); break; }
}

$stmt = $conn->prepare("SELECT ID, Email, Exp, Submit_Time, Tested, Is_Dispatched, Dispatched_Time, Completed_Time, Notified,
                               RunNumLow, RunNumHigh, NumEvents, Generator, BKG, VersionSet, SimVersionSet, ANAVersionSet,
                               RCDBQuery, OutputLocation, LEFT(ReactionLines, 300) AS ReactionLines,
                               IF(UName = ?, 1, 0) AS Mine
                        FROM Project ORDER BY ID DESC");
$stmt->bind_param("s", $user);
$stmt->execute();
$result = $stmt->get_result();

$jsonFlags = defined('JSON_PARTIAL_OUTPUT_ON_ERROR') ? JSON_PARTIAL_OUTPUT_ON_ERROR : 0;
echo '{"data":[';
$first = true;
while ($row = $result->fetch_assoc()) {
    echo ($first ? "" : ",") . json_encode($row, $jsonFlags);
    $first = false;
}
echo ']}';
$stmt->close();
$conn->close();
?>
