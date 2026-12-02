<?php
require_once __DIR__ . '/../inc/checks.php';
render_checks([
    'page' => 'hygiene', 'table' => 'hygiene_checks', 'subject_col' => 'worker_id', 'subject_table' => 'workers',
    'subject_name_col' => 'full_name', 'subject_label' => 'İşçi', 'subjects' => workers_list(),
    'items' => HYGIENE_ITEMS, 'nc_source' => 'hygiene', 'nc_title' => 'Gigiyena pozuntusu',
    'title' => 'İşçi Gigiyenası', 'subtitle' => 'İşçilərin şəxsi gigiyena, geyim və sanitariya qaydalarına əməl etmə yoxlamaları',
    'new_label' => 'Yeni gigiyena yoxlaması',
]);
