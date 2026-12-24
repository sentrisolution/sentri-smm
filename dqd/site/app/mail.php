<?php
declare(strict_types=1);
use PHPMailer\PHPMailer\PHPMailer;
/** Məktub göndərir. Xəta saytı dayandırmır, jurnala yazılır. */
function send_mail(string|array $to, string $subject, string $text, ?string $replyTo = null): bool {
    $m = new PHPMailer(true);
    try {
        if ($h = setting('smtp_host')) { $m->isSMTP(); $m->Host = $h; $m->Port = (int)setting('smtp_port','','587'); $m->SMTPSecure = $m->Port === 465 ? 'ssl' : ($m->Port === 25 ? '' : 'tls'); $m->SMTPAuth = setting('smtp_user') !== ''; $m->Username = setting('smtp_user'); $m->Password = unseal(setting('smtp_pass')); $m->Timeout = 12; } else $m->isMail();
        $m->CharSet = 'UTF-8'; $from = setting('mail_from') ?: 'noreply@'.preg_replace('/^www\.|:\d+$/','',(string)parse_url(origin(),PHP_URL_HOST));
        $m->setFrom($from,DB::val('SELECT name FROM journal_translations t JOIN journals j ON j.id=t.journal_id WHERE j.is_default=1 AND t.lang=?',[App::$def]) ?: 'DQD');
        foreach ((array)$to as $x) if (filter_var($x = trim($x),FILTER_VALIDATE_EMAIL)) $m->addAddress($x); if (!$m->getToAddresses()) return false;
        if ($replyTo && filter_var($replyTo,FILTER_VALIDATE_EMAIL)) $m->addReplyTo($replyTo);
        $m->Subject = $subject; $m->Body = $text; return $m->send();
    } catch (Throwable $x) { log_error($x); audit('Məktub göndərilmədi',mb_substr($x->getMessage(),0,200)); return false; }
}
