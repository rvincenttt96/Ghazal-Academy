# قوانین دائمی پروژه آموزشگاه غزال (Ghazal Academy)

1. **آپدیت و پوش دائمی روی گیت‌هاب (`rvincenttt96/Ghazal-Academy`):**
   - بعد از هر تغییر در کدهای پنل، حتماً تغییرات را (بدون کامیت کردن فایل‌های حاوی کلید محرمانه) روی ریپوی `rvincenttt96/Ghazal-Academy` کامیت و پوش کن.

2. **استاندارد طراحی UI/UX بر اساس `emilkowalski/skills` (`emil-design-eng`):**
   - برای طراحی تمام صفحات، دکمه‌ها، مودال‌ها و انیمیشن‌ها همیشه استانداردهای `https://github.com/emilkowalski/skills` (`emil-design-eng`) را رعایت کن (`--ease-out: cubic-bezier(0.23, 1, 0.32, 1)`، `:active { transform: scale(0.97) }`، ورود مودال از `scale(0.95)`، `font-variant-numeric: tabular-nums` روی اعداد و تایمرها، و پشتیبانی از `prefers-reduced-motion`).

3. **عدم استفاده از پروکسی سیستم برای سرویس‌های ایرانی:**
   - برای اتصال به سرورهای ایرانی، دایرکت ادمین، زیبال و دامنه‌های `ghazalify.com` هرگز از پروکسی سیستم استفاده نکن (`ProxyHandler({})`).
