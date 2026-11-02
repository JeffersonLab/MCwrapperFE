
<?php
require_once "writerConnection.php";
function NotifyComplete($conn)
{
    
// Check connection
    if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
    }

    //echo "<br> In NotifyComplete()";
    $sql = " SELECT ID, Submitter, Email, OutputLocation, FinalDestination FROM Project WHERE ID=?";
    
    $stmt = $conn->prepare($sql);
    
    $stmt->bind_param("i", $_GET['projID'] );
    
    $msg="";
    if ($stmt->execute() == TRUE) {
        $stmt->store_result();
        $id="0";
        $submitter="na";
        $email="blah";
        $outputloc="./";
        $finaldest="";
        $stmt->bind_result($id,$submitter, $email, $outputloc, $finaldest);
        $stmt->fetch();
            // output data of each row
    
    
     $msg="Dear ";
     $msg= $msg . $submitter . ",\n";
     $msg = $msg . "\n\n";
     $msg = $msg . "Your MC sample (#" . $id . ") has been completed and may be found: \n";
     if (is_null($finaldest))
     {
        $msg = $msg . $outputloc;
     }
     else
     {
        $msg = $msg . $finaldest;
     }
     echo $msg;
     if($id != 0 && $submitter != "blah")
     {
     mail($email,"GlueX MC Request #" . $id . " Completed" ,$msg);
     }


    $sql2 = "UPDATE Project Set Notified=1 WHERE ID=?";
    $stmt2 = $conn->prepare($sql2);
    
    $stmt2->bind_param("i", $_GET['projID'] );
    $stmt2->execute();

    }
    else
    {
        echo "<br>Query Failed";
    }
     $stmt->free_result();
    
     /* close statement */
     $stmt->close();
     $conn->close();
     return "Notified of Completion";
}

function FullProjectReset($conn)
{
    
// Check connection
    if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
    }

    //echo "<br> In FullReset()<br>";
    $projID = intval($_GET["projID"]);
    $sql = "DELETE FROM Attempts where Job_ID in ( SELECT ID FROM Jobs WHERE Project_ID=" . $projID." );";
    //echo $sql;
    $sql2 = "DELETE FROM Jobs WHERE Project_ID=" . $projID.";";
    $sql3 = "UPDATE Project SET Is_Dispatched='0',Completed_Time=NULL,Dispatched_Time=NULL WHERE ID=" . $projID.";";

    $result = $conn->query($sql);

$result2 = $conn->query($sql2);

$result3 = $conn->query($sql3);


     $conn->close();
     return "RESET COMPLETE";
}
function RetestProject($conn)
{
    
// Check connection
    if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
    }

    //echo "<br> InTestReset()<br>";
    $sql = "UPDATE Project Set Tested=0 WHERE ID=" . intval($_GET["projID"]);
    //echo $sql . "<br>";

    $result = $conn->query($sql);
    //echo "here";
    //echo $result;
    $conn->commit();

     $conn->close();
     return "READY TO RESTEST PROJECT";
}

