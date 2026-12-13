<?php
/**
 * Put the GA4 service-account key into wp-config.php on the server, as
 *
 *   define( 'INFINITY_GA_SERVICE_ACCOUNT', '<base64 of the key JSON>' );
 *
 * so the Analytics overview can show all four sites
 * (inc/analytics-network.php). Run by .github/workflows/wpengine-ga-key.yml,
 * which pipes this file over SSH into `php` in the install's directory,
 * prefixed with one line that sets $infinity_ga_key. Nothing here takes
 * the key as an argument, so it never shows in a process list, and
 * nothing prints it.
 *
 * Safe to run again: an identical line is left alone, a different one is
 * replaced. The new wp-config.php is written beside the old one, checked
 * with `php -l`, swapped in atomically, then WordPress is asked whether
 * it boots and sees the key; if not, the original is put back. No backup
 * file is left in the web root (it would hold the database password).
 *
 * Exit codes: 0 set or already set, 1 refused (nothing changed),
 * 2 written but WordPress failed to boot, so the original was restored.
 */

if (!isset($infinity_ga_key) || !preg_match('#^[A-Za-z0-9+/]+={0,2}$#', $infinity_ga_key)) {
    fwrite(STDERR, "No usable key was passed in (expected base64).\n");
    exit(1);
}
$json = json_decode((string) base64_decode($infinity_ga_key, true), true);
if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
    fwrite(STDERR, "The key does not decode to a service-account JSON with client_email and private_key.\n");
    exit(1);
}

$file = getcwd() . '/wp-config.php';
if (!is_file($file) || !is_writable($file)) {
    fwrite(STDERR, "wp-config.php is missing or not writable in " . basename(getcwd()) . ".\n");
    exit(1);
}
$orig = file_get_contents($file);
$line = "define( 'INFINITY_GA_SERVICE_ACCOUNT', '" . $infinity_ga_key . "' ); // GA4 key for the Infinity theme's Analytics (set by GitHub Actions)";

if (false !== strpos($orig, $line)) {
    echo "wp-config.php already has this key; nothing to do.\n";
    exit(0);
}

// Drop any earlier definition, then insert above the "stop editing"
// comment, or failing that, above the line that loads WordPress.
$lines = preg_split('/(?<=\n)/', $orig);
$kept  = array();
$had   = false;
$skip_blank = false;
foreach ($lines as $l) {
    if (preg_match('/^\s*define\s*\(\s*[\'"]INFINITY_GA_SERVICE_ACCOUNT[\'"]/', $l)) {
        $had        = true;
        $skip_blank = true; // and the blank line this script added after it
        continue;
    }
    if ($skip_blank && '' === trim($l)) {
        $skip_blank = false;
        continue;
    }
    $skip_blank = false;
    $kept[]     = $l;
}
$body  = implode('', $kept);
$nl    = false !== strpos($orig, "\r\n") ? "\r\n" : "\n";
$at    = false;
foreach (array('/^.*That\'s all, stop editing.*$/mi', '/^.*require_once.*wp-settings\.php.*$/mi') as $anchor) {
    if (preg_match($anchor, $body, $m, PREG_OFFSET_CAPTURE)) {
        $at = $m[0][1];
        break;
    }
}
if (false === $at) {
    fwrite(STDERR, "Could not find where to add the line (no \"That's all, stop editing\" comment or wp-settings.php require). Nothing changed.\n");
    exit(1);
}
$new = substr($body, 0, $at) . $line . $nl . $nl . substr($body, $at);

// Write beside the original, check it parses, swap it in
$tmp = dirname($file) . '/.wp-config-infinity-' . bin2hex(random_bytes(6)) . '.php';
if (false === file_put_contents($tmp, $new)) {
    fwrite(STDERR, "Could not write the new wp-config.php. Nothing changed.\n");
    exit(1);
}
@chmod($tmp, fileperms($file) & 0777);
exec('php -l ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
if (0 !== $code) {
    @unlink($tmp);
    fwrite(STDERR, "The edited wp-config.php did not parse. Nothing changed.\n");
    exit(1);
}
if (!rename($tmp, $file)) {
    @unlink($tmp);
    fwrite(STDERR, "Could not replace wp-config.php. Nothing changed.\n");
    exit(1);
}

// Does WordPress still boot, and does it see the key?
$check = 'echo defined("INFINITY_GA_SERVICE_ACCOUNT") ? "key-defined" : "key-missing";';
exec('wp eval ' . escapeshellarg($check) . ' --skip-plugins --skip-themes 2>/dev/null', $res, $code);
if (0 !== $code || 'key-defined' !== trim((string) end($res))) {
    file_put_contents($file, $orig);
    fwrite(STDERR, "WordPress did not boot cleanly with the new line, so the original wp-config.php was put back.\n");
    exit(2);
}
echo $had ? "Replaced the earlier INFINITY_GA_SERVICE_ACCOUNT line in wp-config.php.\n" : "Added INFINITY_GA_SERVICE_ACCOUNT to wp-config.php.\n";
exit(0);
