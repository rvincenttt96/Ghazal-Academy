# مستندات جامع یکپارچه‌سازی‌ها، APIها و عملیات فنی آموزشگاه غزال (Ghazal Academy)

> **نکته امنیتی:** این سند به‌صورت کامل روی گیت‌هاب (`rvincenttt96/Ghazal-Academy`، شاخه `education`) نگهداری می‌شود و **هیچ رمز عبور یا کلید API واقعی در آن وجود ندارد**.
> کلیدها و رمزهای واقعی صرفاً در فایل محلی `LOCAL-SECRETS.md` (در ریشه ریپوی لوکال و مسدودشده در `.gitignore`) و فایل‌های کانفیگ روی سرور لایو نگهداری می‌شوند.

---

## ۱. زیرساخت، دامنه‌ها و مسیرهای سرور

| سرویس | دامنه / آدرس | مسیر روی هاست DirectAdmin | دیتابیس اصلی |
|---|---|---|---|
| **پنل آموزشی (دانش‌آموز / استاد / سوپروایزر)** | `https://panel.ghazalify.com` | `/domains/panel.ghazalify.com/public_html` | `ghazali1_panel` |
| **پنل حسابداری (مدیریت / پذیرش)** | `https://acccounting.ghazalify.com` *(توجه: سه حرف `c`)* | `/domains/acccounting.ghazalify.com/public_html` | `ghazali1_Acc` |
| **سایت اصلی (وردپرس)** | `https://ghazalify.com` | `/domains/ghazalify.com/public_html` | وردپرس |
| **مترموست داخلی (Mattermost)** | `https://co.ghazalify.com` | سرویس اختصاصی | — |
| **کنترل‌پنل هاست (DirectAdmin)** | `https://server16e.irwebspace.com:2223` | `CMD_API_FILE_MANAGER` | — |

- **IP خروجی ثابت سرور (برای Whitelist درگاه‌ها و APIها):** `195.28.169.44`
- **نسخه PHP سرور:** PHP 8.1.34 (توجه: توابع `curl_multi_*`، `exec` و `ffmpeg` روی هاست غیرفعال هستند؛ بنابراین تمام پردازش‌های صوتی پیام‌رسان در مرورگر با `lamejs` انجام می‌شود و Web Push با single-cURL کار می‌کند).
- **قانون حیاتی شبکه (عدم استفاده از پروکسی):** برای اتصال از سیستم لوکال به DirectAdmin، دامنه‌های `ghazalify.com`، زیبال (`zibal.ir`)، فراز پیامک (`iranpayamak.com`) و سایر سرویس‌های ایرانی، هرگز از پروکسی سیستم استفاده نکنید (در پایتون همیشه `urllib.request.ProxyHandler({})`).

---

## ۲. نقشه فایل‌های کانفیگ محرمانه روی سرور (Gitignored)

تمام فایل‌های زیر در `.gitignore` قرار دارند و روی گیت‌هاب پوش نمی‌شوند. ساختار هر فایل به شرح زیر است:

### ۲.۱. اتصال دیتابیس پنل آموزشی
- **مسیر روی سرور:** `/domains/panel.ghazalify.com/public_html/includes/db.php`
- **خروجی:** متغیر `$pdo` (اتصال PDO به `ghazali1_panel` با `utf8mb4`).

### ۲.۲. تنظیمات درگاه زیبال
- **مسیر روی سرور:** `/domains/panel.ghazalify.com/public_html/includes/zibal-config.php`
- **قالب ساختار:**
```php
<?php
return [
    'merchant'           => '<ZIBAL_MERCHANT_ID>',
    'sandbox'            => false,
    'mm_url'             => 'https://co.ghazalify.com',
    'mm_bot_token'       => '<MATTERMOST_BOT_TOKEN>',
    'mm_channel_id'      => 'j89n6oqnm78bbew4sgmyeg6nyo', // #zibal-transactions
    'sms_pattern_code'   => 'Oe0yh2ExaG',
    'api_secret'         => '<INTERNAL_PAYLINK_SHARED_SECRET>',
];
```

### ۲.۳. تنظیمات حضورغیاب، پیامک فراز، مترموست و الوکام
- **مسیر روی سرور:** `/domains/panel.ghazalify.com/public_html/includes/rollcall-config.php`
- **کلیدهای اصلی:**
  - `sms`: شامل `url` (`https://api.iranpayamak.com/ws/v1/sms/pattern`)، `api_key` و `sender` (`90008361`)
  - `mattermost_url` و `mattermost_bot_token` و شناسه‌های کانال‌ها
  - `alocom`: اطلاعات اتصال API کلاس آنلاین الوکام (`start_by_admin = 0`، نقش سوپروایزرها `teacher`)

### ۲.۴. تنظیمات هوش مصنوعی لیارا (Coursebooks / Quiz Builder / AI Assistant)
- **مسیر روی سرور:** `/domains/panel.ghazalify.com/public_html/includes/liara-ai-config.php`

