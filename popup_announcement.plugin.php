<?php
/**
 * Plugin Name: Popup Pengumuman OPAC
 * Plugin URI: -
 * Description: Menampilkan popup pengumuman berjadwal di OPAC (sekali per sesi browser).
 * Version: 1.0.0
 * Author: Zulhan Andika
 * Author URI: -
 */

use SLiMS\Plugins;

// Plugin-owned helper class (not in SLiMS autoload namespace).
require_once __DIR__ . '/src/Announcement.php';

$plugin = Plugins::getInstance();

// Admin panel under the System module.
$plugin->registerMenu('system', __('Pengumuman OPAC'), __DIR__ . '/pages/index.php');

// Inject the popup on every OPAC page.
//
// We deliberately do NOT write to `$opac->js`: some third-party plugins (e.g.
// slims-tawk.to) *assign* `$opac->js = ...` (overwrite, not append) in the same
// CONTENT_BEFORE_LOAD hook and run after us, discarding our script. SLiMS' hook
// ordering (Plugins::execute sorts closures) is not reliable enough to force our
// hook to run last. Instead we open an output buffer here and inject the overlay
// right before </body> when the page is flushed — immune to $opac->js conflicts
// and independent of the active theme. Only HTML responses are touched.
$plugin->register(Plugins::CONTENT_BEFORE_LOAD, function ($opac) {
    $script = PopupAnnouncement::renderCached();
    if ($script === '') {
        return;
    }
    ob_start(function ($html) use ($script) {
        $pos = stripos($html, '</body>');
        if ($pos === false) {
            return $html; // not an HTML document (JSON/XML/etc.) — leave untouched
        }
        return substr($html, 0, $pos) . $script . substr($html, $pos);
    });
});
