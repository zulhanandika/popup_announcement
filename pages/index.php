<?php
defined('INDEX_AUTH') or die('Direct access is not allowed!');

require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require SIMBIO . 'simbio_GUI/table/simbio_table.inc.php';
require SIMBIO . 'simbio_GUI/form_maker/simbio_form_table_AJAX.inc.php';
require_once dirname(__DIR__) . '/src/Announcement.php';

// Privilege: mirror the module the menu lives in (system).
$can_read  = utility::havePrivilege('system', 'r');
$can_write = utility::havePrivilege('system', 'w');
if (!$can_read) {
    die('<div class="errorBox">' . __('You don\'t have enough privileges to access this area') . '</div>');
}

if (!function_exists('pluginUrl')) {
    function pluginUrl(array $data = []): string
    {
        return \SLiMS\Url::getSelf(function ($self) use ($data) {
            return $self . '?' . http_build_query(array_merge($_GET, $data));
        });
    }
}

$action = $_GET['action'] ?? 'list';

if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$can_write) { die('<div class="errorBox">' . __('You don\'t have enough privileges') . '</div>'); }

    $id = (int) ($_POST['id'] ?? 0);

    // The editor HTML is base64-encoded on the client (prefix "b64:") so SLiMS'
    // global input sanitizer (admin/default/session.inc.php runs cleanUp with
    // strip_tag=true) does not strip the tags before we get here. Decode it back
    // to HTML; purify() re-sanitizes it safely in save().
    $rawContent = $_POST['content'] ?? '';
    $content = (strncmp($rawContent, 'b64:', 4) === 0)
        ? (base64_decode(substr($rawContent, 4), true) ?: '')
        : $rawContent;

    $data = [
        'id'         => $id,
        'title'      => $_POST['title'] ?? '',
        'content'    => $content,
        'start_date' => $_POST['start_date'] ?? '',
        'end_date'   => $_POST['end_date'] ?? '',
        'is_active'  => isset($_POST['is_active']) ? 1 : 0,
        'priority'   => (int) ($_POST['priority'] ?? 0),
    ];

    // Optional banner image.
    $file = $_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE];
    $check = PopupAnnouncement::validateImage($file);
    if (!$check['ok']) {
        // Marker consumed by the form's fetch handler (see the form <script>).
        echo '__OA_ERR__' . $check['error'];
        exit;
    }
    if ($check['ext'] !== null) {
        $newName = 'oa_' . uniqid() . '.' . $check['ext'];
        if (move_uploaded_file($file['tmp_name'], PopupAnnouncement::uploadDir() . $newName)) {
            // Remove previous image if replacing.
            if ($id > 0) {
                $old = PopupAnnouncement::find($id);
                if ($old && !empty($old['image'])) { @unlink(PopupAnnouncement::uploadDir() . basename($old['image'])); }
            }
            $data['image'] = $newName;
        }
    }

    PopupAnnouncement::save($data);
    PopupAnnouncement::flushCache();
    echo '__OA_OK__';
    exit;
}

if ($action === 'delete') {
    if (!$can_write) { die('<div class="errorBox">' . __('You don\'t have enough privileges') . '</div>'); }
    $id = (int) ($_GET['ann'] ?? 0);
    if ($id > 0) {
        PopupAnnouncement::delete($id);
        PopupAnnouncement::flushCache();
    }
    echo '__OA_OK__';
    exit;
}

if ($action === 'savesettings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$can_write) { echo '__OA_ERR__' . __('You don\'t have enough privileges'); exit; }
    PopupAnnouncement::saveSettings(['bg_color' => $_POST['bg_color'] ?? '']);
    echo '__OA_OK__';
    exit;
}

