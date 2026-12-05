<?php
// ---------------------------------------------------------------------------
// The one public API endpoint: POST /api/members — create a member account
// from an email, a password and a domain.
//
// Authenticated by a key in a header, not by a session, because the caller is a
// script somewhere else. The key lives in settings and is shown (and rotatable)
// at Superadmin -> Member intake.
//
// It creates the ACCOUNT only. Building the listing costs an AI call and a
// fetch of somebody else's website, so it stays a button a person presses on
// the intake page after looking at what arrived.
// ---------------------------------------------------------------------------

header('Content-Type: application/json; charset=UTF-8');

/** Every exit from here is JSON. A caller that is a script deserves no HTML. */
function api_fail(int $code, string $message, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $message] + $extra, JSON_UNESCAPED_SLASHES);
    exit;
}

$apiWhat = strtolower(trim((string)($segments[1] ?? '')));

// Every call to something that is not here is recorded, with the path and
// the method, and shown on Superadmin -> Diagnostics. Toutify reports a
// failed import as a network error, which says nothing about WHAT it asked
// for; this turns the next attempt into an answer.
if (!in_array($apiWhat, ['members', 'websites'], true)) {
    api_note_unknown($apiWhat, $_SERVER['REQUEST_METHOD'] ?? '?');
    api_fail(404, 'Unknown endpoint. This site serves POST /api/members and POST /api/websites.',
             ['asked_for' => '/api/' . $apiWhat]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_fail(405, 'POST only.');
if (!intake_ready()) api_fail(503, 'Member intake is not installed on this site yet — run database/upgrade-all.sql.');

/** Keep the last few unknown API paths, so a failed import can be diagnosed. */
function api_note_unknown(string $what, string $method): void
{
    try {
        $log = json_decode(setting('api_unknown_log'), true);
        if (!is_array($log)) $log = [];
        array_unshift($log, ['path' => '/api/' . $what, 'method' => $method, 'at' => time()]);
        setting_save('api_unknown_log', json_encode(array_slice($log, 0, 10)));
    } catch (Throwable $e) {
        // A diagnostic that breaks the response it is diagnosing is worse
        // than no diagnostic.
    }
}

// Header first, then a form field, because some hosts strip unknown headers
// from CGI and the caller has no way to tell that is what happened.
$given = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
if ($given === '' && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
    $given = trim(preg_replace('/^Bearer\s+/i', '', (string)$_SERVER['HTTP_AUTHORIZATION']));
}

// Read a JSON body if that is what was sent, so both content types work.
$body = [];
if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false) {
    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body)) api_fail(400, 'Body is not valid JSON.');
} else {
    $body = $_POST;
}
if ($given === '') $given = (string)($body['api_key'] ?? '');

// hash_equals, not ===: string comparison stops at the first wrong byte, and
// the time that takes is enough to guess a key one byte at a time.
if ($given === '' || !hash_equals(intake_api_key(), $given)) api_fail(401, 'Bad or missing API key.');

// ---------------------------------------------------------------------------
// POST /api/websites — one or many of Toutify's websites, applied here.
//
// The same shape Toutify sends on website.joined / website.updated, so one
// description covers the webhook and this. Each website says whose it is,
// by sub or by email; without that there is no account to hang it on.
// ---------------------------------------------------------------------------
if ($apiWhat === 'websites') {
    $list = $body['websites'] ?? ($body['website'] ?? null);
    if (is_array($list) && isset($list['id'])) $list = [$list];      // one, not a list
    if (!is_array($list) || !$list) {
        api_fail(422, 'Send websites: [ ... ], or website: { ... }. Each needs an id and a url.');
    }

    $results = ['applied' => 0, 'skipped' => 0, 'rows' => []];
    foreach ($list as $w) {
        if (!is_array($w)) { $results['skipped']++; continue; }
        $wid = trim((string)($w['id'] ?? ''));

        // Whose is it? The website's own owner fields first, then a member
        // object alongside it, which is how the webhook carries it.
        $m = is_array($body['member'] ?? null) ? $body['member'] : [];
        $claims = [
            'sub'   => trim((string)($w['owner'] ?? $w['owner_sub'] ?? $m['sub'] ?? '')),
            'email' => trim((string)($w['email'] ?? $w['owner_email'] ?? $m['email'] ?? '')),
        ];
        if (!empty($m['name']))          $claims['name'] = $m['name'];
        if (!empty($m['business_name'])) $claims['business_name'] = $m['business_name'];

        $user = $claims['sub'] !== '' ? toutify_member_for($claims) : null;
        if (!$user && $claims['email'] !== '') {
            $user = row('SELECT * FROM users WHERE LOWER(TRIM(email)) = ?', [strtolower($claims['email'])]);
        }
        if (!$user) {
            $results['skipped']++;
            $results['rows'][] = ['id' => $wid, 'ok' => false,
                                  'error' => 'no member matched — send owner (sub) or email'];
            continue;
        }

        try {
            toutify_apply_website($user, $w);
            $results['applied']++;
            $results['rows'][] = ['id' => $wid, 'ok' => true];
        } catch (Throwable $e) {
            error_log('MonsterList: /api/websites failed for ' . $wid . ' — ' . $e->getMessage());
            $results['skipped']++;
            $results['rows'][] = ['id' => $wid, 'ok' => false, 'error' => 'could not be applied'];
        }
    }

    http_response_code(200);
    echo json_encode(['ok' => true] + $results, JSON_UNESCAPED_SLASHES);
    exit;
}

$email    = (string)($body['email'] ?? '');
$password = (string)($body['password'] ?? '');
$domain   = (string)($body['domain'] ?? $body['website'] ?? '');
if ($email === '' || $domain === '') api_fail(422, 'email and domain are both required. password is optional — leave it out and one is generated.');

[$user, $errors] = intake_create_member($email, $password, $domain);
if (!$user) api_fail(422, implode(' ', $errors), ['errors' => $errors]);

http_response_code(201);
echo json_encode([
    'ok'       => true,
    'id'       => (int)$user['id'],
    'email'    => $user['email'],
    'domain'   => $user['website'],
    // Returned once, here, and never stored in readable form. If this is lost
    // the member resets it like anybody else.
    'password' => $user['plain_password'],
    'login'    => site_url('/login'),
    'note'     => 'Account created. Its listing is built from Superadmin → Member intake.',
], JSON_UNESCAPED_SLASHES);
exit;
