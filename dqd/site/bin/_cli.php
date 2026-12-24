<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__); require "$root/vendor/autoload.php"; foreach (['files','content','auth','mail','write','seed','install','backup'] as $f) require "$root/app/$f.php";
function start(): void { if (!is_file(ROOT.'/config.php')) { fwrite(STDERR,"Sayt quraşdırılmayıb\n"); exit(1); } boot(require ROOT.'/config.php'); }
function opt(string $k, string $d = ''): string { foreach ($GLOBALS['argv'] as $a) if (str_starts_with($a,"--$k=")) return substr($a,strlen($k)+3); return $d; }