if ($action === 'settings') {
    if (!$can_write) { die('<div class="errorBox">' . __('You don\'t have enough privileges') . '</div>'); }
    $settings = PopupAnnouncement::getSettings();
    $bg = $settings['bg_color'];
    ?>
    <div class="menuBox">
        <div class="menuBoxInner biblioIcon">
            <div class="per_title"><h2><?= __('Pengaturan Pop up') ?></h2></div>
        </div>
    </div>
    <form id="oaSettingsForm" method="post" action="<?= pluginUrl(['action' => 'savesettings']) ?>" class="p-3">
        <label class="font-weight-bold d-block"><?= __('Warna Latar Pop up') ?></label>
        <div class="d-flex align-items-center" style="gap:10px;">
            <input type="color" id="oaBgColor" name="bg_color" value="<?= htmlspecialchars($bg) ?>"
                   style="width:52px;height:38px;padding:2px;border:1px solid #ccc;border-radius:4px;cursor:pointer;"/>
            <input type="text" id="oaBgHex" class="form-control" style="max-width:140px;"
                   value="<?= htmlspecialchars($bg) ?>" pattern="#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})"/>
            <span class="text-muted"><?= __('Warna latar belakang kotak pop up di OPAC') ?></span>
        </div>
        <div class="mt-3">
            <button type="submit" class="btn btn-primary"><?= __('Simpan') ?></button>
            <a href="<?= pluginUrl(['action' => 'list']) ?>" class="btn btn-default"><?= __('Kembali') ?></a>
        </div>
    </form>
    <script>
    (function(){
      var picker = document.querySelector('#oaBgColor');
      var hex    = document.querySelector('#oaBgHex');
      // keep the color picker and hex text field in sync
      picker.addEventListener('input', function(){ hex.value = picker.value; });
      hex.addEventListener('input', function(){ if (/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(hex.value)) picker.value = hex.value; });

      var settingsUrl = <?= json_encode(pluginUrl(['action' => 'settings'])) ?>;
      var okMsg  = <?= json_encode(__('Pengaturan tersimpan')) ?>;
      var errMsg = <?= json_encode(__('Gagal menyimpan pengaturan')) ?>;
      function notify(t, m){ if (window.toastr && typeof toastr[t] === 'function') toastr[t](m); }

      document.querySelector('#oaSettingsForm').addEventListener('submit', function(e){
        e.preventDefault();
        fetch(this.getAttribute('action'), { method: 'POST', body: new FormData(this), credentials: 'same-origin' })
          .then(function(r){ return r.text(); })
          .then(function(body){
            if ((body || '').indexOf('__OA_ERR__') !== -1) { notify('error', errMsg); return; }
            notify('success', okMsg);
            var $c = (window.jQuery ? jQuery('#mainContent, #pageContent') : null);
            if ($c && $c.length && typeof $c.simbioAJAX === 'function') $c.simbioAJAX(settingsUrl, { method: 'get' });
          })
          .catch(function(){ notify('error', errMsg); });
      });
    })();
    </script>
    <?php
}

if ($action === 'form') {
    if (!$can_write) { die('<div class="errorBox">' . __('You don\'t have enough privileges') . '</div>'); }
    $id  = (int) ($_GET['ann'] ?? 0);
    $rec = $id > 0 ? (PopupAnnouncement::find($id) ?? []) : [];
    $editorContent = $rec['content'] ?? '';
    ?>
    <div class="menuBox">
        <div class="menuBoxInner biblioIcon">
            <div class="per_title"><h2><?= $id ? __('Ubah Pengumuman') : __('Tambah Pengumuman') ?></h2></div>
        </div>
    </div>
    <form id="oaForm" method="post" enctype="multipart/form-data"
          action="<?= pluginUrl(['action' => 'save']) ?>" class="p-3">
        <input type="hidden" name="id" value="<?= (int) $id ?>"/>

        <label class="font-weight-bold"><?= __('Judul') ?>*</label>
        <input type="text" name="title" required class="form-control mb-3"
               value="<?= htmlspecialchars($rec['title'] ?? '') ?>"/>

        <label class="font-weight-bold"><?= __('Isi') ?></label>
        <div id="toolbarContainer"></div>
        <div style="background:#e1e1e1;padding:16px;margin-bottom:14px;">
            <div id="oaEditor" style="background:#fff;min-height:260px;padding:12px;"><?= $editorContent ?></div>
        </div>

        <label class="font-weight-bold"><?= __('Gambar Banner (opsional, maks 2 MB)') ?></label>
        <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,.gif" class="form-control mb-2"/>
        <?php if (!empty($rec['image'])): ?>
            <div class="mb-3"><img src="<?= PopupAnnouncement::uploadUrl() . rawurlencode($rec['image']) ?>" style="max-height:120px;"/></div>
        <?php endif; ?>

        <div class="row">
            <div class="col"><label class="font-weight-bold"><?= __('Tanggal Mulai') ?></label>
                <input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($rec['start_date'] ?? '') ?>"/></div>
            <div class="col"><label class="font-weight-bold"><?= __('Tanggal Selesai') ?></label>
                <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($rec['end_date'] ?? '') ?>"/></div>
            <div class="col"><label class="font-weight-bold"><?= __('Prioritas') ?></label>
                <input type="number" name="priority" class="form-control" value="<?= (int) ($rec['priority'] ?? 0) ?>"/></div>
        </div>

        <div class="my-3">
            <label><input type="checkbox" name="is_active" value="1" <?= (!isset($rec['is_active']) || (int) $rec['is_active'] === 1) ? 'checked' : '' ?>/> <?= __('Aktif') ?></label>
        </div>

        <button type="submit" class="btn btn-primary"><?= __('Simpan') ?></button>
        <a href="<?= pluginUrl(['action' => 'list']) ?>" class="btn btn-default"><?= __('Batal') ?></a>
    </form>
    <script>
    (function(){
      var editorInstance = null;
      DecoupledEditor.create(document.querySelector('#oaEditor'), { toolbar: { shouldNotGroupWhenFull: true } })
        .then(function(editor){
          document.querySelector('#toolbarContainer').appendChild(editor.ui.view.toolbar.element);
          editorInstance = editor;
        }).catch(function(err){ console.log(err); });

      var listUrl = <?= json_encode(pluginUrl(['action' => 'list'])) ?>;
      var okMsg   = <?= json_encode(__('Pengumuman tersimpan')) ?>;
      var errMsg  = <?= json_encode(__('Gagal menyimpan pengumuman')) ?>;

      function notify(type, msg){ if (window.toastr && typeof toastr[type] === 'function') toastr[type](msg); }
      function reloadList(){
        // Reload the styled list inside the admin content container (never a
        // full-window navigation to the bare plugin_container.php fragment).
        var $c = (window.jQuery ? jQuery('#mainContent, #pageContent') : null);
        if ($c && $c.length && typeof $c.simbioAJAX === 'function') $c.simbioAJAX(listUrl, { method: 'get' });
        else window.location.href = listUrl;
      }

      document.querySelector('#oaForm').addEventListener('submit', function(e){
        e.preventDefault();
        var form = this;
        // Sync CKEditor content into a hidden field (rebuild each submit).
        var old = form.querySelector('textarea[name="content"]');
        if (old) old.parentNode.removeChild(old);
        var ta = document.createElement('textarea');
        ta.name = 'content'; ta.style.display = 'none';
        // Base64-encode (UTF-8 safe) so SLiMS' input sanitizer doesn't strip the
        // HTML tags; the server decodes "b64:"-prefixed content. See pages handler.
        var html = editorInstance ? editorInstance.getData() : '';
        ta.value = 'b64:' + btoa(unescape(encodeURIComponent(html)));
        form.appendChild(ta);

        // FormData carries the banner file (SLiMS' serialize()-based AJAX cannot).
        fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
          .then(function(r){ return r.text(); })
          .then(function(body){
            body = (body || '');
            var i = body.indexOf('__OA_ERR__');
            if (i !== -1) { notify('error', body.slice(i + 10).trim() || errMsg); return; }
            notify('success', okMsg);
            reloadList();
          })
          .catch(function(){ notify('error', errMsg); });
      });
    })();
    </script>
    <?php
}