function RecallProject($conn)
{
    
// Check connection
    if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
    }

    //echo "<br> InTestReset()<br>";
    $sql = "UPDATE Project Set Tested=2 WHERE ID=" . intval($_GET["projID"]);
    //echo $sql . "<br>";

    $result = $conn->query($sql);
    //echo "here";
    //echo $result;
    $conn->commit();

     $conn->close();
     return "FLAGGING PROJECT FOR RECALL";
}
function ResumeProject($conn)
{
    if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
    }

    $projID = intval($_GET["projID"]);
    $stmt = $conn->prepare("SELECT (SELECT COUNT(*) FROM Jobs WHERE Project_ID=?) FROM Project WHERE ID=?");
    $stmt->bind_param("ii", $projID, $projID);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows == 0) {
        $stmt->close();
        $conn->close();
        return "Project " . $projID . " not found";
    }
    $njobs = 0;
    $stmt->bind_result($njobs);
    $stmt->fetch();
    $stmt->close();

    // no Jobs rows means it never dispatched: AutoLaunch only tests/dispatches Tested=0 with Dispatched_Time NULL
    if ($njobs == 0) {
        $stmt = $conn->prepare("UPDATE Project SET Tested=0, Is_Dispatched='0', Dispatched_Time=NULL, Completed_Time=NULL, Notified=NULL WHERE ID=?");
        $stmt->bind_param("i", $projID);
        $stmt->execute();
        $stmt->close();
        $conn->close();
        return "Project " . $projID . " was never dispatched; queued for test and dispatch";
    }

    // Tested=0: AutoLaunch retests (no re-dispatch since Jobs exist); a pass sets Tested=1, then
    // RetryAllJobs re-runs removed/failed jobs (needs Is_Dispatched=1.0, Completed_Time NULL) and
    // MCSubmitter launches never-submitted jobs (needs Notified NULL, IsActive=1)
    $conn->autocommit(false);
    $stmt = $conn->prepare("UPDATE Jobs SET IsActive=1 WHERE Project_ID=?");
    $stmt->bind_param("i", $projID);
    $ok = $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare("UPDATE Project SET Tested=0, Is_Dispatched='1.0', Completed_Time=NULL, Notified=NULL WHERE ID=?");
    $stmt->bind_param("i", $projID);
    $ok = $stmt->execute() && $ok;
    $stmt->close();
    if ($ok) {
        $conn->commit();
    } else {
        $conn->rollback();
    }
    $conn->close();
    return $ok ? "Resuming project " . $projID . ": queued for retest; once it passes, removed/failed jobs are retried and unsubmitted jobs launched" : "Resume failed";
}
function CopyProject()
{
    return "https://halldweb-rh9.jlab.org/gluex_sim/SubmitSim.html?mod=2&prefill=" . intval($_GET["projID"]) ;
   
}
function DeclareComplete($conn)
{
    
// Check connection
    if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
    }

    //echo "<br> InTestReset()<br>";
    $sql = "UPDATE Project Set Tested=4,Completed_Time=NOW() WHERE ID=" . intval($_GET["projID"]);
    //echo $sql . "<br>";

    $result = $conn->query($sql);
    //echo "here";
    //echo $result;
    $conn->commit();

    $conn->close();
    return "Declaring Project complete even with uncompleted jobs";
}
function getMCconfig()
{
    $cmdstr='python /group/halld/www/halldweb-rh9/html/gluex_sim/MCDispatcher.py writeconfig -rlim ' . intval($_GET["projID"]);
    $command = escapeshellcmd($cmdstr);
    #echo $command;
    #echo "<br>";
    $output = shell_exec($command);
    #echo "done with shell exec";
    #echo "<br>";
    #echo $output;
    return $output;
    
}
function CancelProject($conn)
{
   
// Check connection
    if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
    }

    $projID = intval($_GET["projID"]);
    $compSQL="SELECT COUNT(ID) from Attempts where Status='4' && ExitCode=0 && Job_ID in (SELECT ID FROM Jobs where Project_ID=". $projID .");";

    $result = $conn->query($compSQL);
    $row = $result->fetch_assoc();
  
    if($row["COUNT(ID)"] != 0)
    {
        $conn->close();
        return "Cannot cancel as the project has some completed jobs.  Either 'recall' the project to effectively pause the project.  Or declare it completed";
    }



    //echo "<br> InTestReset()<br>";
    $sql = "UPDATE Project Set Tested=3 WHERE ID=" . $projID;
    //echo $sql . "<br>";

    $result = $conn->query($sql);
    //echo "here";
    //echo $result;
    $conn->commit();


    $conn->close();
    return "Recalling jobs and deleting project";
}

//$servername = "hallddb-ext.jlab.org";
//$username = "mcuser";
//$password = "";
//$dbname = "gluex_mc_test";
//$rconn = mysqli_connect($servername, $username, $password, $dbname);
$fsql = "SELECT name from Users where Foreman=1;";
$fresult = $conn->query($fsql);

$foremen=[];

while ($frow = $fresult->fetch_assoc()) {
    #echo($frow["name"]);
    $foremen[]=$frow["name"];
}
#print_r($fresult->fetch);
//$rconn->close();

// rh9 auth sets REMOTE_USER (possibly user@REALM) rather than PHP_AUTH_USER
$authUser = "";
foreach (array('PHP_AUTH_USER', 'REMOTE_USER', 'REDIRECT_REMOTE_USER') as $k) {
    if (!empty($_SERVER[$k])) { $authUser = preg_replace('/@.*$/', '', (string)$_SERVER[$k]); break; }
}

if (in_array($authUser,$foremen,TRUE))
{   $out="";
    if($_GET["Mode"] == 'NotifyComplete')
    {
       $out=NotifyComplete($conn);
    }
    else if($_GET["Mode"]=="FullReset")
    {
        $out=FullProjectReset($conn);
    }
    else if($_GET["Mode"]=="ReTest")
    {
        $out=RetestProject($conn);
    }
    else if($_GET["Mode"]=="Recall")
    {
        $out=RecallProject($conn);
    }
    else if($_GET["Mode"]=="Resume")
    {
        $out=ResumeProject($conn);
    }
    else if($_GET["Mode"]=="DeclareComplete")
    {
        $out=DeclareComplete($conn);
    }
    else if($_GET["Mode"]=="Cancel")
    {
        $out=CancelProject($conn);
    }
    else if($_GET["Mode"]=="MC.config")
    {
        $out=getMCconfig();
    }
    else if($_GET["Mode"]=="CopyProject")
    {
        $out=CopyProject();
    }

}

echo $out;
return $out;
?>
