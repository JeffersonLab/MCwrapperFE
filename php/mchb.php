<?php
require_once "readerConnection.php";
// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

$mcoverlord_query = "SELECT * FROM MCOverlord ORDER BY ID DESC LIMIT 5;";

$result = $conn->query($mcoverlord_query);
$data = array();
$Overlord_data=array();
if ($result->num_rows > 0) {
// output data of each row
    while($row = $result->fetch_assoc()) {
        $Overlord_data[]=$row;
     //echo "id: " . $row["id"]. " - Run: " . $row["run"]. "<br>";
    }
} 

$data["MCOverlord"]=$Overlord_data;

$mcdrone_query = "SELECT * FROM MCDrone ORDER BY ID DESC LIMIT 5;";

$Dresult = $conn->query($mcdrone_query);
$Drone_data=array();
if ($Dresult->num_rows > 0) {
// output data of each row
    while($Drow = $Dresult->fetch_assoc()) {
        $Drone_data[]=$Drow;
     //echo "id: " . $row["id"]. " - Run: " . $row["run"]. "<br>";
    }
}
$data["MCDrone"]=$Drone_data;

$mcsubmit_query = "SELECT * FROM MCSubmitter ORDER BY ID DESC LIMIT 5;";

$Sresult = $conn->query($mcsubmit_query);
$Submit_data=array();
if ($Sresult->num_rows > 0) {
// output data of each row
    while($Srow = $Sresult->fetch_assoc()) {
        $Submit_data[]=$Srow;
     //echo "id: " . $row["id"]. " - Run: " . $row["run"]. "<br>";
    }
}
$data["MCSubmitter"]=$Submit_data;

$mcmover_query = "SELECT * FROM MCMover ORDER BY ID DESC LIMIT 5;";

$Mresult = $conn->query($mcmover_query);
$mover_data=array();
if ($Mresult->num_rows > 0) {
// output data of each row
    while($Mrow = $Mresult->fetch_assoc()) {
        $mover_data[]=$Mrow;
     //echo "id: " . $row["id"]. " - Run: " . $row["run"]. "<br>";
    }
}
$data["MCMover"]=$mover_data;

$lastSub_query = "select BatchSystem from Attempts Order by ID desc limit 1;";
$LSresult = $conn->query($lastSub_query);
$LS_data=array();
if ($LSresult->num_rows > 0) {
// output data of each row
    while($LSrow = $LSresult->fetch_assoc()) {
        $LS_data[]=$LSrow;
     //echo "id: " . $row["id"]. " - Run: " . $row["run"]. "<br>";
    }
}
$data["LastSub"]=$LS_data;

// ages computed by the DB so the browser's clock/timezone does not matter; newest run first
$hb = array();
foreach (array("MCOverlord", "MCDrone", "MCSubmitter") as $hbTable) {
    $runs = array();
    $hbRes = $conn->query("SELECT Status, TIMESTAMPDIFF(SECOND, StartTime, NOW()) AS age,
        TIMESTAMPDIFF(SECOND, StartTime, COALESCE(EndTime, NOW())) AS dur FROM " . $hbTable . " ORDER BY ID DESC LIMIT 1");
    if ($hbRes) {
        while ($r = $hbRes->fetch_assoc()) {
            $runs[] = array("status" => $r["Status"], "age" => intval($r["age"]), "dur" => intval($r["dur"]));
        }
        $hbRes->free();
    }
    $hb[$hbTable] = $runs;
}
$data["hb"]=$hb;

// MCLogLibrarian keeps one row per process and bumps LastBeat every poll
$data["librarian"] = null;
try {
    $libRes = $conn->query("SELECT Host, Status, Busy, TIMESTAMPDIFF(SECOND, LastBeat, NOW()) AS beat,
        TIMESTAMPDIFF(SECOND, StartTime, NOW()) AS up FROM MCLibrarian ORDER BY LastBeat DESC LIMIT 1");
    if ($libRes && ($r = $libRes->fetch_assoc())) {
        $q = $conn->query("SELECT COUNT(*) n, TIMESTAMPDIFF(SECOND, MIN(Creation_Time), NOW()) oldest FROM LogRequests WHERE Status = 'queued'");
        $qr = $q ? $q->fetch_assoc() : null;
        $data["librarian"] = array("host" => $r["Host"], "status" => $r["Status"], "busy" => intval($r["Busy"]),
            "beat" => intval($r["beat"]), "up" => intval($r["up"]),
            "queued" => $qr ? intval($qr["n"]) : 0, "oldestQueued" => ($qr && $qr["oldest"] !== null) ? intval($qr["oldest"]) : null);
    }
} catch (Throwable $e) {
    // table not created yet: the card shows "no heartbeats"
}

$conn->close();

echo json_encode($data);
return json_encode($data);
?>