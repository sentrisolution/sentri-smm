<?php
// ---- Əsas tənzimləmələr ----
// Verilənlər bazası: default SQLite (heç bir quraşdırma tələb etmir).
// MySQL istəsəniz: DB_DSN = 'mysql:host=localhost;dbname=prod;charset=utf8mb4', DB_USER/DB_PASS doldurun.
const DB_DSN  = 'sqlite:' . __DIR__ . '/data/app.sqlite';
const DB_USER = null;
const DB_PASS = null;

const APP_NAME     = 'Production Control';
const APP_SUBTITLE = 'İstehsalat və Gigiyena Nəzarəti';
const APP_TZ       = 'Asia/Baku';

// HTTPS istifadə edirsinizsə true saxlayın (cookie yalnız https üzərindən göndərilir)
const COOKIE_SECURE = false;
