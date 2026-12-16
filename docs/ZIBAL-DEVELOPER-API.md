# مرجع کامل وب‌سرویس توسعه‌دهندگان زیبال (Zibal Official OpenAPI) — آکادمی غزال

> **قانون دائمی اتصال (مهم — فراموش نشود):**
> **هر زمان بخواهیم از API توسعه‌دهندگان زیبال استفاده کنیم، درخواست را از روی سرور ثابت خودتان (`195.28.169.41` / `panel.ghazalify.com`) می‌فرستیم که هیچ‌وقت آی‌پی‌اش عوض نمی‌شود و همیشه بدون مشکل VPN کار می‌کند.**

- **فایل‌های رسمی OpenAPI ذخیره‌شده در همین ریپو:**
  - `docs/zibal-openapi/zibal-platform-api.json` — پلتفرم جامع پرداختی زیبال (`https://api.zibal.ir` — ۱۲ اندپوینت)
  - `docs/zibal-openapi/zibal-ipg-api.json` — درگاه پرداخت اینترنتی زیبال (`https://gateway.zibal.ir` — ۶ اندپوینت)
- **محل ذخیرهٔ امن توکن (`api_key`):** فقط روی سرور در `includes/zibal-config.php` (کلید `'api_key'` — قفل‌شده در `.gitignore`، هرگز کامیت نشود).
- **آی‌پی‌های مجاز ثبت‌شده:** `195.28.169.41`، `195.28.169.44`، `185.208.173.17`.
- **احراز هویت `api.zibal.ir`:** هدر `Authorization: Bearer <api_key>`
- **واحد مبلغ:** تمام وب‌سرویس‌های زیبال بر پایهٔ **ریال** هستند (`تومان × ۱۰`)؛ دیتابیس حسابداری (`ghazali1_Acc`) بر پایهٔ **تومان** است.

---

## بخش ۱: پلتفرم جامع پرداختی زیبال (`https://api.zibal.ir` — ۱۲ اندپوینت)

### ۱. کیف پول (`Wallet`)
| متد و مسیر | توضیح | پارامترهای اصلی |
| :--- | :--- | :--- |
| `GET /v1/wallet/list` | لیست تمام کیف پول‌ها، شناسه (`id`)، موجودی و قابل برداشت | بدون پارامتر *(تست‌شده زنده با HTTP 200)* |
| `POST /v1/wallet/balance` | دریافت موجودی لحظه‌ای یک کیف پول | الزامی: `id` |

### ۲. گزارشات درگاه و تسویه (`Reports`)
| متد و مسیر | توضیح | پارامترهای اصلی |
| :--- | :--- | :--- |
| `POST /v1/gateway/report/transaction` | گزارش تراکنش‌های درگاه پرداخت (مغایرت‌گیری با حسابداری) | الزامی: `merchantId` · اختیاری: `fromDate`, `toDate`, `page`, `size`, `trackId`, `status`, `orderId`, `mobile`, `verbose` |
| `POST /v1/report/checkout` | گزارش تسویه‌های انجام‌شده به حساب بانکی | اختیاری: `fromDate`, `toDate`, `page`, `size`, `subMerchants`, `transactionTrackId`, `verbose` |
| `POST /v1/report/checkout/queue` | مشاهدهٔ صف تسویه (مبالغ در انتظار واریز به بانک) | اختیاری: `subMerchants`, `verbose` |
| `POST /v1/report/checkout/inquire` | استعلام وضعیت یک تسویه مشخص | الزامی: `walletId` · اختیاری: `checkoutRequestId`, `uniqueCode` |

### ۳. استرداد خودکار وجه (`Refund`)
| متد و مسیر | توضیح | پارامترهای اصلی |
| :--- | :--- | :--- |
| `POST /v1/account/refund` | استرداد کامل یا جزئی وجه یک تراکنش (برای انصراف یا مرجوعی کتاب) | الزامی: `trackId`, `accountId` · اختیاری: `amount`, `tryReverse`, `cardNumber`, `description` |
| `POST /v1/account/refund/inquiry` | استعلام وضعیت یک استرداد | `refundId` یا `transactionTrackId` |
| `POST /v1/account/refund/list` | لیست و گزارش کل استردادها | `status`, `type`, `page`, `size`, `fromDate`, `toDate` |

### ۴. ذی‌نفع‌ها و تسهیم (`Sub-Merchants`)
| متد و مسیر | توضیح | پارامترهای اصلی |
| :--- | :--- | :--- |
| `POST /v1/subMerchant/create` | تعریف ذی‌نفع جدید (شماره شبا و نام) برای تقسیم خودکار پول | الزامی: `bankAccount`, `name` · اختیاری: `callbackUrl` |
| `POST /v1/subMerchant/list` | لیست ذی‌نفع‌های ثبت‌شده | `subMerchant`, `page`, `size` |
| `POST /v1/subMerchant/edit` | ویرایش اطلاعات ذی‌نفع | الزامی: `id`, `bankAccount`, `name` · اختیاری: `callbackUrl` |

---

## بخش ۲: درگاه پرداخت اینترنتی زیبال (`https://gateway.zibal.ir` — ۶ اندپوینت)
*(احراز هویت با `merchant` — هم‌اکنون در `includes/zibal.php`، `pay.php` و `quick-pay.php` فعال است)*

| متد و مسیر | توضیح | پارامترهای اصلی |
| :--- | :--- | :--- |
| `POST /v1/request` | ایجاد تراکنش و دریافت `trackId` | الزامی: `merchant`, `amount`, `callbackUrl` · اختیاری: `description`, `orderId`, `mobile`, `allowedCards`, `nationalCode`, `checkMobileWithCard`, `percentMode`, `multiplexingInfos` |
| `GET /start/{trackId}` | هدایت پرداخت‌کننده به صفحه شاپرک | `trackId` در URL |
| `POST /v1/verify` | تایید نهایی تراکنش (**الزامی قبل از ثبت در `ghazali1_Acc`**) | الزامی: `merchant`, `trackId` |
| `POST /v1/inquiry` | استعلام وضعیت تراکنش | الزامی: `merchant`, `trackId` |
| `POST /request/lazy` | ایجاد تراکنش با متد Lazy | مشابه `/v1/request` |
| `POST /verify` | تایید تراکنش Lazy | الزامی: `merchant`, `trackId` |
