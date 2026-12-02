<?php
// ---------- Sabitlər / etiketlər ----------
const ROLES = ['admin' => 'Administrator', 'supervisor' => 'Nəzarətçi', 'worker' => 'İşçi'];

const PRIORITIES = ['normal' => 'Normal', 'high' => 'Yüksək', 'critical' => 'Kritik'];

const TASK_STATUS = [
    'pending'         => 'Gözləyir',
    'in_progress'     => 'İcra olunur',
    'awaiting_review' => 'Yoxlama gözləyir',
    'approved'        => 'Təsdiqləndi',
    'rejected'        => 'Rədd edildi',
];

const CLEANING_TYPES = ['Gündəlik təmizlik', 'Quru təmizlik', 'Yaş təmizlik', 'Dezinfeksiya', 'İstehsalat arası təmizlik', 'Dərin (əsaslı) təmizlik'];

// tezlik => növbəti tapşırıq üçün interval (null = avtomatik təkrarlanmır)
const FREQUENCIES = [
    'Hər növbə'          => '+8 hours',
    'Gündəlik'           => '+1 day',
    'Həftəlik'           => '+7 days',
    'Aylıq'              => '+1 month',
    'İstehsaldan sonra'  => null,
    'İstifadədən sonra'  => null,
    'Birdəfəlik'         => null,
];

const HYGIENE_ITEMS = [
    'clothes'  => 'Təmiz iş geyimi geyinib',
    'hair'     => 'Saç örtüyü istifadə edir',
    'mask'     => 'Maska / saqqal örtüyü',
    'gloves'   => 'Əlcək istifadə edir',
    'nails'    => 'Dırnaqlar qısa və təmizdir',
    'jewelry'  => 'Zinət əşyası, saat yoxdur',
    'hands'    => 'Əllər yuyulub və dezinfeksiya olunub',
    'health'   => 'Açıq yara / xəstəlik əlaməti yoxdur',
    'shoes'    => 'Təmiz iş ayaqqabısı / bahil',
];

const AREA_ITEMS = [
    'floor'    => 'Döşəmə təmiz və quru',
    'walls'    => 'Divar və tavan təmiz, zədəsiz',
    'doors'    => 'Qapı-pəncərələr təmiz və bağlı',
    'equip'    => 'Avadanlıq səthləri təmizdir',
    'pests'    => 'Zərərverici izi yoxdur',
    'waste'    => 'Tullantı qabları boşaldılıb, qapaqlıdır',
    'foreign'  => 'Yad əşya, şüşə, taxta qırıntısı yoxdur',
    'lights'   => 'Lampa qoruyucuları salamatdır',
    'labels'   => 'Kimyəvi vasitələr etiketli və ayrıca saxlanılır',
];

const NC_STATUS   = ['open' => 'Açıq', 'in_progress' => 'İcrada', 'closed' => 'Bağlanıb'];
const NC_SOURCES  = ['cleaning' => 'Təmizlik yoxlaması', 'hygiene' => 'İşçi gigiyenası', 'area' => 'Sahə yoxlaması', 'env' => 'Temperatur / rütubət', 'manual' => 'Əl ilə'];

// ---------- Ümumi ----------
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function redirect(string $url): never { header("Location: $url"); exit; }
function url(string $page, array $params = []): string { return 'index.php?' . http_build_query(['p' => $page] + $params); }
function post(string $k, $d = null) { return isset($_POST[$k]) ? (is_string($_POST[$k]) ? trim($_POST[$k]) : $_POST[$k]) : $d; }
function get(string $k, $d = null) { return isset($_GET[$k]) ? (is_string($_GET[$k]) ? trim($_GET[$k]) : $_GET[$k]) : $d; }
function nullable($v) { return ($v === '' || $v === null) ? null : $v; }

