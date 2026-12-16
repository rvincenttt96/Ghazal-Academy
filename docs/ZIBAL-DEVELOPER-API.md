# مرجع وب‌سرویس توسعه‌دهندگان زیبال (Zibal Developer API) — آکادمی غزال

## قانون دائمی اتصال و امنیت (مهم — فراموش نشود)
> **هر زمان بخواهیم از API توسعه‌دهندگان زیبال استفاده کنیم، درخواست را از روی سرور ثابت خودتان (`195.28.169.41` / `panel.ghazalify.com`) می‌فرستیم که هیچ‌وقت آی‌پی‌اش عوض نمی‌شود و همیشه بدون مشکل VPN کار می‌کند.**

- **محل ذخیرهٔ امن توکن (`api_key`):** فقط روی سرور در فایل `includes/zibal-config.php` (کلید `'api_key'`).
- **امنیت گیت:** مسیر `/includes/zibal-config.php` در `.gitignore` قفل شده است — **هرگز** توکن یا `zibal-config.php` را در ریپو کامیت نکنید.
- **آی‌پی‌های مجاز ثبت‌شده در پنل زیبال:** `195.28.169.41`، `195.28.169.44`، `185.208.173.17`.
- **احراز هویت وب‌سرویس‌های `api.zibal.ir`:**
  ```http
  Authorization: Bearer <api_key>
  Accept: application/json
  Content-Type: application/json
  ```
- **واحد مبلغ:** تمام وب‌سرویس‌های زیبال بر پایهٔ **ریال** هستند (`تومان × ۱۰`)؛ دیتابیس حسابداری (`ghazali1_Acc`) بر پایهٔ **تومان** است.

---

## دسته‌بندی وب‌سرویس‌های زیبال (`https://api.zibal.ir` و `https://gateway.zibal.ir`)

### ۱. درگاه پرداخت اینترنتی (IPG — `https://gateway.zibal.ir`)
*(احراز هویت با `merchant` — هم‌اکنون در `includes/zibal.php`، `pay.php` و `quick-pay.php` فعال است)*
- `POST /v1/request` — ایجاد درخواست پرداخت و دریافت `trackId` (پشتیبانی از تسهیم / `multiplexingInfos` و کارمزد)
- `GET /start/{trackId}` — هدایت کاربر به صفحه پرداخت بانک
- `POST /v1/verify` — تایید نهایی تراکنش پس از بازگشت کاربر (**الزامی قبل از هر ثبت در `ghazali1_Acc`**)
- `POST /v1/inquiry` — استعلام وضعیت یک `trackId`

### ۲. مدیریت کیف پول (`Wallet` — `https://api.zibal.ir`)
- `GET /v1/wallet/list` — دریافت لیست تمام کیف پول‌ها، شناسه (`id`)، موجودی کل (`balance`) و موجودی قابل برداشت (`withdrawableBalance`) *(تست‌شده زنده از `195.28.169.41` با HTTP 200)*
- `POST /v1/wallet/balance` — استعلام لحظه‌ای موجودی یک کیف پول مشخص (`{"id": <wallet_id>}`)

### ۳. گزارش‌گیری درگاه و تسویه (`Report` & `Checkout` — `https://api.zibal.ir`)
- `POST /v1/gateway/report/transaction` — گزارش جامع تراکنش‌های درگاه پرداخت (برای مغایرت‌گیری خودکار بانک و `ghazali1_Acc`)
- `POST /v1/report/checkout` — گزارش درخواست‌های تسویه و واریزی‌ها
- `GET /ebank/v1/account/checkout/list/` — لیست انتقال‌وجه‌ها و تسویه‌های بانکی شرکتی (بازه زمانی، وضعیت، شماره حساب)

### ۴. تسهیم و ذی‌نفعان (`Sub-Merchant` / `Split` — `https://api.zibal.ir`)
- `POST /v1/subMerchant/create` — تعریف ذی‌نفع/حساب مقصد جدید برای تقسیم خودکار وجوه تراکنش‌ها (مناسب برای تسهیم سهم کتاب، اساتید یا شرکا)

### ۵. وب‌سرویس‌های استعلامی و احراز هویت (`Facility` — `https://api.zibal.ir`)
- `POST /v1/facility/ibanInquiry` — استعلام نام صاحب حساب از روی شماره شبا (`IBAN`) *(عالی برای جلوگیری از واریز اشتباه حقوق اساتید و کادر!)*
- `POST /v1/facility/shahkarInquiry` — استعلام تطابق کد ملی و شماره موبایل (`mobile` + `nationalCode`)
- `POST /v1/facility/nationalCardOcr` — خواندن خودکار اطلاعات کارت ملی از تصویر

---

## مرجع رسمی
- مستندات رسمی زیبال: `https://help.zibal.ir/`
- یادداشت: در زمان ثبت این سند، صفحهٔ `https://help.zibal.ir/` به‌صورت موقت خطای `HTTP 504 Gateway Timeout` برمی‌گرداند؛ پس از بالا آمدن مجدد سایت، در صورت نیاز جزئیات هر اندپوینت تازه به همین فایل اضافه می‌شود.
