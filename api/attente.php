<?php
// The waitlist of the closed page (index.html, js/liste.js): one address, whether the person looks for a place or
// hires, and their département if they gave it, kept as one JSON line in <home>/jobs-private/attente.jsonl (see
// _offres.php). They get one email on opening day (those who hire, one more shortly before), then the list is erased; a sign-up is erased a year after it
// arrives in any case, here, on the private page (api/compte.php, where one address can also be erased on request)
// and by the daily task. No IP address, user agent or cookie is read or kept, and no email leaves from here.
// Signing up again replaces the earlier line. The answer never says whether an address was already there.
// Answers JSON: 201 {ok} or 4xx/5xx {ok:false, error, field?}; to a form sent without js/liste.js, one plain sentence.
// Known limit, accepted with keeping no IP: a script can spend the day's cap; the page then gives contact@nokime.fr.
// Runs on PHP 7.4+.
ini_set('display_errors', '0');   // never print a warning (it would show server paths)
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
require_once __DIR__ . '/_offres.php';

const MAX_PER_DAY = 200;           // sign-ups per day for the whole site

function answer($code, $body) {
    http_response_code($code);
    $page = strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html') !== false;   // a page load, not the script's fetch
    header('Content-Type: ' . ($page ? 'text/html' : 'application/json') . '; charset=utf-8');
    if (!$page) { echo json_encode($body); exit; }
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Nokime Jobs</title></head>'
        . '<body style="font:18px/1.5 system-ui,sans-serif;margin:0;padding:48px 24px;text-align:center"><p>'
        . ($body['ok'] ? 'Vous êtes sur la liste d’attente. On vous écrit le jour de l’ouverture.' : 'Ça n’a pas marché. Réessayez, ou écrivez-nous à contact@nokime.fr.')
        . '</p><p><a href="/">Revenir à la page d’accueil</a></p></body></html>';
    exit;
}
function fail($code, $error, $field = null) { answer($code, array('ok' => false, 'error' => $error) + ($field === null ? array() : array('field' => $field))); }
function text($name) { $v = $_POST[$name] ?? ''; if (!is_string($v)) { fail(400, 'invalid', $name); } return trim($v); }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { fail(405, 'method'); }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';   // no form on another site can post here; a request without Origin (a script) meets the caps
if ($origin !== '' && $origin !== 'https://jobs.nokime.fr') { fail(403, 'origin'); }

$who = text('who');
if ($who !== 'cherche' && $who !== 'recrute') { fail(400, $who === '' ? 'missing' : 'invalid', 'who'); }
$email = text('email');
if ($email === '') { fail(400, 'missing', 'email'); }
if (strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strpbrk($email, '",;<> ') !== false) { fail(400, 'invalid', 'email'); }   // a plain address: no quoted part, no list
$dept = strtoupper(text('dept'));
if ($dept !== '' && !preg_match('/^(0[1-9]|[1-8]\d|9[0-5]|2[AB]|97[1-6])$/D', $dept)) { fail(400, 'invalid', 'dept'); }   // as api/offre.php
// The hidden « Site web » field, which only a robot fills. Refused aloud: if a browser filled it by itself, the person
// reads that it did not work and where to write, instead of believing they are on the list.
if (text('website') !== '') { fail(400, 'invalid', 'website'); }

$now = new DateTime('now', new DateTimeZone('Europe/Paris'));
$entry = array('at' => $now->format('Y-m-d\TH:i:sP'), 'who' => $who, 'email' => $email) + ($dept === '' ? array() : array('dept' => $dept));
$line = json_encode($entry, JSON_UNESCAPED_SLASHES);

$lock = offres_lock(LOCK_EX);
if (!$lock || $line === false) { fail(500, 'storage'); }
$today = 0;
foreach (offres_read(ATTENTE) as $e) { if (substr($e['at'], 0, 10) === $now->format('Y-m-d')) { $today++; } }
clearstatcache();
if ($today >= MAX_PER_DAY) { $r = array(429, 'too_many'); }
elseif ((int) @filesize(offres_dir() . '/' . ATTENTE) > ATTENTE_MAX_BYTES) { $r = array(503, 'full'); }
else { $r = offres_purge(ATTENTE, offres_of($email), $line) ? null : array(500, 'storage'); }
offres_unlock($lock);
if ($r) { fail($r[0], $r[1]); }
answer(201, array('ok' => true));