function fmt_dt(?string $dt): string
{
    if (!$dt) return '—';
    $t = strtotime($dt);
    return $t ? date('d.m.Y · H:i', $t) : '—';
}
function fmt_d(?string $dt): string { return $dt ? date('d.m.Y', strtotime($dt)) : '—'; }
function fmt_t(?string $dt): string { return $dt ? date('H:i', strtotime($dt)) : '—'; }
function input_dt(?string $dt): string { return $dt ? date('Y-m-d\TH:i', strtotime($dt)) : ''; }
function from_input_dt(?string $v): ?string { return $v ? date('Y-m-d H:i:s', strtotime($v)) : null; }

// ---------- Flash ----------
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sessiya vaxtı bitib. Səhifəni yeniləyib yenidən cəhd edin.');
    }
}

// ---------- Auth / icazələr ----------
function user(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $u = empty($_SESSION['uid']) ? null : row('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']]);
    return $u;
}
function role(): string { return user()['role'] ?? ''; }

/** İcazə xəritəsi */
function can(string $perm): bool
{
    $map = [
        'plan.manage'     => ['admin', 'supervisor'],
        'task.execute'    => ['admin', 'supervisor', 'worker'],
        'task.review'     => ['admin', 'supervisor'],
        'check.create'    => ['admin', 'supervisor'],
        'env.create'      => ['admin', 'supervisor', 'worker'],
        'chem.manage'     => ['admin', 'supervisor'],
        'nc.manage'       => ['admin', 'supervisor'],
        'reports.view'    => ['admin', 'supervisor'],
        'master.manage'   => ['admin', 'supervisor'],
        'users.manage'    => ['admin'],
    ];
    return in_array(role(), $map[$perm] ?? [], true);
}
function require_can(string $perm): void
{
    if (!can($perm)) { http_response_code(403); flash('Bu əməliyyat üçün icazəniz yoxdur.', 'err'); redirect(url('dashboard')); }
}

// ---------- Siyahılar ----------
function areas_list(): array { return rows('SELECT * FROM areas WHERE active = 1 ORDER BY name'); }
function workers_list(): array { return rows('SELECT * FROM workers WHERE active = 1 ORDER BY full_name'); }
function chemicals_list(): array { return rows('SELECT * FROM chemicals WHERE active = 1 ORDER BY name'); }

function options(array $items, $selected, string $valKey = 'id', string $labelKey = 'name', ?string $empty = null): string
{
    $o = $empty !== null ? '<option value="">' . h($empty) . '</option>' : '';
    foreach ($items as $k => $it) {
        $v = is_array($it) ? $it[$valKey] : $k;
        $l = is_array($it) ? $it[$labelKey] : $it;
        $o .= '<option value="' . h($v) . '"' . ((string)$v === (string)$selected ? ' selected' : '') . '>' . h($l) . '</option>';
    }
    return $o;
}
function list_options(array $list, $selected, ?string $empty = null): string
{
    return options(array_combine($list, $list), $selected, 'id', 'name', $empty);
}

// ---------- Uyğunsuzluq ----------
function create_nc(string $source, ?int $sourceId, string $title, string $desc, ?int $areaId, string $severity = 'normal'): int
{
    return insert('nonconformities', [
        'source' => $source, 'source_id' => $sourceId, 'title' => $title, 'description' => $desc,
        'area_id' => $areaId, 'severity' => $severity, 'status' => 'open',
        'created_by' => $_SESSION['uid'] ?? null, 'created_at' => now(),
    ]);
}

// ---------- Tapşırıq vəziyyəti ----------
function task_is_overdue(array $t): bool
{
    return in_array($t['status'], ['pending', 'rejected'], true) && strtotime($t['planned_at']) < time();
}

// ---------- Saylar (sidebar nişanları) ----------
function badge_counts(): array
{
    return [
        'reviews' => (int)val("SELECT COUNT(*) FROM tasks WHERE status = 'awaiting_review'"),
        'nc'      => (int)val("SELECT COUNT(*) FROM nonconformities WHERE status <> 'closed'"),
        'overdue' => (int)val("SELECT COUNT(*) FROM tasks WHERE status IN ('pending','rejected') AND planned_at < ?", [now()]),
    ];
}

