<?php
require __DIR__ . '/../src/Announcement.php';

$fails = 0;
function check($label, $cond) {
    global $fails;
    if ($cond) { echo "PASS: $label\n"; }
    else { echo "FAIL: $label\n"; $fails++; }
}

// sessionToken changes with content, stable when unchanged
$a = [['id' => 1, 'last_update' => '2026-07-09 10:00:00']];
$b = [['id' => 1, 'last_update' => '2026-07-09 11:00:00']];
check('token stable', PopupAnnouncement::sessionToken($a) === PopupAnnouncement::sessionToken($a));
check('token changes on last_update', PopupAnnouncement::sessionToken($a) !== PopupAnnouncement::sessionToken($b));
check('token changes on new item', PopupAnnouncement::sessionToken($a) !== PopupAnnouncement::sessionToken(array_merge($a, [['id' => 2, 'last_update' => '2026-07-09 10:00:00']])));
check('empty token is stable string', PopupAnnouncement::sessionToken([]) === PopupAnnouncement::sessionToken([]));

// isInForce
$today = '2026-07-09';
check('active + open range', PopupAnnouncement::isInForce(['is_active' => 1, 'start_date' => null, 'end_date' => null], $today) === true);
check('inactive never in force', PopupAnnouncement::isInForce(['is_active' => 0, 'start_date' => null, 'end_date' => null], $today) === false);
check('before start', PopupAnnouncement::isInForce(['is_active' => 1, 'start_date' => '2026-07-10', 'end_date' => null], $today) === false);
check('after end', PopupAnnouncement::isInForce(['is_active' => 1, 'start_date' => null, 'end_date' => '2026-07-08'], $today) === false);
check('within range inclusive start', PopupAnnouncement::isInForce(['is_active' => 1, 'start_date' => '2026-07-09', 'end_date' => '2026-07-09'], $today) === true);
check('empty-string bounds treated as open', PopupAnnouncement::isInForce(['is_active' => 1, 'start_date' => '', 'end_date' => ''], $today) === true);

echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
