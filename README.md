# آموزشگاه زبان غزال — مخزن رسمی (`Ghazal-Academy`)

> **برنچ فعال و مرجع اصلی (`Single Source of Truth`):** [**`education`**](https://github.com/rvincenttt96/Ghazal-Academy/tree/education)
> تمام کدهای زندهٔ پنل آموزشی، پنل حسابداری، کدهای اختصاصی سایت اصلی و اپلیکیشن موبایل در برنچ **`education`** نگهداری و با GitHub Actions به‌صورت خودکار روی DirectAdmin دیپلوی می‌شوند.

---

## نقشه پوشه‌ها و استقرار خودکار (برنچ `education`)

| پوشه / مسیر در `education` | سامانه / دامین هدف | مسیر روی سرور DirectAdmin | دیپلوی خودکار |
|---|---|---|---|
| ریشه (`dashboard/`, `includes/`, `api/`, `assets/`, ...) | **پنل آموزشی** (`panel.ghazalify.com`) | `/domains/panel.ghazalify.com/public_html/` | ✅ خودکار |
| `accounting-portal/` | **پنل حسابداری** (`acccounting.ghazalify.com`) | `/domains/acccounting.ghazalify.com/public_html/` | ✅ خودکار |
| `website/mu-plugins/` | **کد اختصاصی سایت وردپرس** (`ghazalify.com`) | `/domains/ghazalify.com/public_html/wp-content/mu-plugins/` | ✅ خودکار |
| `website/llms.txt` | **فایل GEO / هوش مصنوعی سایت** (`ghazalify.com/llms.txt`) | `/domains/ghazalify.com/public_html/llms.txt` | ✅ خودکار |
| `website/SEO-WORKFLOW.md` | نقشه کلمات کلیدی و گردش کار سئو | — (مستند داخلی) | Skip |
| `mobile-app/` | **اپلیکیشن موبایل (Expo)** + `mobile-app/roadmap.md` | — (بیلد اندروید / iOS) | Skip |

---

## وضعیت برنچ‌های دیگر (آرشیو)

- برنچ‌های `wordpress`، `accounting`، `bookstore`، `chat`، `announcement` و `pro` **آرشیو تاریخی/قدیمی** هستند و نباید روی آن‌ها توسعه انجام شود.
- برای شروع کار، همیشه از برنچ **`education`** پول بگیرید:
  ```bash
  git checkout education
  git pull origin education
  ```
- **امنیت:** فایل‌های کانفیگ و کلیدهای محرمانه (`db.php`، `zibal-config.php`، `rollcall-config.php`، `ghazal-sms-config.php`، `LOCAL-SECRETS.md`) هرگز در گیت کامیت نمی‌شوند و فقط روی سرور لایو قرار دارند.

- **راهنمای روش کار تیمی (پوش مستقیم vs برنچ/PR):** [`CONTRIBUTING.md`](CONTRIBUTING.md)
