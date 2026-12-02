<?php
// Nümunə məlumatlar (yalnız komanda sətrindən): php tools/seed-demo.php
if (PHP_SAPI !== 'cli') exit("CLI only\n");
$_SESSION = [];
require __DIR__ . '/../config.php';
date_default_timezone_set(APP_TZ);
require __DIR__ . '/../inc/db.php';
require __DIR__ . '/../inc/helpers.php';

if ((int)val('SELECT COUNT(*) FROM areas') > 0) exit("Bazada artıq məlumat var, seed atlandı.\n");

$A = [];
foreach ([
    ['Fındıq çeşidləmə sahəsi', 'Optik çeşidləmə və qəbul bunkerləri', 15, 25, 40, 60],
    ['Qurutma sahəsi', 'Qurutma sobaları və barabanlar', 18, 35, 30, 55],
    ['Qablaşdırma sahəsi', 'Vakuum qablaşdırma və dozator tərəzi', 15, 22, 35, 55],
    ['Xammal anbarı', 'Anbar sektorları və seksional qapılar', 5, 20, 40, 65],
    ['Personal giriş zonası', 'Sanitariya baryeri', null, null, null, null],
] as $a) $A[] = insert('areas', ['name' => $a[0], 'description' => $a[1], 't_min' => $a[2], 't_max' => $a[3], 'h_min' => $a[4], 'h_max' => $a[5], 'active' => 1]);

$W = [];
foreach ([['Rəşad', 0], ['Elvin', 2], ['Kamran', 4], ['Orxan', 1], ['Nihad', 3]] as $w) $W[$w[0]] = insert('workers', ['full_name' => $w[0], 'position' => 'Operator', 'area_id' => $A[$w[1]], 'active' => 1]);
update('areas', $A[0], ['responsible_id' => $W['Rəşad']]); update('areas', $A[3], ['responsible_id' => $W['Nihad']]);
update('areas', $A[1], ['responsible_id' => $W['Orxan']]); update('areas', $A[2], ['responsible_id' => $W['Elvin']]);

$C = [];
foreach ([['Qida Sənayesi Dezinfektanı (Neytral)', 'Dezinfektant', '1%'], ['Döşəmə Yuma Konsentratı', 'Neytral yuyucu', '2%'], ['Alkali Qida Səthi Təmizləyicisi (Sənaye)', 'Qələvi təmizləyici', '3%']] as $c)
    $C[] = insert('chemicals', ['name' => $c[0], 'type' => $c[1], 'concentration' => $c[2], 'unit' => 'L', 'stock' => 40, 'min_stock' => 10, 'expiry_date' => date('Y-m-d', strtotime('+8 months')), 'active' => 1]);

