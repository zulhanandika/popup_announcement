<?php
require __DIR__ . '/../../../lib/autoload.php'; // loads HTMLPurifier
require __DIR__ . '/../src/Announcement.php';

// SLiMS defines __() in its full bootstrap (sysconfig.inc.php), not in
// lib/autoload.php. In this bare CLI harness, provide an identity shim so the
// error-path branches (which wrap messages in __()) don't fatal. Production
// always has the real gettext helper.
if (!function_exists('__')) {
    function __($s) { return $s; }
}

$fails = 0;
function check($label, $cond) {
    global $fails;
    if ($cond) { echo "PASS: $label\n"; } else { echo "FAIL: $label\n"; $fails++; }
}

// purify
$dirty = '<p>Hello <strong>world</strong></p><script>alert(1)</script>';
$clean = PopupAnnouncement::purify($dirty);
check('keeps safe markup', strpos($clean, '<strong>world</strong>') !== false);
check('strips script', stripos($clean, '<script') === false);

// validateImage — build a fake small PNG in temp
$tmp = tempnam(sys_get_temp_dir(), 'oa') . '.png';
file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

$okFile = ['name' => 'poster.png', 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)];
$r = PopupAnnouncement::validateImage($okFile);
check('valid png accepted', $r['ok'] === true && $r['ext'] === 'png');

$badExt = ['name' => 'evil.php', 'type' => 'application/x-php', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 10];
check('bad extension rejected', PopupAnnouncement::validateImage($badExt)['ok'] === false);

$tooBig = ['name' => 'big.png', 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 3 * 1024 * 1024];
check('oversize rejected', PopupAnnouncement::validateImage($tooBig)['ok'] === false);

$none = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0];
check('no upload is ok/optional', PopupAnnouncement::validateImage($none)['ok'] === true && PopupAnnouncement::validateImage($none)['ext'] === null);

@unlink($tmp);
echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
