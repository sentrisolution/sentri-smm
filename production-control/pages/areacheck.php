<?php
require_once __DIR__ . '/../inc/checks.php';
render_checks([
    'page' => 'areacheck', 'table' => 'area_checks', 'subject_col' => 'area_id', 'subject_table' => 'areas',
    'subject_name_col' => 'name', 'subject_label' => 'Sahə', 'subjects' => areas_list(),
    'items' => AREA_ITEMS, 'nc_source' => 'area', 'nc_title' => 'Sahə uyğunsuzluğu',
    'title' => 'Sahə Yoxlaması', 'subtitle' => 'Döşəmə, divar-tavan, qapı-pəncərə, istehsalat sahəsi və avadanlıqların fiziki nəzarəti',
    'new_label' => 'Yeni sahə yoxlaması',
    'extra_th' => 'Sahə məsulu',
    'extra_select' => ", (SELECT w.full_name FROM workers w WHERE w.id = s.responsible_id) extra",
]);
