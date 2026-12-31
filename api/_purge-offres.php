<?php
// The daily task (OVH scheduled task on this hosting): erases received offers past thirty days and waitlist
// sign-ups past a year, even on days when nothing arrives, as the legal notice promises. Command line only;
// .htaccess also answers 404 to /api/_*.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/_offres.php';
$lock = offres_lock(LOCK_EX);
if (!$lock) { fwrite(STDERR, "offres: lock failed\n"); exit(1); }
$ok = true;   // one file that fails does not keep the others from being purged
foreach (array('offres.jsonl', 'offres-probe.jsonl', ATTENTE) as $file) { $ok = offres_purge($file) && $ok; }
offres_unlock($lock);
if (!$ok) { fwrite(STDERR, "offres: purge failed, a file that failed is left as it was\n"); exit(1); }
echo 'offres: purge ok ' . date('c') . "\n";   // one line in the task's log, so a run is visible
