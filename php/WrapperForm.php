<?php

// Proxy prepends the real client IP to X-Forwarded-For; fall back to REMOTE_ADDR if missing/invalid.
function GetClientIP()
{
    if ( isset($_SERVER['HTTP_X_FORWARDED_FOR']) )
    {
        $forwarded = explode(",", $_SERVER['HTTP_X_FORWARDED_FOR']);
        $candidate = trim($forwarded[0]);
        if ( filter_var($candidate, FILTER_VALIDATE_IP) )
        {
            return $candidate;
        }
    }
    return $_SERVER['REMOTE_ADDR'];
}

// rh9 auth may set only REMOTE_USER (possibly user@REALM); everything below reads PHP_AUTH_USER
if ( empty($_SERVER['PHP_AUTH_USER']) )
{
    foreach ( array('REMOTE_USER', 'REDIRECT_REMOTE_USER') as $k )
    {
        if ( !empty($_SERVER[$k]) )
        {
            $_SERVER['PHP_AUTH_USER'] = preg_replace('/@.*$/', '', (string)$_SERVER[$k]);
            break;
        }
    }
}

function UpdateProject($conn)
{
    $dateNOW = date("m-d-Y");
    $timeNOW = date("h:i:sa");
    $datetimeNOW = date("Ymdhisa");

    $rungen = 0;
    $savegen = 0;

    $rungeant = 0;
    $savegeant = 0;

    $runsmear = 0;
    $savesmear = 0;

    $runrecon = 0;
    $saverecon = 0;

    $geant_secondaries=0;

    $rcdb_query="";

    if( isset($_GET["rcdbq"]) )
    {
        $rcdb_query=$_GET["rcdbq"];
        $rcdb_query=str_replace("&&","and",$rcdb_query);
    }

    $VerSet=NULL;

    if(isset($_GET["recon_versionSet"]) && $_GET["recon_versionSet"] != "")
    {
        $VerSet=$_GET["recon_versionSet"];
    }

    $simVerSet=NULL;

    if(isset($_GET["sim_versionSet"]) && $_GET["sim_versionSet"] != "")
    {
        $simVerSet=$_GET["sim_versionSet"];
    }

    $anaVerSet=NULL;

    if( $_GET["anaverSet"] != "" )
    {
        $anaVerSet=$_GET["anaverSet"];
    }

    $coherent=NULL;

    if( isset($_GET["cohPos"]) )
    {
        $coherent=$_GET["cohPos"];
    }

    if ( isset($_GET["GeantSecondaries"]) )
    {
        $geant_secondaries = 1;
    }

    if ( isset($_GET["RunGeneration"]) )
    {
        $rungen = 1;
    }
    if ( isset($_GET["SaveGeneration"]) )
    {
        $savegen = 1;
    }

    if ( isset($_GET["RunGeant"]) )
    {
        $rungeant = 1;
    }
    if ( isset($_GET["SaveGeant"]) )
    {
        $savegeant = 1;
    }

    if ( isset($_GET["RunSmear"] ) )
    {
        $runsmear = 1;
    }
    if ( isset($_GET["SaveSmear"] ) )
    {
        $savesmear = 1;
    }

    if ( isset($_GET["RunRecon"]) )
    {
        $runrecon = 1;
    }
    if ( isset($_GET["SaveRecon"]) )
    {
        $saverecon = 1;
    }

    $eBeamE=NULL;
    if ( isset($_GET["eBeamE"]) )
    {
        $eBeamE = $_GET["eBeamE"];
    }

    $eBeamI=NULL;
    if ( isset($_GET["eBeamI"]) )
    {
        $eBeamI = $_GET["eBeamI"];
    }

    $msg = $_GET["username"] . ", I received your request to update your Monte Carlo project on " . $dateNOW . " at " . $timeNOW . "\n";
    #echo $msg;
    $addrange="";
    $runlow = $_GET["runnumber"];
    $runhigh = $runlow;
    if ( $_GET["maxRunNum"] != "" )
    {
        $addrange=" to " . $_GET["maxRunNum"];
        $runhigh = $_GET["maxRunNum"];
    }

    $fullOutput = "/lustre19/expphy/cache/halld/gluex_simulations/REQUESTED_MC/" . $_GET["outputloc"] . "_" . $datetimeNOW . "/";



    $configstub = "";
    #$configstub = $configstub . "DATA_OUTPUT_BASE_DIR=" . $fullOutput . "\n";

    $configstub = $configstub . "NCORES=1\n";

    $generator_to_use = $_GET["generator"];

    if ( $generator_to_use == "file")
    {
        $generator_to_use = "file:/" . $_GET["generator_config"];
    }

    #$configstub = $configstub . "GENERATOR=" . $generator_to_use . "\n";
    #$configstub = $configstub . "GENERATOR_CONFIG=" . $_GET["generator_config"] . "\n";
    #$configstub = $configstub . "GEANT_VERSION=" . $_GET["Geantver"] . "\n";

    $bkg = $_GET["bkg"];

    // the form's option is "Random loc:/"; gluex_MC.py only recognises "loc:<path>"
    $isLoc = strpos((string)$_GET["bkg"], "Random loc:") === 0;
    if ( $isLoc )
    {
        $bkg = "loc:/" . $_GET["randomtag"];
    }

    if ( $_GET["randomtag"] != "" && $_GET["bkg"] != "loc" && !$isLoc )
    {
        $bkg = $bkg . ":" . $_GET["randomtag"];
    }

    if ( isset($_GET["NoTag"] ) )
    {
        $bkg = $bkg . "+NoTag";
    }

    $RL = $_GET["ReactionLines"];

    
    if ( $_GET["ANAStyle"] == "JanaConfig" )
    {
        $RL = "file:" . $_GET["ReactionLines"];
    }
    #$configstub = $configstub . "BKG=" . $bkg . "\n";

    $genpost_str="";
    if ( $_GET["GenPost"] != "None" )
    {
        $genpost_str = $_GET["GenPost"];
        if( $genpost_str == "decay_evtgen")
        {
            #three file strings
            if( $_GET["f1_input"] == "" || $_GET["f1_input"] == "Default" )
            {
                $genpost_str = $genpost_str . ":Default";
            }
            else
            {
                $genpost_str = $genpost_str . ":" . $_GET["f1_input"];
            }

            if( $_GET["f2_input"] == "" || $_GET["f2_input"] == "Default" )
            {
                $genpost_str = $genpost_str . ":Default";
            }
            else
            {
                $genpost_str = $genpost_str . ":" . $_GET["f2_input"];
            }

            if( $_GET["f3_input"] == "" || $_GET["f3_input"] == "Default" )
            {
                $genpost_str = $genpost_str . ":Default";
            }
            else
            {
                $genpost_str = $genpost_str . ":" . $_GET["f3_input"];
            }
        }
    }
 
    #$msg = $msg . $configstub;
    #echo "CONNECTING";
    $userstmt = $conn->prepare("SELECT * FROM Users where name=?");
    $userstmt->bind_param("s", $_SERVER['PHP_AUTH_USER']);
    $userstmt->execute();
    $userres = $userstmt->get_result();
    $urow = $userres->fetch_assoc();

    if (empty($urow))
    {
        //echo "ADD USER";
        $newuser="INSERT INTO Users (name) VALUES (?)";
        $newuserstmt = $conn->prepare($newuser);
        $newuserstmt->bind_param("s",  $_SERVER['PHP_AUTH_USER'] );
        $newuserstmt->execute();
    }

    $sql = "Update Project SET RunNumLow=?, RunNumHigh=? " . ", NumEvents=?, GeantVersion=?, RunGeneration=? "
       . " ,SaveGeneration=?, RunGeant=?, SaveGeant=?, RunSmear=?, SaveSmear=? "
       . ", RunReconstruction=?, SaveReconstruction=?, Generator=?, Generator_Config=? " . ", BKG=? " 
       . ", Comments=?, GenMinE=?, GenMaxE=?,GeantSecondaries=?,VersionSet=? "
       . ", ReactionLines=? " . ", RCDBQuery=?, CoherentPeak=?, Tested=0, GenFlux=? "
       . ", eBeamEnergy=?, eBeamCurrent=? "
       . ", ANAVersionSet=?,GenPostProcessing=?,SimVersionSet=?" . " WHERE ID=?";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param("iiiiiiiiiiiissssddisssdsddssss", 
    $runlow, $runhigh, $_GET["numevents"], $_GET["Geantver"], $rungen,
    $savegen, $rungeant, $savegeant, $runsmear, $savesmear, 
    $runrecon, $saverecon, $_GET["generator"], $_GET["generator_config"], $bkg, 
    $_GET["addreq"], $_GET["GenMinE"], $_GET["GenMaxE"], $geant_secondaries, $VerSet, 
    $RL, $rcdb_query, $coherent,$_GET["Genflux"],$eBeamE,$eBeamI,$anaVerSet, $genpost_str,$simVerSet,
    $_GET["prefill"]); 

      //echo $sql;
    //echo "<br>";
    if ($stmt->execute() === TRUE) {
       //echo "New record created successfully";
    } else {

        echo "Execute failed: (" . $stmt->errno . ") " . $stmt->error;
    }

    $spendq="Update Users SET wc=wc-? where name=?";
    //echo $spendq;
    $spendstmt = $conn->prepare($spendq);
    $spendstmt->bind_param("ds", $_GET["spend"], $_SERVER['PHP_AUTH_USER'] );
    $spendstmt->execute();


    $cmdstr='python /group/halld/www/halldweb-rh9/html/gluex_sim/MCDispatcher.py writeconfig -rlim ' . intval($_GET["prefill"]);
    $command = escapeshellcmd($cmdstr);
    #echo $command;
    #echo "<br>";
    $MCconf_output = shell_exec($command);
    #echo "done with shell exec";
    #echo "<br>";
    #echo $output;


    //echo $REQ_ID;
    //echo $msg;
    $msg = $msg . "You have requested " . $_GET["numevents"] . " events to be produced from run number " . $_GET["runnumber"] . $addrange . "\n";
    $msg = $msg . "The configuration, will be checked by our team of skilled technicians to ensure you will receive only the finest artisanal Monte Carlo samples.\n";
    $msg = $msg . "You will be contacted at " . $_GET["useremail"] . " in the event issues are encountered.\n";
    $msg = $msg . "===============================================================================\n";
    $msg = $msg . "You may view your request here: https://halldweb-rh9.jlab.org/gluex_sim/SubmitSim.html?prefill=" . $_GET["prefill"];
    $msg = $msg . " \nWhen completed your output will be found at: " . $fullOutput . "\n";
    $msg = $msg . "===============================================================================\n";
    $msg = $msg . "Some software version information is reproduced below, complete information can be found by following the link above\n";
    $msg = $msg . "Recon Version Set: " . $VerSet . "\n";
    $msg = $msg . "Sim Version Set: " . $simVerSet . "\n";
    $msg = $msg . "halld_recon Version:" . $_GET["halld_recon_ver"] . "\n";
    $msg = $msg . "halld_sim Version:" . $_GET["halld_sim_ver"] . "\n";
    if ( $_GET["anaverSet"] != "")
    {
        $msg = $msg . "Analysis Launch Emulation Version:" . $_GET["anaverSet"] . "\n";
    }
    if ( $_GET["ReactionLines"] != "")
    {
        $msg = $msg . "Will Reconstruct the following reactions:" . "\n";
        $msg = $msg . $_GET["ReactionLines"] . "\n";
    }
    $msg = $msg . "\n\n\n";
    $msg = $msg . "===============================================================================\n";
    $msg = $msg . $MCconf_output;

    $msg = $msg . "===============================================================================\n";
    $msg = $msg . $_GET["addreq"];


    mail("tbritton@jlab.org," . $_GET["useremail"],"MC Update #" . $_GET["prefill"] ,$msg);
    #echo "<br>";
    #echo "Thanks for your submission, your request should have been received.  A copy of your request has been emailed to the given address for your records.";
    #echo "<br>";
    #echo "Jobs may be monitored via the " . "<a href='https://halldweb-rh9.jlab.org/gluex_sim/Dashboard.html'> MCwrapper Dashboard </a>";

    $conn->close();
}