if ($action === 'list') {
    ?>
    <div class="menuBox">
        <div class="menuBoxInner biblioIcon">
            <div class="per_title"><h2><?= __('Pengumuman OPAC') ?></h2></div>
            <div class="sub_section">
                <div class="btnDivider">
                    <?php if ($can_write): ?>
                        <a href="<?= pluginUrl(['action' => 'form']) ?>" class="btn btn-default"><?= __('Tambah Pengumuman') ?></a>
                        <a href="<?= pluginUrl(['action' => 'settings']) ?>" class="btn btn-default"><?= __('Pengaturan') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
    $table = new simbio_table();
    $table->table_attr = 'id="dataList" cellpadding="0" cellspacing="0" class="s-table table"';
    $table->setHeader([
        __('Judul'), __('Mulai'), __('Selesai'), __('Prioritas'), __('Status'), __('Aksi'),
    ]);
    $today = date('Y-m-d');
    foreach (PopupAnnouncement::getAll() as $row) {
        if ((int) $row['is_active'] !== 1) {
            $status = __('Non-aktif');
        } elseif (!empty($row['start_date']) && $today < $row['start_date']) {
            $status = __('Terjadwal');
        } elseif (!empty($row['end_date']) && $today > $row['end_date']) {
            $status = __('Kadaluarsa');
        } else {
            $status = __('Tayang');
        }
        $edit = '<a href="' . pluginUrl(['action' => 'form', 'ann' => $row['id']]) . '">' . __('Edit') . '</a>';
        $del  = $can_write
            ? ' | <a href="#" class="oaDelete" data-url="' . htmlspecialchars(pluginUrl(['action' => 'delete', 'ann' => $row['id']])) . '">' . __('Hapus') . '</a>'
            : '';
        $table->appendTableRow([
            htmlspecialchars($row['title']),
            $row['start_date'] ?: '-',
            $row['end_date'] ?: '-',
            (int) $row['priority'],
            $status,
            $edit . $del,
        ]);
    }
    echo $table->printTable();
    ?>
    <script>
    (function(){
      var listUrl    = <?= json_encode(pluginUrl(['action' => 'list'])) ?>;
      var confirmMsg = <?= json_encode(__('Hapus pengumuman ini?')) ?>;
      var okMsg      = <?= json_encode(__('Pengumuman dihapus')) ?>;
      var errMsg     = <?= json_encode(__('Gagal menghapus pengumuman')) ?>;

      function notify(type, msg){ if (window.toastr && typeof toastr[type] === 'function') toastr[type](msg); }
      function reloadList(){
        var $c = (window.jQuery ? jQuery('#mainContent, #pageContent') : null);
        if ($c && $c.length && typeof $c.simbioAJAX === 'function') $c.simbioAJAX(listUrl, { method: 'get' });
        else window.location.href = listUrl;
      }

      document.querySelectorAll('.oaDelete').forEach(function(a){
        a.addEventListener('click', function(e){
          e.preventDefault();
          if (!window.confirm(confirmMsg)) return;
          fetch(a.getAttribute('data-url'), { credentials: 'same-origin' })
            .then(function(r){ return r.text(); })
            .then(function(body){
              if ((body || '').indexOf('__OA_ERR__') !== -1) { notify('error', errMsg); return; }
              notify('success', okMsg);
              reloadList();
            })
            .catch(function(){ notify('error', errMsg); });
        });
      });
    })();
    </script>
    <?php
}