### ۲.۵. تنظیمات کتاب‌فروشی
- **مسیر روی سرور:** `/domains/panel.ghazalify.com/public_html/includes/bookstore-config.php`

### ۲.۶. تنظیمات پنل حسابداری و بریج داخلی
- **مسیر روی سرور:** `/domains/acccounting.ghazalify.com/public_html/api/config.php`
- **مسئولیت:** اتصال PDO به `ghazali1_Acc` + کلید اشتراکی ارتباط بین `german-api.php` و `panel.ghazalify.com/api-paylink.php`.

---

## ۳. درگاه پرداخت زیبال (Zibal IPG & Platform API)

مستندات کامل و فایل‌های OpenAPI رسمی در مسیر زیر موجود است:
- [`docs/ZIBAL-DEVELOPER-API.md`](ZIBAL-DEVELOPER-API.md)
- [`docs/zibal-openapi/zibal-ipg-api.json`](zibal-openapi/zibal-ipg-api.json)
- [`docs/zibal-openapi/zibal-platform-api.json`](zibal-openapi/zibal-platform-api.json)

### قوانین ایمنی مالی (غیرقابل‌تخطی)
1. **واحد پول:** دیتابیس `ghazali1_Acc` و `bs_orders` بر مبنای **تومان** و API زیبال بر مبنای **ریال** (`تومان × 10`) است.
2. **فقط-خواندنی قبل از تایید:** تمام صفحات پرداخت (`pay.php`، `quick-pay.php`، `book-pay.php`) تا پیش از تایید قطعی `POST /v1/verify` زیبال (`result === 100` یا `201` و `status === 1` و تطابق دقیق مبلغ ریالی) هیچ تغییری در `ghazali1_Acc` یا `bs_orders` ایجاد نمی‌کنند.
3. **جلوگیری از Implicit Commit در MySQL:** در تمام کالبک‌های زیبال (`bookstore-callback.php`، `quick-pay-callback.php`، `book-pay-callback.php`)، توابع DDL مثل `bs_ensure_schema($pdo)` باید **پیش از** `$pdo->beginTransaction()` اجرا شوند و `$pdo->commit()` با `if ($pdo->inTransaction())` محافظت شود.
4. **جداسازی دپارتمان آلمانی:** داده‌های آلمانی در جداول مستقل (`german_students`، `german_receipts`، `german_salaries`) نگهداری می‌شوند تا تداخلی با انگلیسی و الوکام نداشته باشند.

### مسیرهای پرداخت آنلاین
| فلو | صفحه ورود عمومی | کالبک تایید زیبال | کاربرد |
|---|---|---|---|
| **لینک پرداخت شهریه (تکی/تجمیعی)** | `panel.ghazalify.com/pay.php?c=<token>` | `panel.ghazalify.com/pay-callback.php` | ارسال لینک شهریه از پنل حسابداری |
| **پرداخت سریع اولیا (شهریه + تیک اختیاری کتاب)** | `panel.ghazalify.com/quick-pay.php` | `panel.ghazalify.com/quick-pay-callback.php` | پرداخت با کد پرونده + موبایل (با نگاشت خودکار سطوح `CE1`/`CPI1`/... در `includes/quick-pay-lib.php`) |
| **سفارش کتاب داخل پنل دانش‌آموز** | `panel.ghazalify.com/dashboard/student/bookstore.php` | `panel.ghazalify.com/dashboard/student/bookstore-callback.php` | خرید مستقیم کتاب از پنل دانش‌آموز |
| **لینک پرداخت دستی کتاب (پذیرش/مدیریت)** | `panel.ghazalify.com/book-pay.php?t=<token>` | `panel.ghazalify.com/book-pay-callback.php` | ساخت لینک از دکمه «ارسال لینک پرداخت کتاب» در `accounting-portal/bookstore-mgmt.js` (جدول `zibal_book_paylinks`) |

---

## ۴. سرویس پیامک فراز (IranPayamak) و پترن‌های فعال

- **Base URL:** `https://api.iranpayamak.com/ws/v1`
- **Endpoint ارسال پترن:** `POST https://api.iranpayamak.com/ws/v1/sms/pattern`
- **Header احراز هویت:** `Api-Key: <FARAZ_API_KEY>`
- **سرشماره ارسال:** `90008361`
- **فایل پیاده‌سازی:** `includes/sms.php` (همراه با نرمال‌ساز شماره `sms_normalize_phone()` و ثبت خودکار در جدول `sms_manual_logs`).

