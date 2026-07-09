<?php

class PopupAnnouncement
{
    const TABLE = 'popup_announcement';

    public static function sessionToken(array $items): string
    {
        $parts = [];
        foreach ($items as $row) {
            $parts[] = ($row['id'] ?? '') . ':' . ($row['last_update'] ?? '');
        }
        return md5(implode('|', $parts));
    }

    public static function isInForce(array $row, string $today): bool
    {
        if ((int) ($row['is_active'] ?? 0) !== 1) {
            return false;
        }
        $start = $row['start_date'] ?? null;
        $end = $row['end_date'] ?? null;
        if (!empty($start) && $today < $start) {
            return false;
        }
        if (!empty($end) && $today > $end) {
            return false;
        }
        return true;
    }

    const MAX_IMAGE_BYTES = 2097152; // 2 MB
    const ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public static function purify(string $html): string
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.TargetBlank', true);
        $config->set('Cache.SerializerPath', sys_get_temp_dir());
        $purifier = new HTMLPurifier($config);
        return $purifier->purify($html);
    }

    public static function validateImage(array $file, int $maxBytes = self::MAX_IMAGE_BYTES): array
    {
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'error' => null, 'ext' => null]; // optional
        }
        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => __('Gagal mengunggah berkas'), 'ext' => null];
        }
        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXT, true)) {
            return ['ok' => false, 'error' => __('Format gambar tidak didukung'), 'ext' => null];
        }
        if (($file['size'] ?? 0) > $maxBytes) {
            return ['ok' => false, 'error' => __('Ukuran gambar melebihi 2 MB'), 'ext' => null];
        }
        return ['ok' => true, 'error' => null, 'ext' => $ext];
    }

    public static function uploadDir(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
    }

    public static function uploadUrl(): string
    {
        return SWB . 'plugins/popup_announcement/uploads/';
    }

    public static function getActive(): array
    {
        $sql = 'SELECT * FROM ' . self::TABLE . '
                WHERE is_active = 1
                  AND (start_date IS NULL OR start_date = "0000-00-00" OR start_date <= CURDATE())
                  AND (end_date   IS NULL OR end_date   = "0000-00-00" OR end_date   >= CURDATE())
                ORDER BY priority ASC, id ASC';
        return \SLiMS\DB::query($sql)->toArray();
    }

    public static function getAll(): array
    {
        return \SLiMS\DB::query('SELECT * FROM ' . self::TABLE . ' ORDER BY priority ASC, id ASC')->toArray();
    }

    public static function find(int $id): ?array
    {
        return \SLiMS\DB::query('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id])->first();
    }

    public static function save(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $title    = trim($data['title'] ?? '');
        $content  = self::purify($data['content'] ?? '');
        $image    = $data['image'] ?? null;               // filename only, or null
        $start    = !empty($data['start_date']) ? $data['start_date'] : null;
        $end      = !empty($data['end_date'])   ? $data['end_date']   : null;
        $active   = (int) ($data['is_active'] ?? 0) === 1 ? 1 : 0;
        $priority = (int) ($data['priority'] ?? 0);
        $id       = (int) ($data['id'] ?? 0);

        if ($id > 0) {
            $sql = 'UPDATE ' . self::TABLE . ' SET title=?, content=?, start_date=?, end_date=?,
                    is_active=?, priority=?, last_update=?' .
                    ($image !== null ? ', image=?' : '') . ' WHERE id=?';
            $params = [$title, $content, $start, $end, $active, $priority, $now];
            if ($image !== null) { $params[] = $image; }
            $params[] = $id;
            \SLiMS\DB::query($sql, $params)->run();
            return $id;
        }

        $sql = 'INSERT INTO ' . self::TABLE . '
                (title, content, image, start_date, end_date, is_active, priority, input_date, last_update)
                VALUES (?,?,?,?,?,?,?,?,?)';
        $params = [$title, $content, $image, $start, $end, $active, $priority, $now, $now];
        return \SLiMS\DB::query($sql, $params)->lastInsertId();
    }

    public static function delete(int $id): bool
    {
        $row = self::find($id);
        if ($row === null) {
            return false;
        }
        if (!empty($row['image'])) {
            $path = self::uploadDir() . basename($row['image']);
            if (is_file($path)) { @unlink($path); }
        }
        return \SLiMS\DB::query('DELETE FROM ' . self::TABLE . ' WHERE id = ?', [$id])->run();
    }

    const CACHE_KEY = 'popup_announcement_modal';
    const DEFAULT_BG = '#ffffff';

    public static function settingsFile(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'settings.json';
    }

    public static function getSettings(): array
    {
        $defaults = ['bg_color' => self::DEFAULT_BG];
        $file = self::settingsFile();
        if (is_file($file)) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (is_array($data)) {
                return array_merge($defaults, $data);
            }
        }
        return $defaults;
    }

    public static function saveSettings(array $data): void
    {
        $bg = strtolower(trim((string) ($data['bg_color'] ?? self::DEFAULT_BG)));
        if (!preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/', $bg)) {
            $bg = self::DEFAULT_BG;
        }
        @file_put_contents(self::settingsFile(), json_encode(['bg_color' => $bg], JSON_PRETTY_PRINT));
        self::flushCache();
    }

    public static function renderModal(array $items, string $token, string $bg = self::DEFAULT_BG): string
    {
        if (empty($items)) {
            return '';
        }

        $payload = [];
        foreach ($items as $row) {
            $payload[] = [
                'title'   => $row['title'] ?? '',
                'content' => $row['content'] ?? '', // already purified on save
                'image'   => !empty($row['image']) ? self::uploadUrl() . rawurlencode($row['image']) : null,
            ];
        }

        $json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        $tokenJs = json_encode($token);
        $bgJs = json_encode($bg);

        // Self-contained overlay: no dependency on Bootstrap/jQuery.
        return <<<HTML
<script>
(function(){
  var TOKEN = {$tokenJs};
  var ITEMS = {$json};
  var BG = {$bgJs};
  function ready(fn){ if(document.readyState!=='loading'){fn();}else{document.addEventListener('DOMContentLoaded',fn);} }
  ready(function(){
    try { if (window.sessionStorage && sessionStorage.getItem('popup_announcement_seen') === TOKEN) return; } catch(e){}
    if (!ITEMS.length) return;
    // Scoped styles: preserve rich-text spacing/formatting from the editor
    // (paragraphs, lists, links, images) and CKEditor's font-size classes.
    var STYLE_ID = 'oa-pop-style';
    if (!document.getElementById(STYLE_ID)) {
      var st = document.createElement('style'); st.id = STYLE_ID;
      st.textContent = '.oa-pop-body{font-size:15px;line-height:1.55;color:#333;word-wrap:break-word;}'
        + '.oa-pop-body p{margin:0 0 .75em;}'
        + '.oa-pop-body p:last-child{margin-bottom:0;}'
        + '.oa-pop-body ul,.oa-pop-body ol{margin:0 0 .75em 0;padding-left:1.4em;}'
        + '.oa-pop-body img{max-width:100%;height:auto;}'
        + '.oa-pop-body a{color:#2563eb;text-decoration:underline;}'
        + '.oa-pop-body .text-tiny{font-size:.7em;}.oa-pop-body .text-small{font-size:.85em;}'
        + '.oa-pop-body .text-big{font-size:1.4em;}.oa-pop-body .text-huge{font-size:1.8em;}';
      document.head.appendChild(st);
    }
    var i = 0;
    var ov = document.createElement('div');
    ov.setAttribute('style','position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;padding:16px;');
    var box = document.createElement('div');
    box.setAttribute('style','max-width:560px;width:100%;max-height:85vh;overflow:auto;border-radius:8px;padding:16px 22px 20px;position:relative;box-shadow:0 10px 40px rgba(0,0,0,.3);');
    box.style.background = BG; // configurable popup background colour
    var closeBtn = document.createElement('button');
    closeBtn.innerHTML='&times;';
    closeBtn.setAttribute('style','border:0;background:none;font-size:26px;line-height:1;cursor:pointer;color:#666;');

    // Build a navigation group (prev / counter / next). Used both at the top and
    // at the bottom of the popup when there is more than one announcement.
    var counters = [];
    function makeNav(justify){
      var g = document.createElement('div'); g.setAttribute('style','display:flex;align-items:center;gap:8px;justify-content:'+justify+';');
      if (ITEMS.length <= 1) return g;
      var p = document.createElement('button'); p.type='button'; p.textContent='‹'; p.setAttribute('style','border:0;background:#eee;border-radius:4px;padding:2px 12px;cursor:pointer;font-size:16px;');
      var c = document.createElement('span'); c.setAttribute('style','font-size:13px;color:#000;font-weight:600;'); counters.push(c);
      var n = document.createElement('button'); n.type='button'; n.textContent='›'; n.setAttribute('style','border:0;background:#eee;border-radius:4px;padding:2px 12px;cursor:pointer;font-size:16px;');
      p.onclick=function(){ i=(i-1+ITEMS.length)%ITEMS.length; paint(); };
      n.onclick=function(){ i=(i+1)%ITEMS.length; paint(); };
      g.appendChild(p); g.appendChild(c); g.appendChild(n);
      return g;
    }

    // Top bar: navigation (left) + close (right)
    var topbar = document.createElement('div'); topbar.setAttribute('style','display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;min-height:26px;');
    topbar.appendChild(makeNav('flex-start')); topbar.appendChild(closeBtn);
    var titleEl = document.createElement('h3'); titleEl.setAttribute('style','margin:0 0 12px;font-size:20px;text-align:center;');
    var imgEl = document.createElement('img'); imgEl.setAttribute('style','max-width:100%;height:auto;border-radius:6px;margin-bottom:12px;display:none;');
    var bodyEl = document.createElement('div'); bodyEl.className = 'oa-pop-body';
    box.appendChild(topbar); box.appendChild(titleEl); box.appendChild(imgEl); box.appendChild(bodyEl);
    if (ITEMS.length > 1) {
      var bottom = makeNav('center'); bottom.style.marginTop = '16px';
      box.appendChild(bottom);
    }
    ov.appendChild(box);
    function paint(){
      var it = ITEMS[i];
      titleEl.textContent = it.title;
      if (it.image){ imgEl.src = it.image; imgEl.style.display='block'; } else { imgEl.style.display='none'; }
      bodyEl.innerHTML = it.content;
      var label = (i+1) + ' / ' + ITEMS.length;
      for (var k=0;k<counters.length;k++) counters[k].textContent = label;
    }
    function close(){
      try { if (window.sessionStorage) sessionStorage.setItem('popup_announcement_seen', TOKEN); } catch(e){}
      if (ov.parentNode) ov.parentNode.removeChild(ov);
    }
    closeBtn.onclick=close;
    ov.addEventListener('click', function(e){ if(e.target===ov) close(); });
    paint();
    document.body.appendChild(ov);
  });
})();
</script>
HTML;
    }

    public static function renderCached(): string
    {
        // SLiMS\Cache proxies static calls to the configured provider
        // (see lib/Cache.php). get() returns null on a miss, or the stored
        // string (which may be '') on a hit. The Database provider carries a
        // short TTL; freshness is additionally guaranteed by flushCache() on
        // every write.
        try {
            $cached = \SLiMS\Cache::get(self::CACHE_KEY);
            if (is_string($cached)) {
                return $cached; // '' (no popup) or the script are both valid hits
            }
        } catch (\Throwable $e) {
            // fall through to direct render
        }

        $items = self::getActive();
        $settings = self::getSettings();
        $html = self::renderModal($items, self::sessionToken($items), $settings['bg_color']);

        try {
            \SLiMS\Cache::set(self::CACHE_KEY, $html);
        } catch (\Throwable $e) {
            // cache unavailable — returning $html directly is still correct
        }
        return $html;
    }

    public static function flushCache(): void
    {
        try {
            \SLiMS\Cache::destroy(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // key absent / cache unavailable — nothing to flush
        }
    }
}
