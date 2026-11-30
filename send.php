<?php
/**
 * Coherence Group – obrada kontakt forme ("Zatraži ponudu").
 * Poruke se šalju na adresu iz $TO. Forma se nalazi na index.html, en/index.html i ru/index.html.
 */

declare(strict_types=1);

// ---- Podešavanja ---------------------------------------------------------
$TO        = 'kontakt@coherence.rs';
$FROM      = 'noreply@coherence.rs';   // adresa na domenu sajta (bolja isporuka, manje spama)
$FROM_NAME = 'Coherence Group – sajt';
$MIN_SECONDS_ON_PAGE = 3;               // brže od ovoga = verovatno bot
$MIN_SECONDS_BETWEEN = 60;              // jedna poruka po minuti iz iste sesije
// -------------------------------------------------------------------------

session_start();

$isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch');
$lang   = in_array($_POST['lang'] ?? '', ['sr', 'en', 'ru'], true) ? $_POST['lang'] : 'sr';

function respond(bool $ok, string $code, bool $isAjax, string $lang): void
{
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($ok ? 200 : ($code === 'method' ? 405 : 400));
        echo json_encode(['ok' => $ok, 'error' => $ok ? null : $code]);
        exit;
    }
    // Bez JavaScript-a: vrati posetioca na početnu stranu njegovog jezika.
    $base = $lang === 'sr' ? '/' : '/' . $lang . '/';
    header('Location: ' . $base . '?' . ($ok ? 'poslato=1' : 'greska=' . rawurlencode($code)) . '#kontakt', true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(false, 'method', $isAjax, $lang);
}

// Honeypot: skriveno polje koje ljudi ne vide i ne popunjavaju.
if (trim((string)($_POST['website'] ?? '')) !== '') {
    respond(true, '', $isAjax, $lang); // botu glumimo uspeh
}

// Prebrzo slanje
$ts = (int)($_POST['ts'] ?? 0);
if ($ts > 0 && (time() - (int)floor($ts / 1000)) < $MIN_SECONDS_ON_PAGE) {
    respond(true, '', $isAjax, $lang);
}

// Ograničenje učestalosti
if (isset($_SESSION['cg_last_sent']) && (time() - (int)$_SESSION['cg_last_sent']) < $MIN_SECONDS_BETWEEN) {
    respond(false, 'rate', $isAjax, $lang);
}

$clean = static function (string $v, int $max): string {
    $v = trim(str_replace(["\r", "\0"], '', $v));
    return function_exists('mb_substr') ? mb_substr($v, 0, $max, 'UTF-8') : substr($v, 0, $max * 2);
};

$name    = $clean((string)($_POST['name'] ?? ''), 120);
$email   = $clean((string)($_POST['email'] ?? ''), 160);
$phone   = $clean((string)($_POST['phone'] ?? ''), 40);
$message = $clean((string)($_POST['message'] ?? ''), 5000);

// Zaštita zaglavlja od ubacivanja (header injection)
$name  = str_replace("\n", ' ', $name);
$phone = str_replace("\n", ' ', $phone);

if ($name === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) {
    respond(false, 'invalid', $isAjax, $lang);
}

$langNames = ['sr' => 'srpski', 'en' => 'engleski', 'ru' => 'ruski'];
$subject   = 'Upit sa sajta – ' . $name;
$body      = "Nova poruka sa sajta coherence.rs\n"
           . "----------------------------------------\n"
           . "Ime i prezime: {$name}\n"
           . "Email: {$email}\n"
           . 'Telefon: ' . ($phone !== '' ? $phone : '—') . "\n"
           . 'Jezik sajta: ' . $langNames[$lang] . "\n"
           . 'Vreme: ' . date('d.m.Y. H:i') . "\n"
           . "----------------------------------------\n\n"
           . $message . "\n";

$encodedSubject  = '=?UTF-8?B?' . base64_encode($subject) . '?=';
$encodedFromName = '=?UTF-8?B?' . base64_encode($FROM_NAME) . '?=';

$headers = [
    'From: ' . $encodedFromName . ' <' . $FROM . '>',
    'Reply-To: ' . $email,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
    'X-Mailer: PHP/' . PHP_VERSION,
];

$sent = @mail($TO, $encodedSubject, $body, implode("\r\n", $headers), '-f' . $FROM);

if (!$sent) {
    respond(false, 'send', $isAjax, $lang);
}

$_SESSION['cg_last_sent'] = time();
respond(true, '', $isAjax, $lang);
