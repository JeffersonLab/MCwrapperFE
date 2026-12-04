<?php
// The MC.config a project's OSG jobs run with, rebuilt from its Project row the way MCDispatcher.py's DispatchToOSG
// does it (examples/OSGShell.config stub + WritePayloadConfig), without that function's copies and DB updates.
const MC_RUNNER = "mcwrap";
const MC_OSG_STUB = "/scigroup/mcwrapper/gluex_MCwrapper/examples/OSGShell.config";
// used when the web host cannot read MC_OSG_STUB
const MC_OSG_STUB_FALLBACK = "BATCH_SYSTEM=OSG\n\nNCORES=1         \nTRACK= simulation\nDISK=5GB           \nRAM=4GB            \nTIMELIMIT=24h     \nOS=centos7       \n";

// Python's str(): None for NULL
function mc_str($v)
{
    return $v === null ? "None" : (string)$v;
}

function mcConfigText($conn, $projID)
{
    $stmt = $conn->prepare("SELECT * FROM Project WHERE ID = ?");
    $stmt->bind_param("i", $projID);
    $stmt->execute();
    $o = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$o) return null;

    $stub = is_readable(MC_OSG_STUB) ? file_get_contents(MC_OSG_STUB) : false;
    $c = $stub === false ? MC_OSG_STUB_FALLBACK : $stub;
    $cfgDir = "/osgpool/halld/" . MC_RUNNER . "/REQUESTEDMC_CONFIGS/";
    $verDir = "/group/halld/www/halldweb/html/halld_versions/";
    $id = intval($o["ID"]);

    $c .= "PROJECT=" . mc_str($o["Exp"]) . "\n";
    if ($o["Exp"] === "CPP") {
        $c .= "VARIATION=mc_cpp\nFLUX_TO_GEN=cobrems\n";
    } elseif ($o["Exp"] === "JEF") {
        $c .= "VARIATION=mc_JEF\nFLUX_TO_GEN=cobrems\neBEAM_ENERGY=11.6\neBEAM_CURRENT=0.35\nRADIATOR_THICKNESS=50.e-06\nCOHERENT_PEAK=8.6\n";
    }
    $low = intval($o["RunNumLow"]);
    if ($low >= 30000 && $low <= 39999 && in_array($o["VersionSet"], array("recon-2017_01-ver05.xml", "version_7.2.0.xml"), true)) {
        $c .= "VARIATION=mc_2017_01_ver05\nRECON_VERSION=mc_2017_01_ver05\nANA_VERSION=mc_2017_01_ver05\n";
    }

    $loc = explode("/", (string)$o["OutputLocation"]);
    $c .= "WORKFLOW_NAME=" . (count($loc) >= 2 ? $loc[count($loc) - 2] : "") . "\n";
    $c .= "CALIBTIME=" . ($o["Submit_Time"] ? date("Y-m-d-H-i-s", strtotime($o["Submit_Time"])) : "") . "\n";
    $c .= (string)$o["Config_Stub"] . "\n";
    $c .= "GEN_MIN_ENERGY=" . substr(mc_str($o["GenMinE"]), 0, 5) . "\n";
    $c .= "GEN_MAX_ENERGY=" . substr(mc_str($o["GenMaxE"]), 0, 5) . "\n";
    if ($o["GenFlux"] === "cobrems") $c .= "FLUX_TO_GEN=cobrems\n";
    $c .= "COHERENT_PEAK=" . ($o["CoherentPeak"] !== null ? $o["CoherentPeak"] : "rcdb") . "\n";

    if ($o["Generator"] === "file:") {
        $c .= "GENERATOR=file:/" . mc_str($o["Generator_Config"]) . "\n";
    } else {
        $c .= "GENERATOR=" . mc_str($o["Generator"]) . "\n";
        $c .= "GENERATOR_CONFIG=" . mc_str($o["Generator_Config"]) . "\n";
    }

    if ($o["GenPostProcessing"] !== null && $o["GenPostProcessing"] !== "") {
        // the dispatcher copies each non-Default file to REQUESTEDMC_CONFIGS/<ID>_genpost_<i>.config
        $parts = explode(":", $o["GenPostProcessing"]);
        $post = $parts[0];
        for ($i = 1; $i < count($parts); $i++) {
            $post .= trim($parts[$i]) !== "Default" ? ":" . $cfgDir . $id . "_genpost_" . $i . ".config" : ":Default";
        }
        $c .= "GENERATOR_POSTPROCESS=" . $post . "\n";
    }

    $c .= "GEANT_VERSION=" . mc_str($o["GeantVersion"]) . "\n";
    $c .= "NOSECONDARIES=" . abs(intval($o["GeantSecondaries"]) - 1) . "\n";
    $c .= "BKG=" . mc_str($o["BKG"]) . "\n";
    $c .= "DATA_OUTPUT_BASE_DIR=/osgpool/halld/" . MC_RUNNER . "/REQUESTEDMC_OUTPUT/" . implode("/", array_slice($loc, 7, -1)) . "\n";

    $query = "";
    if ($o["RunNumLow"] != $o["RunNumHigh"]) {
        $query = "@is_production and @status_approved";
        if (strpos((string)$o["VersionSet"], "recon-2018") !== false) $query = "@is_2018production and @status_approved";
        if (strpos((string)$o["VersionSet"], "recon-2019") !== false) $query = "@is_dirc_production and @status_approved";
        if ((string)$o["RCDBQuery"] !== "") $query = $o["RCDBQuery"];
    }
    if ($query !== "") $c .= "RCDB_QUERY=" . $query . "\n";

    if ($o["eBeamEnergy"] !== null) $c .= "eBEAM_ENERGY=" . $o["eBeamEnergy"] . "\n";
    if ($o["eBeamCurrent"] !== null) $c .= "eBEAM_CURRENT=" . $o["eBeamCurrent"] . "\n";
    if ((string)$o["ReactionLines"] !== "") $c .= "CUSTOM_PLUGINS=file:" . $cfgDir . $id . "_jana.config\n";

    $c .= "ENVIRONMENT_FILE=" . $verDir . mc_str($o["VersionSet"]) . "\n";
    if ($o["ANAVersionSet"] !== null && $o["ANAVersionSet"] !== "None") $c .= "ANA_ENVIRONMENT_FILE=" . $verDir . $o["ANAVersionSet"] . "\n";
    if ($o["SimVersionSet"] !== null && $o["SimVersionSet"] !== "None") $c .= "SIM_ENVIRONMENT_FILE=" . $verDir . $o["SimVersionSet"] . "\n";
    $c .= "GENERATOR_OS=db\nPOSTGEN_OS=db\nSIMULATION_OS=db\nMCSMEAR_OS=db\nRECON_OS=db\nANA_OS=db\n";
    return $c;
}