// ---------- Badge HTML ----------
function status_pill(string $status, bool $overdue = false): string
{
    if ($overdue) return '<span class="pill pill-red">' . icon('alert') . 'Gecikmiş</span>';
    $cls = ['pending' => 'pill-gray', 'in_progress' => 'pill-amber', 'awaiting_review' => 'pill-amber', 'approved' => 'pill-green', 'rejected' => 'pill-red'][$status] ?? 'pill-gray';
    $ic  = ['pending' => 'clock', 'in_progress' => 'play', 'awaiting_review' => 'clock', 'approved' => 'check-circle', 'rejected' => 'x-circle'][$status] ?? 'clock';
    return '<span class="pill ' . $cls . '">' . icon($ic) . h(TASK_STATUS[$status] ?? $status) . '</span>';
}
function priority_pill(string $p): string
{
    if ($p === 'critical') return '<span class="tag tag-red">' . icon('shield') . 'Kritik</span>';
    if ($p === 'high') return '<span class="tag tag-amber">' . icon('alert') . 'Yüksək</span>';
    return '<span class="tag tag-muted">Normal</span>';
}
function result_pill(string $status, int $failed = 0): string
{
    return $status === 'ok'
        ? '<span class="pill pill-green">' . icon('check-circle') . 'Uyğundur</span>'
        : '<span class="pill pill-red">' . icon('alert') . 'Uyğunsuzluq aşkarlandı' . ($failed ? " <small class=\"mono\">($failed bənd)</small>" : '') . '</span>';
}

// ---------- İkonlar (inline SVG, xarici asılılıq yoxdur) ----------
function icon(string $name, string $cls = 'ic'): string
{
    static $p = [
        'grid'        => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'calendar'    => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'check-square'=> '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'shield'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'shield-check'=> '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
        'user'        => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'users'       => '<circle cx="9" cy="8" r="4"/><path d="M1 21a8 8 0 0 1 16 0"/><path d="M17 4a4 4 0 0 1 0 8M23 21a8 8 0 0 0-5-7.4"/>',
        'pin'         => '<path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
        'thermo'      => '<path d="M14 14.8V5a2 2 0 1 0-4 0v9.8a4 4 0 1 0 4 0z"/>',
        'flask'       => '<path d="M9 2h6M10 2v6L4.5 19a2 2 0 0 0 1.8 3h11.4a2 2 0 0 0 1.8-3L14 8V2"/><path d="M7 15h10"/>',
        'alert'       => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'chart'       => '<path d="M3 3v18h18"/><path d="M7 16v-5M12 16V8M17 16v-8"/>',
        'clock'       => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'play'        => '<path d="M7 4l13 8-13 8z"/>',
        'check'       => '<path d="M20 6L9 17l-5-5"/>',
        'check-circle'=> '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'x-circle'    => '<circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/>',
        'x'           => '<path d="M18 6L6 18M6 6l12 12"/>',
        'plus'        => '<path d="M12 5v14M5 12h14"/>',
        'edit'        => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'trash'       => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>',
        'eye'         => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>',
        'search'      => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'logout'      => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'menu'        => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'download'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'printer'     => '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'key'         => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3L21 2M16 7l3 3"/>',
        'leaf'        => '<path d="M11 20A7 7 0 0 1 4 13c0-6 5-10 16-10 0 11-4 16-10 16"/><path d="M4 21c3-6 7-9 11-11"/>',
        'droplet'     => '<path d="M12 2.7l5.7 5.7a8 8 0 1 1-11.4 0z"/>',
        'box'         => '<path d="M21 16V8l-9-5-9 5v8l9 5z"/><path d="M3.3 7L12 12l8.7-5M12 22V12"/>',
    ];
    return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}
