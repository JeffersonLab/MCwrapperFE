<?php
// Who may queue / fetch failed-log requests: any authenticated user. AI analysis: foremen only (Users.Foreman=1).
// html/REQUESTEDMC_LOGS (= /group/halld/www/halldweb-rh9/html/REQUESTEDMC_LOGS), found relative to this file so the
// web host's mount name (/group vs /u/group) does not matter
$LOGS_DIR = dirname(__DIR__, 2) . "/REQUESTEDMC_LOGS";

function logs_user()
{
    // rh9 auth sets REMOTE_USER (possibly user@REALM) rather than PHP_AUTH_USER
    foreach (array('PHP_AUTH_USER', 'REMOTE_USER', 'REDIRECT_REMOTE_USER') as $k) {
        if (!empty($_SERVER[$k])) return preg_replace('/@.*$/', '', (string)$_SERVER[$k]);
    }
    return "";
}

// the authenticated user if allowed, else null
function logs_authorized_user($conn)
{
    $user = logs_user();
    return $user === "" ? null : $user;
}

function logs_is_foreman($conn, $user)
{
    $stmt = $conn->prepare("SELECT 1 FROM Users WHERE name = ? AND Foreman = 1");
    $stmt->bind_param("s", $user);
    $stmt->execute();
    $stmt->store_result();
    $ok = $stmt->num_rows > 0;
    $stmt->close();
    return $ok;
}
