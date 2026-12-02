# Production Control — İstehsalat və Gigiyena Nəzarəti (PHP)

Qida istehsalatı üçün təmizlik, gigiyena və sanitariya nəzarəti sistemi. Saf PHP 8 + PDO, framework və Composer tələb etmir. Default baza SQLite-dır (fayl `data/app.sqlite` avtomatik yaranır).

## Bölmələr

| Bölmə | Nə edir |
|---|---|
| Dashboard | Bugünkü cədvəl, yoxlama gözləyənlər, gecikmiş işlər, açıq uyğunsuzluqlar, son 7 gün, 30 günlük uyğunluq faizi |
| Təmizlik Planı | Tapşırıq yaratma/redaktə: sahə, avadanlıq, növ, tezlik, vaxt, məsul, prioritet, kimyəvi vasitə, prosedur. Axtarış və filtrlər |
| Təmizlik İcrası | İşçi “Başla” → “İcranı qeyd et” (faktiki vaxt, üsul, vasitə, sərfiyyat, qeyd). Gecikmiş işlər avtomatik qırmızı |
| Təmizlik Yoxlamaları | Nəzarətçi təsdiq edir və ya səbəb yazıb rədd edir. Rədd → uyğunsuzluq. Təsdiq → gündəlik/həftəlik/aylıq/hər növbə işi üçün növbəti tapşırıq avtomatik yaranır |
| İşçi Gigiyenası | 9 bəndlik çek-list (geyim, saç örtüyü, əlcək, dırnaq, zinət əşyası...). Uyğunsuz bənd → uyğunsuzluq |
| Sahə Yoxlaması | Döşəmə, divar-tavan, qapı-pəncərə, avadanlıq, zərərverici və s. üzrə çek-list |
| Temperatur və Rütubət | Sahə limitləri, ölçmə qeydi; limitdən kənar ölçmə → uyğunsuzluq |
| Kimyəvi Vasitələr | Reyestr, qatılıq, anbar qalığı, mədaxil/məxaric, istifadə müddəti xəbərdarlığı |
| Uyğunsuzluqlar | Düzəldici tədbir, məsul, son tarix, status (Açıq → İcrada → Bağlanıb) |
| Hesabatlar | Dövr üzrə sahə/işçi xülasəsi, CSV (Excel) ixracı, çap/PDF |
| İşçilər və Sahələr, İstifadəçilər | Məlumat kataloqları, hesablar və rollar |

**Rollar:** Administrator (hər şey), Nəzarətçi (plan, təsdiq, yoxlamalar, hesabatlar), İşçi (yalnız özünə təyin olunmuş işlərin icrası və temperatur qeydi).

## Subdomendə quraşdırma

1. Hostinqdə subdomen yaradın (məs. `nezaret.sizinsayt.az`) və document root-u bu qovluğa yönləndirin.
2. `production-control/` qovluğunun içindəkiləri ora yükləyin.
3. `data/` qovluğuna veb serverin yazma icazəsi verin (`chmod 775 data`).
4. Brauzerdə subdomeni açın — ilk dəfə **administrator hesabı yaratma** forması çıxacaq (default parol yoxdur).
5. Əvvəlcə *İşçilər və Sahələr* və *Kimyəvi Vasitələr*-i doldurun, sonra plana tapşırıq əlavə edin.
6. SSL aktivdirsə `config.php`-də `COOKIE_SECURE = true` edin.

Tələblər: PHP 8.1+, `pdo_sqlite` (və ya `pdo_mysql`). Apache üçün `.htaccess` faylları `inc/`, `pages/`, `data/`, `tools/` qovluqlarını bağlayır. **Nginx** istifadə edirsinizsə, bunu əlavə edin:

```
location ~ ^/(inc|pages|data|tools)/ { deny all; }
```

### MySQL istəsəniz
`config.php`-də:
```php
const DB_DSN  = 'mysql:host=localhost;dbname=prod_control;charset=utf8mb4';
const DB_USER = 'istifadeci';
const DB_PASS = 'parol';
```
Cədvəllər ilk açılışda avtomatik yaranır.

### Nümunə məlumatlar (sınaq üçün)
```
php tools/seed-demo.php
```

### Lokal sınaq
```
php -S localhost:8000
```

## Təhlükəsizlik
- Parollar `password_hash()` ilə saxlanılır; ilk admin quraşdırma zamanı yaradılır.
- Bütün formalarda CSRF tokeni, bütün sorğular hazırlanmış (prepared) PDO sorğularıdır, çıxış `htmlspecialchars` ilə.
- 15 dəqiqədə 5 uğursuz girişdən sonra IP bloklanır; 2 saat fəaliyyətsizlikdə sessiya bitir.
- Əsas əməliyyatlar `audit_log` cədvəlinə yazılır.
- Baza faylının (`data/app.sqlite`) mütəmadi ehtiyat nüsxəsini götürün.