$d = date('Y-m-d'); $y = date('Y-m-d', strtotime('-1 day'));
$tasks = [
    ['Lazer çeşidləmə konveyerinin quru təmizliyi', 0, 'Optik çeşidləmə xətti №1', 'Quru təmizlik', 'Hər növbə', "$d 08:30", 'Rəşad', 'high', null, 'approved'],
    ['Vakuum qablaşdırma masalarının dezinfeksiyası', 2, 'Vakuum qablaşdırma dəzgahı V-200', 'Dezinfeksiya', 'Gündəlik', "$d 09:30", 'Elvin', 'critical', 0, 'approved'],
    ['Personal giriş zonası sanitariya baryerinin təmizliyi', 4, 'Əl yuma və ayaqqabı dezinfeksiya stansiyası', 'Gündəlik təmizlik', 'Gündəlik', "$y 17:00", 'Kamran', 'normal', 0, 'approved'],
    ['Fındıq qurutma barabanlarının ətraf döşəmə təmizliyi', 1, 'Qurutma sobası №2 ətrafı', 'Gündəlik təmizlik', 'İstehsaldan sonra', "$d 10:30", 'Orxan', 'high', 1, 'awaiting_review'],
    ['Çeşidləmə bunkerlərinin yuyulması və qalıq təmizliyi', 0, 'Qəbul bunkeri B-01 və B-02', 'İstehsalat arası təmizlik', 'İstifadədən sonra', "$d 11:30", 'Rəşad', 'critical', 2, 'awaiting_review'],
    ['Xammal anbarı palet altı döşəmə və künc təmizliyi', 3, 'Anbar C sektoru rəfləri', 'Yaş təmizlik', 'Həftəlik', "$y 14:00", 'Nihad', 'normal', 1, 'pending'],
    ['Qablaşdırma tərəzi başlığının kalibrləmə sonrası təmizliyi', 2, 'Çoxbaşlıqlı dozator tərəzi', 'Quru təmizlik', 'Hər növbə', "$d 15:00", 'Elvin', 'normal', 2, 'in_progress'],
    ['Qurutma sahəsi hava filtrlərinin xarici toz təmizliyi', 1, 'Ventilyasiya giriş filtrləri', 'Quru təmizlik', 'Həftəlik', "$d 17:30", 'Orxan', 'normal', null, 'pending'],
    ['Xammal qəbul zonası qapı və hava pərdəsinin təmizliyi', 3, 'Seksional anbar qapısı №1', 'Gündəlik təmizlik', 'Gündəlik', "$d 18:30", 'Nihad', 'normal', 1, 'pending'],
];
foreach ($tasks as $t) {
    $row = ['title' => $t[0], 'area_id' => $A[$t[1]], 'equipment' => $t[2], 'cleaning_type' => $t[3], 'frequency' => $t[4], 'planned_at' => "$t[5]:00",
        'worker_id' => $W[$t[6]], 'priority' => $t[7], 'chemical_id' => $t[8] === null ? null : $C[$t[8]], 'procedure_text' => 'Avadanlığı dayandırın, səthləri təmizləyin, quru bezlə silin.',
        'status' => $t[9], 'created_at' => now()];
    if (in_array($t[9], ['awaiting_review', 'approved'], true)) $row += ['actual_start' => "$t[5]:00", 'actual_end' => date('Y-m-d H:i:s', strtotime("$t[5]") + 2400), 'method' => 'Tozsoran və nəm döşəmə yuma', 'exec_note' => 'Yoxlama üçün hazırdır.'];
    if ($t[9] === 'approved') $row += ['reviewed_at' => now(), 'review_note' => ''];
    insert('tasks', $row);
}

$h1 = insert('hygiene_checks', ['worker_id' => $W['Rəşad'], 'checked_at' => "$d 08:15:00", 'failed_items' => '[]', 'status' => 'ok']);
$h2 = insert('hygiene_checks', ['worker_id' => $W['Elvin'], 'checked_at' => "$y 08:40:00", 'failed_items' => '["hair"]', 'status' => 'nc']);
create_nc('hygiene', $h2, 'Gigiyena pozuntusu: Elvin', 'Uyğunsuz bəndlər: Saç örtüyü istifadə edir', $A[2]);
insert('area_checks', ['area_id' => $A[0], 'checked_at' => "$d 09:40:00", 'failed_items' => '[]', 'status' => 'ok']);
$a2 = insert('area_checks', ['area_id' => $A[3], 'checked_at' => date('Y-m-d', strtotime('-2 days')) . ' 15:20:00', 'failed_items' => '["pests"]', 'status' => 'nc']);
create_nc('area', $a2, 'Sahə uyğunsuzluğu: Xammal anbarı', 'Uyğunsuz bəndlər: Zərərverici izi yoxdur', $A[3]);
insert('env_readings', ['area_id' => $A[0], 'temperature' => 21.5, 'humidity' => 52, 'measured_at' => "$d 09:00:00", 'out_of_range' => 0]);
insert('env_readings', ['area_id' => $A[1], 'temperature' => 31, 'humidity' => 41, 'measured_at' => "$d 09:05:00", 'out_of_range' => 0]);
echo "Nümunə məlumatlar əlavə edildi.\n";
