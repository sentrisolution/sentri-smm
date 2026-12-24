<?php
/* php bin/install.php --db=ad --user=ad --pass=parol [--host=localhost --port=3306] --name="Ad" --email=ep --admin-pass=parol [--old-uploads=yol] */
require __DIR__.'/_cli.php';
try { Installer::run(['db_host'=>opt('host','localhost'),'db_port'=>(int)opt('port','3306'),'db_name'=>opt('db'),'db_user'=>opt('user'),'db_pass'=>opt('pass')],['name'=>opt('name','Admin'),'email'=>opt('email'),'pass'=>opt('admin-pass')],fn($s)=>print("$s\n"),opt('old-uploads') ? ['old_uploads'=>opt('old-uploads')] : []); echo "Hazırdır\n"; }
catch (Throwable $x) { fwrite(STDERR,'Xəta: '.$x->getMessage()."\n"); exit(1); }