function InsertProject($conn)
{

    if ( $_GET["useremail"] != "")
    {

        $dateNOW = date("m-d-Y");
        $timeNOW = date("h:i:sa");
        $datetimeNOW = date("Ymdhisa");

        $rungen = 0;
        $savegen = 0;

        $rungeant = 0;
        $savegeant = 0;

        $runsmear = 0;
        $savesmear = 0;

        $runrecon = 0;
        $saverecon = 0;

        $geant_secondaries=0;

        $rcdb_query="";

        if( isset($_GET["rcdbq"]))
        {
            $rcdb_query=$_GET["rcdbq"];
            $rcdb_query=str_replace("&&","and",$rcdb_query);
        }

        $VerSet=NULL;

        if(isset($_GET["recon_versionSet"]) && $_GET["recon_versionSet"] != "")
        {
            $VerSet=$_GET["recon_versionSet"];
        }

        $simVerSet=NULL;

        if(isset($_GET["sim_versionSet"]) && $_GET["sim_versionSet"] != "")
        {
            echo $_GET["sim_versionSet"];
            $simVerSet=$_GET["sim_versionSet"];
        }

        $anaVerSet=NULL;

        if( $_GET["anaverSet"] != "" )
        {
            $anaVerSet=$_GET["anaverSet"];
        }

        $coherent=NULL;

       if( isset($_GET["cohPos"]) )
        {
            $coherent=$_GET["cohPos"];
        }

        if ( isset($_GET["GeantSecondaries"]) )
        {
            $geant_secondaries = 1;
        }

        if ( isset($_GET["RunGeneration"]) )
        {
            $rungen = 1;
        }
        if ( isset($_GET["SaveGeneration"]) )
        {
            $savegen = 1;
        }

        if ( isset($_GET["RunGeant"]) )
        {
            $rungeant = 1;
        }
        if ( isset($_GET["SaveGeant"]) )
        {
            $savegeant = 1;
        }

        if ( isset($_GET["RunSmear"] ) )
        {
            $runsmear = 1;
        }
        if ( isset($_GET["SaveSmear"] ) )
        {
            $savesmear = 1;
        }

        if ( isset($_GET["RunRecon"]) )
        {
            $runrecon = 1;
        }
        if ( isset($_GET["SaveRecon"]) )
        {
            $saverecon = 1;
        }

        $eBeamE=NULL;
        if ( isset($_GET["eBeamE"]) )
        {
            $eBeamE = $_GET["eBeamE"];
        }

        $eBeamI=NULL;
        if ( isset($_GET["eBeamI"]) )
        {
            $eBeamI = $_GET["eBeamI"];
        }

        $msg = $_GET["username"] . ", I received your request for Monte Carlo on " . $dateNOW . " at " . $timeNOW . "\n";
        #echo $msg;
        $addrange="";
        $runlow = $_GET["runnumber"];
        $runhigh = $runlow;

        if ( isset($_GET["maxRunNum"]) )
        {
            $addrange=" to " . $_GET["maxRunNum"];
            $runhigh = $_GET["maxRunNum"];
        }

        #check if outputloc begins with /lustre/
        if ( substr($_GET["outputloc"],0,7) == "/lustre/" )
        {
            $fullOutput = $_GET["outputloc"];
        }
        else
        {
            $fullOutput = "/lustre19/expphy/cache/halld/gluex_simulations/REQUESTED_MC/" . $_GET["outputloc"] . "_" . $datetimeNOW . "/";
        }
        #$fullOutput = "/lustre19/expphy/cache/halld/gluex_simulations/REQUESTED_MC/" . $_GET["outputloc"] . "_" . $datetimeNOW . "/";



        $configstub = "";
        #$configstub = $configstub . "DATA_OUTPUT_BASE_DIR=" . $fullOutput . "\n";

        $configstub = $configstub . "NCORES=1\n";

        $generator_to_use = $_GET["generator"];

        if ( $generator_to_use == "file")
        {
            $generator_to_use = "file:/" . $_GET["generator_config"];
        }

        #$configstub = $configstub . "GENERATOR=" . $generator_to_use . "\n";
        #$configstub = $configstub . "GENERATOR_CONFIG=" . $_GET["generator_config"] . "\n";
        #$configstub = $configstub . "GEANT_VERSION=" . $_GET["Geantver"] . "\n";

        #generator post-processing string
        $genpost_str="";
        if ( $_GET["GenPost"] != "None" )
        {
            $genpost_str = $_GET["GenPost"];
            if( $genpost_str == "decay_evtgen")
            {
                #three file strings
                if( $_GET["f1_input"] == "" || $_GET["f1_input"] == "Default" )
                {
                    $genpost_str = $genpost_str . ":Default";
                }
                else
                {
                    $genpost_str = $genpost_str . ":" . $_GET["f1_input"];
                }

                if( $_GET["f2_input"] == "" || $_GET["f2_input"] == "Default" )
                {
                    $genpost_str = $genpost_str . ":Default";
                }
                else
                {
                    $genpost_str = $genpost_str . ":" . $_GET["f2_input"];
                }

                if( $_GET["f3_input"] == "" || $_GET["f3_input"] == "Default" )
                {
                    $genpost_str = $genpost_str . ":Default";
                }
                else
                {
                    $genpost_str = $genpost_str . ":" . $_GET["f3_input"];
                }
            }
        }


        $bkg = $_GET["bkg"];

        $isLoc = strpos((string)$_GET["bkg"], "Random loc:") === 0;
        if ( $isLoc )
        {
            $bkg = "loc:/" . $_GET["randomtag"];
        }

        // an empty rate would store "TagOnly:", which gluex_MC.py reads as BGRATE="" instead of rcdb
        if ( isset($_GET["randomtag"]) && $_GET["randomtag"] != "" && $_GET["bkg"] != "loc" && !$isLoc )
        {
            $bkg = $bkg . ":" . $_GET["randomtag"];
        }

        if ( isset($_GET["NoTag"] ) )
        {
            $bkg = $bkg . "+NoTag";
        }

        $RL = $_GET["ReactionLines"];

        #echo "here <br>";
        #echo $RL . "<br>";
        #echo $_GET["ANAStyle"] . "<br>";
        if ( $_GET["ANAStyle"] == "JanaConfig" )
        {
            $RL = "file:" . $_GET["ReactionLines"];
        }
        #echo $RL . "<br>";
        #$configstub = $configstub . "BKG=" . $bkg . "\n";

        #$msg = $msg . $configstub;
        #echo "CONNECTING";
        $userstmt = $conn->prepare("SELECT * FROM Users where name=?");
        $userstmt->bind_param("s", $_SERVER['PHP_AUTH_USER']);
        $userstmt->execute();
        $userres = $userstmt->get_result();
        $urow = $userres->fetch_assoc();

        if (empty($urow))
        {
            //echo "ADD USER";
            $newuser="INSERT INTO Users (name) VALUES (?)";
            $newuserstmt = $conn->prepare($newuser);
            $newuserstmt->bind_param("s",  $_SERVER['PHP_AUTH_USER'] );
            $newuserstmt->execute();
        }

        $userstmt->execute();
        $user_id_res = $userstmt->get_result();
        $user_id_row = $user_id_res->fetch_assoc();
        $user_id=$user_id_row["ID"];

        $sql = "INSERT INTO Project (Submitter, Email, Exp, Is_Dispatched, RunNumLow, RunNumHigh, "
                                 . " NumEvents, GeantVersion, OutputLocation, Submit_Time, RunGeneration, "
                                 . " SaveGeneration, RunGeant, SaveGeant, RunSmear, SaveSmear, "
                                 . " RunReconstruction, SaveReconstruction, Generator, Generator_Config, Config_Stub, "
                                 . " BKG, Comments, GenMinE, GenMaxE, GeantSecondaries, "
                                 . " VersionSet, UName, UIp, ReactionLines, RCDBQuery, "
                                 . " CoherentPeak, wc, GenFlux, eBeamEnergy, eBeamCurrent, "
                                 . " ANAVersionSet, GenPostProcessing, SimVersionSet, user_id)"
                                 . " VALUES (?, ?, ?, '0', ?, ?, "
                                 . " ?, ?, ?, now(), ?, "
                                 . " ?, ?, ?, ?, ?, "
                                 . " ?, ?, ?, ?, ?, "
                                 . " ?, ?, ?, ?, ?, "
                                 . " ?, ?, ?, ?, ?, "
                                 . " ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        //sssiii
        //iis
        $stmt->bind_param("sssiiiisiiiiiiiisssssddisssssddsddssss", 
                    $_GET["username"], $_GET["useremail"], $_GET["exp"], $runlow, $runhigh, 
                    $_GET["numevents"], $_GET["Geantver"], $fullOutput, $rungen, 
                    $savegen, $rungeant, $savegeant, $runsmear, $savesmear, 
                    $runrecon, $saverecon, $_GET["generator"], $_GET["generator_config"], $configstub, 
                    $bkg, $_GET["addreq"], $_GET["GenMinE"], $_GET["GenMaxE"], $geant_secondaries, 
                    $VerSet, $_SERVER['PHP_AUTH_USER'], GetClientIP(), $RL, $rcdb_query, 
                    $coherent, $_GET["spend"], $_GET["Genflux"], $eBeamE, $eBeamI, 
                    $anaVerSet, $genpost_str, $simVerSet, $user_id);

        //echo $sql;
        //echo "<br>";
        if ($stmt->execute() === TRUE) {
        //if (1){
        echo "New record created successfully <br>";
        echo $anaVerSet;
        } else {

            echo "Execute failed: (" . $stmt->errno . ") " . $stmt->error;
            $msg="Oh no! Something went wrong when inserting this new project!";
            $msg=$msg . "<br>" . "I have emailed tbritton@jlab.org the following error:" . "<br>";
            $msg=$msg . "Execute failed: (" . $stmt->errno . ") " . $stmt->error;
            mail("tbritton@jlab.org," . $_GET["useremail"],"MC Request #" . $row["MAX(ID)"] ,$msg);
            exit();

        }

        $spendq="Update Users SET wc=wc-? where name=?";
//echo $spendq;
        $spendstmt = $conn->prepare($spendq);
        $spendstmt->bind_param("ds", $_GET["spend"], $_SERVER['PHP_AUTH_USER'] );
        $spendstmt->execute();

        $IDquery = "SELECT MAX(ID) FROM Project";
        $idres = $conn->query($IDquery);
        $row = $idres->fetch_assoc();
        //echo $row["MAX(ID)"];


        $cmdstr='python /group/halld/www/halldweb-rh9/html/gluex_sim/MCDispatcher.py writeconfig -rlim ' . $row["MAX(ID)"];
        $command = escapeshellcmd($cmdstr);
        #echo $command;
        #echo "<br>";
        $MCconf_output = shell_exec($command);
        #echo "done with shell exec";
        #echo "<br>";
        #echo $output;


        //echo $REQ_ID;
        //echo $msg;
        $msg = $msg . "You have requested " . $_GET["numevents"] . " events to be produced from run number " . $_GET["runnumber"] . $addrange . "\n";
        $msg = $msg . "The configuration, will be checked by our team of skilled technicians to ensure you will receive only the finest artisanal Monte Carlo samples.\n";
        $msg = $msg . "You will be contacted at " . $_GET["useremail"] . " in the event issues are encountered.\n";
        $msg = $msg . "===============================================================================\n";
        $msg = $msg . "You may view your request here: https://halldweb-rh9.jlab.org/gluex_sim/SubmitSim.html?prefill=" . $row["MAX(ID)"];
        $msg = $msg . " \nWhen completed your output will be found at: " . $fullOutput . "\n";
        $msg = $msg . "===============================================================================\n";
        $msg = $msg . "Some software version information is reproduced below, complete information can be found by following the link above\n";
        $msg = $msg . "Recon Version Set: " . $VerSet . "\n";
        $msg = $msg . "Sim Version Set: " . $simVerSet . "\n";
        $msg = $msg . "halld_recon Version:" . $_GET["halld_recon_ver"] . "\n";
        $msg = $msg . "halld_sim Version:" . $_GET["halld_sim_ver"] . "\n";
        if ( $_GET["anaverSet"] != "")
        {
            $msg = $msg . "Analysis Launch Emulation Version:" . $_GET["anaverSet"] . "\n";
        }
        if ( $_GET["ReactionLines"] != "")
        {
        $msg = $msg . "Will Reconstruct the following reactions:" . "\n";
        $msg = $msg . $_GET["ReactionLines"] . "\n";
        }
        $msg = $msg . "\n\n\n";
        $msg = $msg . "===============================================================================\n";
        $msg = $msg . $MCconf_output;

        $msg = $msg . "===============================================================================\n";
        $msg = $msg . $_GET["addreq"];


        mail("tbritton@jlab.org," . $_GET["useremail"],"MC Request #" . $row["MAX(ID)"] ,$msg);
#echo "<br>";
#echo "Thanks for your submission, your request should have been received.  A copy of your request has been emailed to the given address for your records.";
#echo "<br>";
#echo "Jobs may be monitored via the " . "<a href='https://halldweb-rh9.jlab.org/gluex_sim/Dashboard.html'> MCwrapper Dashboard </a>";

        $conn->close();
        }
}
#echo "343";
#echo "<br>";
#if( str_contains($_GET["useremail"],"@burpcollaborator"))
#{
#    return;

