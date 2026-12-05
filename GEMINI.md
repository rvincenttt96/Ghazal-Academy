# قوانین دائمی پروژه آموزشگاه غزال (Ghazal Academy)

1. **آپدیت و پوش دائمی روی گیت‌هاب (`rvincenttt96/Ghazal-Academy`):**
   - بعد از هر تغییر در کدهای پنل یا ماژول‌های پنل حسابداری (`accounting-portal/`)، حتماً تغییرات را (بدون کامیت کردن فایل‌های حاوی کلید محرمانه مثل `zibal-config.php`، `rollcall-config.php` یا `config.php`) روی `rvincenttt96/Ghazal-Academy` کامیت و پوش کن.

2. **استاندارد طراحی UI/UX بر اساس `emilkowalski/skills` (`emil-design-eng`) + `omid-io/vibe-ui-suite`:**
   - هرگز از `prompt()`، `confirm()` یا `alert()` خام مرورگر استفاده نکن؛ همیشه مودال اختصاصی با CSS Transition قابل‌وقفه (`scale(0.95) → scale(1)`, `200ms cubic-bezier(0.23, 1, 0.32, 1)`) و Toast شناور به سبک Sonner بساز.
   - تمام دکمه‌ها و چیپ‌ها باید `:active { transform: scale(0.97); }` و تمام اعداد/مبالغ/تایمرها `font-variant-numeric: tabular-nums` داشته باشند و `@media (prefers-reduced-motion: reduce)` رعایت شود.
   - استانداردهای `vibe-ui-suite` (کنتراست WCAG 2.2 AA `>= 4.5:1`، ایزوله‌سازی دوجهته `<bdi>` / `dir="ltr"` برای متن‌های ترکیبی فارسی+انگلیسی/عدد، صفر اسکرول افقی روی موبایل `390px` و آیکون‌های SVG تمیز) را همیشه رعایت کن.

3. **عدم استفاده از پروکسی سیستم برای سرویس‌های ایرانی:**
   - برای اتصال به سرورهای ایرانی، دایرکت ادمین، زیبال و دامنه‌های `ghazalify.com` هرگز از پروکسی سیستم استفاده نکن (`ProxyHandler({})`).

4. **ایمنی حسابداری و زیبال:**
   - `ghazali1_Acc` بر مبنای تومان و زیبال بر مبنای ریال (`× 10`) است؛ هیچ بدهی یا رکوردی قبل از `/v1/verify` ایجاد نشود و جداول آلمانی (`german_students`, `german_salaries`) از انگلیسی جدا بمانند.