### جدول پترن‌های ثبت‌شده و متغیرهای دقیق
| کد پترن | شناسه (ID) | کاربرد | متغیرها (دقیق) | فایل استفاده‌کننده |
|---|---|---|---|---|
| `Oe0yh2ExaG` | — | لینک پرداخت آنلاین شهریه | `name` (<=30)، `term` (<=25)، `amount` (<=25)، `code` (<=20) | `api-paylink.php` |
| `iToBiE58Zc` | — | یادآوری سفارش کتاب ترم جدید | `name` (<=30)، `level` (<=25) | `api-paylink.php` (`send_book_sms`) |
| `CntlvHGzwh` | `240397` | ارسال کد ۵ رقمی تحویل کتاب پس از پرداخت موفق | `name`، `package`، `code` | `includes/bookstore-internal.php` (`bs_send_pickup_code_sms`) با Fallback پیامک ساده |
| `cyedV1fZDy` | — | یادآوری QC / رول‌کال / تکالیف معوق به اساتید | `name`، `item`، `class` | `includes/sms.php` (`qc_sms_alerts_log`، بازه ۰۸:۰۰ تا ۲۲:۳۰) |

---

## ۵. کتاب‌فروشی و انبار مرکزی (Bookstore)

- **بک‌اند مرکزی:** `includes/bookstore-internal.php` و `includes/bookstore.php`
- **اندپوینت مدیریت (از حسابداری):** `accounting-portal/german-api.php?action=bs_admin` → فوروارد امن به `panel.ghazalify.com/api-paylink.php` (`action=bookstore_admin`)
- **فرانت‌اند پنل حسابداری:** `accounting-portal/bookstore-mgmt.js` (لودشده از `accounting-portal/login.js`)
- **جداول دیتابیس (`ghazali1_panel`):**
  - `bs_books`: کاتالوگ کتاب‌ها، قیمت خرید/فروش و موجودی انبار
  - `bs_orders`: سفارش‌های تاییدشده (اقلام در ستون `items_json`، کد تحویل ۵ رقمی در `pickup_code`)
  - `bs_stock_logs`: تاریخچه تغییرات موجودی انبار
  - `zibal_book_paylinks`: لینک‌های پرداخت دستی کتاب (قبل از پرداخت هیچ رکوردی در `bs_orders` ایجاد نمی‌شود)
- **اکشن‌های مهم `bs_admin` (`sub`):**
  - `dashboard`، `verify_code`، `deliver_manual`، `return_order`، `walkin_order`، `create_book_paylink`، `adjust_stock`، `save_book`، `save_package`، `delete_package`، `mark_ordered`، `mark_arrived`، `next_term_forecast`، `send_book_sms`، `sync_prices`.

---

## ۶. پیام‌رسان داخلی (Messenger v6) و نوتیفیکیشن وب

- **فایل‌های اصلی:**
  - فرانت‌اند مشترک: `assets/js/messages/messenger.js`، `assets/css/messages/messenger.css`
  - Service Worker پوش: `sw-messages.js`
  - کتابخانه کدگذاری MP3 در مرورگر: `assets/js/vendor/lame.min.js`
  - بک‌اند و API: `includes/messages/` (`schema.php`، `api.php`، `media-serve.php`، `web-push.php`)
  - صفحات هر سه نقش: `dashboard/{supervisor,teacher,student}/messages.php` و `message-media.php`
- **ویژگی‌های کلیدی معماری:**
  - ضبط ویس در مرورگر و تبدیل مستقیم به MP3 برای پخش یکپارچه در iOS/Android/Desktop + سرو فایل با HTTP 206 Range Request در `media-serve.php`.
  - مدیریت نشست و دستگاه‌ها (`device_key`، `device_list`، `device_revoke`) و حذف خودکار subscription هنگام خروج (Logout) + سرکوب پوش برای دستگاه فعال ظرف ۳۰ ثانیه گذشته.
  - چیدمان فول‌اسکرین موبایل با `visualViewport`، پشتیبانی دکمه Back (`popstate`)، منوی `+` و Bottom Sheet اکشن پیام‌ها.

---

## ۷. راهنمای دیپلوی استاندارد روی DirectAdmin

1. **برای فایل‌های موجود:** از `CMD_API_FILE_MANAGER` با `action=edit` و پارامترهای `path=<remote_dir>`، `filename=<basename>` و `text=<utf8_content>` استفاده کنید تا بازنویسی ۱۰۰٪ تضمین شود.
2. **برای فایل‌های کاملاً جدید:** ابتدا `action=upload` (یا `action=file` و سپس `action=edit`) اجرا شود.
3. **کش مرورگر (Cache-Busting):** پس از ویرایش JS/CSS در پنل حسابداری، پارامتر `?v=` را در `accounting-portal/login.js` و در صورت نیاز `accounting-portal/index.html` افزایش دهید.
4. **چک‌لیست پیش از پایان هر تسک:**
   - تست سینتکس JS با `node --check` و تست HTTP `200` صفحات لایو
   - اجرای `git status` برای اطمینان از عدم حضور فایل‌های محرمانه
   - کامیت و پوش فوری روی `origin education` (`git@github.com:rvincenttt96/Ghazal-Academy.git`)
