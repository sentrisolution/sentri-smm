<?php
/* Köhnə saytdakı böyük PDF-ləri bu serverə köçürür. Yarımçıq qalsa, təkrar işə salın. */
require __DIR__.'/_cli.php'; start(); $l = DB::all('SELECT * FROM files WHERE path IS NULL AND src IS NOT NULL ORDER BY id'); $n = count($l); $bad = [];
foreach ($l as $i=>$f) { $ok = Files::import($f); echo $i+1,"/$n ",$ok ? 'ok   ' : 'XƏTA ',$f['name'],"\n"; if (!$ok) $bad[] = $f['src']; } if ($bad) { fwrite(STDERR,"\nKöçürülməyənlər:\n".implode("\n",$bad)."\n"); exit(1); }
