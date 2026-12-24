# Quraşdırma təlimatı

## Nə lazımdır

- PHP 8.2 və ya yeni. Əlavələr: `pdo_mysql`, `mbstring`, `gd` (WebP ilə), `fileinfo`, `dom`, `sodium`, `curl`, `zip`
- MySQL 8 və ya MariaDB 10.6+
- Apache (`mod_rewrite` ilə) və ya Nginx
- Ən azı 5 GB disk: köhnə saytın faylları 460 MB-dır, dörd həftəlik fayl nüsxəsi də eyni diskdə saxlanır
- HTTPS sertifikatı (Let's Encrypt kifayətdir)

## Əvvəlcə: köhnə saytı saxlayın

1. Köhnə WordPress saytının tam nüsxəsini (baza və fayllar) çıxarıb kənarda saxlayın.
2. Yeni saytı əvvəlcə müvəqqəti ünvanda qurun, məsələn `yeni.dqd.az`. Domeni ən sonda keçirin.

## cPanel və ya adi hostinq

1. **MySQL Databases** bölməsində boş baza və istifadəçi yaradın, istifadəçiyə bütün icazələri verin.
2. Arxivi yeni qovluğa açın, məsələn `/home/hesab/dqd`.
3. Subdomenin kök qovluğunu (Document Root) `/home/hesab/dqd/public` seçin. Kökü dəyişmək olmursa, arxivi birbaşa kök qovluğa açın: `.htaccess` istəkləri özü `public/` qovluğuna yönəldir.
4. Brauzerdə saytı açın. Quraşdırma səhifəsi çıxacaq: bazanın məlumatlarını, super adminin adını, e-poçtunu və parolunu yazıb **Quraşdır** düyməsini basın.
5. `https://ünvan/cp` səhifəsindən panelə daxil olun.

Quraşdırma səhifəsi `config.php` yaranandan sonra özü bağlanır. Faylları serverə qoyan kimi quraşdırmanı bitirin: ona qədər səhifə hamıya açıqdır.

### Əmr sətri ilə

```bash
php bin/install.php --db=BAZA --user=ISTIFADECI --pass=PAROL --name="Ad Soyad" --email=siz@domen.az --admin-pass=PANEL_PAROLU
```

## Böyük faylları köçürün

Arxivdə məqalə PDF-ləri və şəkillər var. Sayların bütöv PDF-ləri və sertifikatlar (105 fayl) köhnə saytdan köçürülür:

- paneldə **Fayllar → Köçürməyə başla**, və ya
- serverdə:

```bash
php bin/import-files.php
```

**Bunu domeni keçirməzdən əvvəl bitirin.** Domen yeni serverə yönələndən sonra köhnə ünvandakı fayllar əlçatan olmayacaq. Paneldə “Bütün fayllar bu serverdədir” yazılmalıdır.

Yeni sayt köhnə WordPress ilə eyni serverdədirsə, quraşdırmada köhnə `wp-content/uploads` qovluğunun tam yolunu yazın, fayllar internetsiz köçəcək.

## Gündəlik ehtiyat nüsxə

cPanel → **Cron Jobs** bölməsinə əlavə edin (hər gecə 03:30):

```
30 3 * * * php /home/hesab/dqd/bin/cron.php
```

Baza hər gün nüsxələnir və 30 gün saxlanır. Fayllar həftədə bir dəfə nüsxələnir, son 4 nüsxə qalır. Nüsxələr `storage/backups` qovluğundadır; onları vaxtaşırı paneldən öz kompüterinizə də yükləyin.

## Bərpa

```bash
php bin/restore.php storage/backups/db-TARIX.sql.gz --beli
```

Cari baza nüsxə ilə əvəz olunur. Baza tam boş olsa da işləyir. Nüsxə yarımçıqdırsa, bazaya toxunulmur.

Faylları qaytarmaq üçün `files-….zip` arxivindəki `files` qovluğunu `storage/` içinə açın. Arxivdə `config.php` də var. Server tam itibsə: proqramın fayllarını yükləyin, arxivdəki `config.php`-ni kök qovluğa qoyun (bazanın yeni məlumatlarını yazın), sonra bazanı bərpa edin.

`config.php` içindəki `key` dəyərini dəyişməyin: SMTP parolu və iki mərhələli giriş açarları onunla şifrələnib.

## Domeni keçirmək

1. Paneldə **Fayllar**, **Parametrlər** və bir neçə səhifəni yoxlayın.
2. **Parametrlər** bölməsində SMTP məlumatlarını yazıb özünüzə yoxlama məktubu göndərin.
3. Domeni yeni serverə (və ya yeni qovluğa) yönəldin və HTTPS sertifikatını qurun.
4. `config.php` faylına `'force_https' => true,` sətrini əlavə edin.
5. Köhnə bir neçə keçidi açın, məsələn `/jurnal/`: yeni səhifəyə yönəlməlidir.
6. Google Search Console-da `https://dqd.az/sitemap.xml` ünvanını göndərin.

## Nginx

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name dqd.az www.dqd.az;
    root /var/www/dqd/public;
    client_max_body_size 110m;

    location /assets/ { expires 1y; add_header Cache-Control "public, immutable"; }
    location / { rewrite ^ /index.php last; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_read_timeout 300;
    }
}
```

`root` mütləq `public` qovluğu olmalıdır: Nginx `.htaccess` fayllarını oxumur.

## Problem olsa

| Nə görünür | Səbəb |
|---|---|
| “Serverdə bunlar çatışmır” | Hostinqin panelindən (Select PHP Version) göstərilən əlavəni açın |
| Bütün səhifələr 404 və ya 500 | `mod_rewrite` bağlıdır |
| Fayl yüklənmir | **Fayllar** bölməsindəki limitə baxın. `public/.user.ini` onu 100 MB edir, hostinq icazə vermirsə, dəstəyə yazın |
| “Xəta baş verdi” | `storage/logs/` qovluğundakı son fayla baxın |

## Qovluqlar

| Qovluq | Nə var |
|---|---|
| `public/` | Brauzerə açıq yeganə qovluq: `index.php` və `assets/` |
| `app/` | Proqram; `app/cp/` panelin bölmələri, `app/lang.txt` dörd dilin lüğəti |
| `templates/` | Saytın səhifə şablonları |
| `db/schema.sql` | Bazanın sxemi |
| `seed/` | Köhnə saytdan yığılmış məzmun, quraşdırmada bazaya yazılır |
| `storage/` | Yüklənən fayllar, keş, nüsxələr, jurnal qeydləri |

## Bazanın sxemi

Hər məzmunun əsas cədvəli və `_translations` cədvəli var: dil əlavə etmək üçün sütun dəyişmir.

| Cədvəllər | Məzmun |
|---|---|
| `journals`, `sections`, `issues` | Jurnallar, bölmələr, saylar. Bir jurnalda cild + say təkrarlana bilməz |
| `articles`, `article_translations`, `authors`, `article_authors` | Məqalələr, dillər üzrə başlıq/xülasə/PDF, müəlliflər və sırası |
| `posts`, `post_translations` | Xəbər, elan, köşə, kitab, sertifikat, xüsusi nəşr |
| `pages`, `board_groups`, `board_members`, `menu_items` | Səhifələr, redaksiya heyəti, menyular |
| `submissions`, `messages` | Göndərilən məqalələr, əlaqə mesajları və anketlər |
| `files`, `file_aliases`, `redirects` | Fayllar, köhnə fayl ünvanları, 301 yönləndirmələr |
| `users`, `login_attempts`, `password_resets`, `audit_log` | Hesablar, giriş qorunması, dəyişikliklərin tarixçəsi |
| `settings`, `languages`, `ui_strings`, `stats` | Parametrlər, dillər, dəyişdirilmiş mətnlər, baxışlar |

`deleted_at` dolu olan sətir zibil qutusundadır.

## Elmi bazalar üçün ünvanlar

- Google Scholar: hər məqalədə `citation_*` teqləri
- OAI-PMH: `/oai?verb=Identify`
- Crossref: paneldə sayın səhifəsindəki **Crossref XML** (əvvəlcə Parametrlərdə təqdim edənin adını yazın)
- `/sitemap.xml`, `/robots.txt`