#}

require_once "writerConnection.php";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);
// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
#echo "356";
if( $_GET["mod"] == 0 || $_GET["prefill"] == -1 || $_GET["mod"] == 2)
{
    //echo "here";
    header('Location: http://' . $_SERVER['HTTP_HOST'] . '/gluex_sim/thanks.html', true, 303);
    InsertProject($conn);
}
else
{
    $ownerq="SELECT UName,Dispatched_Time FROM Project where ID=" . intval($_GET["prefill"]);
    $ownerres = $conn->query($ownerq);
    $owner = $ownerres->fetch_assoc();
    //echo $owner["UName"] . $owner["Dispatched_Time"];
    //echo "<br>";
    //echo $_SERVER['PHP_AUTH_USER'];
    if( ( $owner["UName"] ==  $_SERVER['PHP_AUTH_USER'] ||  $_SERVER['PHP_AUTH_USER']=="tbritton") && !$owner["Dispatched_Time"] )
    {

        UpdateProject($conn);

        #header('Location: http://' . $_SERVER['HTTP_HOST'] . '/gluex_sim/thanks_update.html', true, 303);
    }
    else
    {
        #header('Location: http://' . $_SERVER['HTTP_HOST'] . '/gluex_sim/no_update.html', true, 303);
        echo "You are not autorized to update the form as you are not the owner or the project has already been launched";
        $conn->close();
    }
}

?>
