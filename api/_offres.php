<?php
// The files of received offers and of the waitlist, shared by api/offre.php and api/attente.php (write), api/compte.php
// (reads, and erases from the waitlist) and api/_purge-offres.php (the daily task). One line of JSON per offer in
// <home>/jobs-private/offres.jsonl (offres-probe.jsonl for the deployment tests), one per sign-up in attente.jsonl.
// A new offer is appended; everything else (erasure by age or on request, a sign-up) rewrites the file into a
// temporary one and renames it over the old, so a failed write never empties the file. Every access holds
// offres.lock: shared to read, exclusive to write. Runs on PHP 7.4+.

const OFFRES_KEEP_DAYS = 30;          // the legal notice promises erasure thirty days after an offer arrives
const ATTENTE = 'attente.jsonl';
const ATTENTE_KEEP_DAYS = 365;        // … and a waitlist sign-up at the latest a year after it arrives
const ATTENTE_MAX_BYTES = 1048576;     // past 1 MB (about eight thousand sign-ups) attente.php refuses new ones, and the private page says so
const OFFRES_MAX_BYTES = 4194304;      // past 4 MB offre.php refuses new offers, and the private page says so

function offres_dir() {
    $dir = dirname(__DIR__, 2) . '/jobs-private';
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    return $dir;
}

// The lock for all the files, or null. $mode is LOCK_SH or LOCK_EX; release with offres_unlock().
function offres_lock($mode) {
    $fh = @fopen(offres_dir() . '/offres.lock', 'c+');   // read-write: a shared lock on a write-only handle fails on NFS
    if (!$fh) { return null; }
    @chmod(offres_dir() . '/offres.lock', 0600);
    if (!flock($fh, $mode)) { fclose($fh); return null; }
    return $fh;
}
function offres_unlock($fh) { if ($fh) { flock($fh, LOCK_UN); fclose($fh); } }

function offres_cutoff($file) {
    $days = $file === ATTENTE ? ATTENTE_KEEP_DAYS : OFFRES_KEEP_DAYS;
    return (new DateTime('now', new DateTimeZone('Europe/Paris')))->modify('-' . $days . ' days')->format('Y-m-d\TH:i:sP');
}

// The kept entries of one file, oldest first: none past its days, even if a purge failed. A line that does not
// parse (a write cut short) holds no usable entry.
function offres_read($file) {
    $r = array(); $cutoff = offres_cutoff($file);
    $fh = @fopen(offres_dir() . '/' . $file, 'r');
    if (!$fh) { return $r; }
    while (($l = fgets($fh)) !== false) {
        $e = json_decode($l, true);
        if (is_array($e) && isset($e['at']) && is_string($e['at']) && $e['at'] >= $cutoff) { $r[] = $e; }
    }
    fclose($fh);
    return $r;
}

// Erase what is past its days, any line that does not parse, and the entries for which $gone($entry) is true (null:
// none); then add $line if given. Call with the exclusive lock held. Rewrites only when something changes; returns
// false if the rewrite failed (the old file is then untouched).
function offres_purge($file, $gone = null, $line = null) {
    $path = offres_dir() . '/' . $file;
    $tmp = $path . '.tmp';
    if (file_exists($tmp)) { @unlink($tmp); }   // left by a rewrite that was killed: it holds a full copy
    $cutoff = offres_cutoff($file);
    $keep = array(); $drop = 0;
    clearstatcache(true, $path);
    if (file_exists($path)) {
        $fh = @fopen($path, 'r');
        if (!$fh) { return false; }
        while (($l = fgets($fh)) !== false) {
            $e = json_decode($l, true);
            $ok = is_array($e) && isset($e['at']) && is_string($e['at']) && $e['at'] >= $cutoff
                && ($gone === null || !$gone($e));
            if ($ok) { $keep[] = rtrim($l, "\r\n"); } else { $drop++; }
        }
        fclose($fh);
    }
    if ($line !== null) { $keep[] = $line; }
    if ($drop === 0 && $line === null) { return true; }
    $data = $keep ? implode("\n", $keep) . "\n" : '';
    if (@file_put_contents($tmp, $data) !== strlen($data)) { @unlink($tmp); return false; }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    return true;
}

// For offres_purge(): the entries whose address is $email, in any case.
function offres_of($email) {
    return function ($e) use ($email) { return isset($e['email']) && is_string($e['email']) && strcasecmp($e['email'], $email) === 0; };
}
