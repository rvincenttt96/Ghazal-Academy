<?php
/**
 * Plugin Name: Ghazal SEO
 * Description: Technical SEO for ghazalify.com only — meta, H1, redirects, local landing, schema, weekly re-apply and health checks.
 * Version: 1.8.1
 *
 * Copy to wp-content/mu-plugins/ghazal-seo.php (must-use, always on).
 */
defined('ABSPATH') || exit;

define('GHAZAL_SEO_VERSION', '1.8.1');
define('GHAZAL_SEO_LAT', 35.5918532);
define('GHAZAL_SEO_LNG', 51.441333);

function ghazal_seo_h1_map() {
    return [
        9977 => 'دوره TTC آموزشگاه زبان غزال',
        9729 => 'دوره حضوری زبان در شهرری',
        10103 => 'کلاس آنلاین زبان انگلیسی و آلمانی',
        7713 => 'مدرسه زبان غزال (Ghazal School)',
        7 => 'فروشگاه کتاب آموزشگاه زبان غزال',
        6259 => 'کتابخانه غزال',
        7196 => 'تقویم آموزشی آموزشگاه زبان غزال',
        6692 => 'پکیج آموزشی اختصاصی غزال',
        6482 => 'کتاب Teen2Teen برای نوجوانان',
        6501 => 'کتاب Top Notch',
        6431 => 'کتاب Let’s Go برای کودکان',
        6507 => 'کتاب Summit',
        8193 => 'کتاب Starten Wir',
        6522 => 'فایل صوتی Ready for FCE، Ready for CAE و Mindset',
        10204 => 'دوره چهارم TTC آموزشگاه زبان غزال',
        8047 => 'نظرسنجی زبان‌آموزان آموزشگاه غزال',
        6194 => 'غزال تکنیک',
    ];
}

function ghazal_seo_hide_theme_h1_ids() {
    return [10103, 6482, 6501, 6431, 6507, 8193, 6522, 10204, 8047, 6194];
}

function ghazal_seo_expired_event_ids() {
    return [
        6983, // کارگاه پاییز ۱۴۰۱
        6964, // کارگاه زمستان ۱۴۰۱
        7002, // کارگاه بهار ۱۴۰۲
        7010, // کارگاه پاییز ۱۴۰۲
        7467, // کارگاه بهار ۱۴۰۳
        7663, // اردو تابستانه
        7990, // روز معلم
        7699, // هم‌نشینی اولیا
        6998, // دورهمی اساتید
        9486, // ایونت تابستانی ۱۴۰۴
        9485, // دورهمی خانواده غزال ۱۴۰۴
    ];
}

function ghazal_seo_book_intro_html($post_id) {
    $post_id = (int) $post_id;
    $placement = esc_url(home_url('/تعیین-سطح/'));
    $english = esc_url(home_url('/kelas-english-shahrrey/'));
    $german = esc_url(home_url('/kelas-almani-shahrrey/'));
    $school = esc_url(home_url('/ghazal-school/'));
    $teens = esc_url(home_url('/teen-english-shahrrey-guide/'));
    $library = esc_url(home_url('/ghazal-library/'));
    $ielts = esc_url(home_url('/connectivity-to-ielts-roadmap/'));
    $ttc = esc_url(home_url('/course-ttc/'));
    $intros = [
        6482 => '<div class="ghazal-seo-book-intro"><p>این صفحه فایل کتاب، صوت و ویدیوی Teen2Teen را برای زبان‌آموزان آموزشگاه غزال نگه می‌دارد. مجموعه برای نوجوانان طراحی شده و دانلود هر سطح جداست. اگر سطح زبان‌آموز هنوز مشخص نیست، ابتدا <a href="' . $placement . '">تعیین سطح</a> انجام شود. توضیح کلاس نوجوانان در <a href="' . $english . '">کلاس زبان انگلیسی شهرری</a> آمده و راهنمای انتخاب کلاس در <a href="' . $teens . '">راهنمای والدین</a> است.</p></div>',
        6501 => '<div class="ghazal-seo-book-intro"><p>این صفحه فایل کتاب، صوت و ویدیوی Top Notch را از سطح A و B تا سطح ۳ نگه می‌دارد. فایل‌ها برای مرور درس و تمرین شنیداری زبان‌آموزان است. مسیر کلاس بزرگسال و نوجوان در <a href="' . $english . '">کلاس زبان انگلیسی شهرری</a> توضیح داده شده و شروع کلاس بعد از <a href="' . $placement . '">تعیین سطح</a> است. فهرست بقیه منابع در <a href="' . $library . '">کتابخانه غزال</a> قرار دارد.</p></div>',
        6431 => '<div class="ghazal-seo-book-intro"><p>این صفحه فایل‌های Let’s Begin و Let’s Go را برای زبان‌آموزان کودک نگه می‌دارد. هر سطح لینک کتاب، صوت یا ویدیوی خودش را دارد. کلاس کودک با متد فونیکس در <a href="' . $school . '">مدرسه زبان غزال</a> برگزار می‌شود. اگر نمی‌دانید کودک از کدام سطح شروع کند، <a href="' . $placement . '">تعیین سطح</a> مسیر را مشخص می‌کند.</p></div>',
        6507 => '<div class="ghazal-seo-book-intro"><p>این صفحه فایل صوتی و ویدیوی Summit 1 و Summit 2 را نگه می‌دارد. این مجموعه برای سطح‌های بالاتر بزرگسال است. فایل هر بخش جدا دانلود می‌شود. برای اینکه معلوم شود زبان‌آموز در این سطح هست یا نه، <a href="' . $placement . '">تعیین سطح</a> انجام شود. برنامه کلاس در <a href="' . $english . '">کلاس زبان انگلیسی شهرری</a> آمده است.</p></div>',
        8193 => '<div class="ghazal-seo-book-intro"><p>این صفحه فایل Starten Wir را برای سطح‌های A1 و A2 زبان آلمانی نگه می‌دارد. دانلود هر سطح جداست و برای مرور درس زبان‌آموزان استفاده می‌شود. برنامه کلاس آلمانی از مبتدی تا B2 در <a href="' . $german . '">کلاس آلمانی شهرری</a> توضیح داده شده است. تعیین سطح آلمانی هم از صفحه <a href="' . $placement . '">تعیین سطح</a> انجام می‌شود.</p></div>',
        6522 => '<div class="ghazal-seo-book-intro"><p>این صفحه فایل صوتی Ready for FCE، Ready for CAE و Mindset را برای زبان‌آموزان آموزشگاه غزال نگه می‌دارد. این منابع مربوط به آمادگی آزمون‌های کمبریج و آیلتس است. اگر سطح زبان‌آموز هنوز مشخص نیست، ابتدا <a href="' . $placement . '">تعیین سطح</a> انجام شود. آمادگی FCE و CAE در <a href="' . $english . '">کلاس زبان انگلیسی شهرری</a> آمده و مسیر آیلتس در <a href="' . $ielts . '">نقشه راه آیلتس</a> توضیح داده شده است. فهرست بقیه منابع در <a href="' . $library . '">کتابخانه غزال</a> قرار دارد.</p></div>',
        10204 => '<div class="ghazal-seo-book-intro"><p>این صفحه دوره چهارم تربیت مدرس TTC آموزشگاه زبان غزال را معرفی می‌کند. دوره ۶۰ ساعت است و به‌صورت حضوری برگزار می‌شود. پیش‌نیاز ورود سطح Advanced است. معرفی کلی دوره در <a href="' . $ttc . '">دوره TTC</a> آمده است. اگر سطح زبان هنوز مشخص نیست، ابتدا <a href="' . $placement . '">تعیین سطح</a> انجام شود.</p></div>',
        8047 => '<div class="ghazal-seo-book-intro"><p>این نظرسنجی برای زبان‌آموزان آموزشگاه زبان غزال است تا کیفیت کلاس‌ها بررسی شود. پاسخ‌ها محرمانه و ناشناس بررسی می‌شوند و فقط برای بهبود آموزش استفاده می‌شوند.</p></div>',
        6194 => '<div class="ghazal-seo-book-intro"><p>غزال تکنیک روش‌های تقویت مهارت‌های Speaking، Reading، Writing و Listening را برای زبان‌آموز، اولیا و مدرس جمع کرده است. هر بخش به پرسش‌های همان گروه پاسخ می‌دهد.</p></div>',
    ];
    return $intros[$post_id] ?? '';
}

function ghazal_seo_prepend_book_intro($content) {
    $id = (int) get_the_ID();
    $content = (string) $content;
    if ($id === 8193) {
        $content = str_replace('Audio + Summit TV', 'صوت و ویدیو', $content);
    }
    if ($id === 6522) {
        $content = str_replace(['Ready for fce', 'Reday for cae'], ['Ready for FCE', 'Ready for CAE'], $content);
    }
    $intro = ghazal_seo_book_intro_html($id);
    if ($intro === '' || strpos($content, 'ghazal-seo-book-intro') !== false) {
        return $content;
    }
    return $intro . $content;
}

function ghazal_seo_meta_map() {
    return [
        9977 => [
            'title' => 'دوره TTC تربیت مدرس زبان در شهرری | آموزش عملی تدریس در غزال',
            'description' => 'دوره عملی تربیت مدرس زبان انگلیسی (TTC) در شهرری با کارگاه‌های واقعی تدریس، بازخورد اساتید مجرب و فرصت همکاری با آموزشگاه زبان غزال. همین امروز مشاوره بگیرید.',
            'focus' => 'دوره TTC,تربیت مدرس زبان شهرری,آموزشگاه زبان غزال',
        ],
        9729 => [
            'title' => 'کلاس حضوری زبان انگلیسی و آلمانی در شهرری | آموزشگاه زبان غزال',
            'description' => 'کلاس حضوری زبان انگلیسی و آلمانی در شهرری (خیابان ۲۴ متری، شیرمحمدی پلاک ۱۴)؛ تعیین سطح تخصصی، کلاس‌های کم‌جمعیت و پشتیبانی آموزشی منظم.',
            'focus' => 'کلاس حضوری زبان شهرری,آموزشگاه زبان شهرری',
        ],
        10103 => [
            'title' => 'کلاس آنلاین زبان انگلیسی و آلمانی | آموزشگاه زبان غزال',
            'description' => 'کلاس آنلاین زنده انگلیسی (Connectivity و Wider World) و آلمانی (A1 تا B2) با پنل اختصاصی کارنامه، آزمون، تکلیف و پشتیبانی مستقیم استاد.',
            'focus' => 'کلاس آنلاین زبان,دوره آنلاین زبان انگلیسی و آلمانی',
        ],
        7713 => [
            'title' => 'کلاس زبان و فونیکس کودکان در شهرری | مدرسه زبان غزال',
            'description' => 'آموزش زبان انگلیسی کودکان در شهرری با متد فونیکس (Phonics) و کتاب Let\'s Go در محیطی شاد و جدا از کلاس بزرگسالان. مشاوره و تعیین سطح تخصصی در غزال.',
            'focus' => 'فونیکس کودکان شهرری,کلاس زبان کودکان شهرری',
        ],
        7 => [
            'title' => 'خرید کتاب زبان | فروشگاه آموزشگاه غزال',
            'description' => 'خرید کتاب و پکیج آموزشی دوره‌های انگلیسی و آلمانی آموزشگاه زبان غزال در شهرری؛ قیمت به‌روز و تهیه از خود آموزشگاه.',
            'focus' => 'خرید کتاب زبان,فروشگاه آموزشگاه غزال',
        ],
        6143 => [
            'title' => 'تعیین سطح زبان انگلیسی و آلمانی (حضوری و آنلاین) | آموزشگاه غزال شهرری',
            'description' => 'تعیین سطح تخصصی زبان انگلیسی و آلمانی (حضوری در شهرری یا آنلاین زنده) در ۱۵ تا ۲۰ دقیقه با مشاوره انتخاب سطح و رزرو آنلاین در آموزشگاه غزال.',
            'focus' => 'تعیین سطح زبان,تعیین سطح زبان شهرری',
        ],
        6812 => [
            'title' => 'درباره آموزشگاه زبان غزال شهرری | مجوز رسمی از ۱۳۹۵',
            'description' => 'آشنایی با آموزشگاه زبان غزال در شهرری (جنوب تهران)؛ فعالیت با مجوز رسمی آموزش و پرورش از سال ۱۳۹۵ در دپارتمان‌های انگلیسی، آلمانی، کودکان و TTC.',
            'focus' => 'آموزشگاه زبان غزال,آموزشگاه زبان شهرری',
        ],
        5783 => [
            'title' => 'آموزشگاه زبان غزال شهرری | انگلیسی، آلمانی و کودکان',
            'description' => 'آموزشگاه زبان غزال در شهرری (خیابان ۲۴ متری، شیرمحمدی پلاک ۱۴) با مجوز رسمی آموزش و پرورش؛ کلاس انگلیسی، آلمانی، فونیکس کودکان، آیلتس و TTC حضوری و آنلاین.',
            'focus' => 'آموزشگاه زبان شهرری,آموزشگاه زبان غزال,آموزشگاه زبان جنوب تهران',
        ],
        8356 => [
            'title' => 'دوره‌های زبان انگلیسی و آلمانی در شهرری | آموزشگاه غزال',
            'description' => 'مشاهده کامل دوره‌های انگلیسی (کودکان تا آیلتس)، زبان آلمانی (A1 تا B2) و TTC در آموزشگاه زبان غزال شهرری — حضوری و آنلاین با تعیین سطح.',
            'focus' => 'دوره زبان انگلیسی شهرری,دوره زبان آلمانی شهرری',
        ],
        5317 => [
            'title' => 'تماس با آموزشگاه زبان غزال شهرری | آدرس، تلفن و ساعت کاری',
            'description' => 'تلفن ۰۲۱۵۵۹۱۲۲۰۶، ایتا ghazalteam@ — شهرری، خیابان ۲۴ متری، شیرمحمدی پلاک ۱۴. شنبه تا پنجشنبه ۹ تا ۲۱ برای مشاوره، تعیین سطح و ثبت‌نام.',
            'focus' => 'تماس آموزشگاه زبان غزال,آدرس آموزشگاه زبان غزال شهرری',
        ],
        7196 => [
            'title' => 'تقویم آموزشی ترم‌های ۱۴۰۵ آموزشگاه زبان غزال شهرری',
            'description' => 'برنامه دقیق شروع و پایان ترم‌ها و تعطیلات رسمی کلاس‌های حضوری و آنلاین انگلیسی، آلمانی و TTC در آموزشگاه زبان غزال شهرری.',
            'focus' => 'تقویم آموزشی غزال,شروع ترم آموزشگاه زبان غزال',
        ],
        6259 => [
            'title' => 'کتابخانه غزال | دانلود منابع، کتاب‌ها و فایل‌های صوتی',
            'description' => 'فایل‌های کتاب، صوت و ویدیوی دوره‌های آموزشگاه زبان غزال، دسته‌بندی‌شده برای زبان‌آموزان، در کتابخانه غزال.',
            'focus' => 'کتابخانه غزال,دانلود فایل کتاب زبان',
        ],
        6692 => [
            'title' => 'پکیج آموزشی اختصاصی غزال | یادگیری جامع زبان در منزل',
            'description' => 'پکیج آموزشی اختصاصی غزال شامل ۶ حلقه DVD، ویدیوهای انیمیشن، کتاب کار اختصاصی و تمرینات جهت تسلط بر مکالمه انگلیسی.',
            'focus' => 'پکیج آموزشی غزال,پکیج آموزش زبان کودکان',
        ],
        6482 => [
            'title' => 'کتاب Teen2Teen | دانلود فایل نوجوانان | آموزشگاه غزال',
            'description' => 'دانلود کتاب، فایل صوتی و ویدیوی Teen2Teen برای نوجوانان در آموزشگاه زبان غزال شهرری. سطح را با تعیین سطح مشخص کنید.',
            'focus' => 'کتاب Teen2Teen,دانلود Teen2Teen',
        ],
        6501 => [
            'title' => 'کتاب Top Notch | دانلود فایل صوتی و ویدیو | آموزشگاه غزال',
            'description' => 'دانلود کتاب، فایل صوتی و ویدیوی Top Notch از سطح A و B تا ۳ برای زبان‌آموزان آموزشگاه زبان غزال.',
            'focus' => 'کتاب Top Notch,دانلود Top Notch',
        ],
        6431 => [
            'title' => 'کتاب Let’s Go | دانلود فایل کودکان | مدرسه زبان غزال',
            'description' => 'دانلود کتاب، فایل صوتی و ویدیوی Let’s Go و Let’s Begin برای کودکان در مدرسه زبان غزال شهرری.',
            'focus' => 'کتاب Let’s Go,دانلود Let’s Go',
        ],
        6507 => [
            'title' => 'کتاب Summit | دانلود فایل صوتی و ویدیو | آموزشگاه غزال',
            'description' => 'دانلود فایل صوتی و ویدیوی Summit 1 و Summit 2 برای زبان‌آموزان سطح بالاتر در آموزشگاه زبان غزال.',
            'focus' => 'کتاب Summit,دانلود Summit',
        ],
        8193 => [
            'title' => 'کتاب Starten Wir | دانلود فایل آلمانی A1 و A2',
            'description' => 'دانلود فایل Starten Wir برای سطح A1 و A2 زبان آلمانی در آموزشگاه زبان غزال شهرری.',
            'focus' => 'کتاب Starten Wir,دانلود Starten Wir',
        ],
        6522 => [
            'title' => 'فایل صوتی Ready for FCE و CAE و Mindset | آموزشگاه غزال',
            'description' => 'فایل صوتی Ready for FCE، Ready for CAE و Mindset برای زبان‌آموزان آموزشگاه زبان غزال شهرری. سطح را با تعیین سطح مشخص کنید.',
            'focus' => 'Ready for FCE,Ready for CAE,Mindset',
        ],
        10204 => [
            'title' => 'دوره چهارم TTC تربیت مدرس | آموزشگاه غزال شهرری',
            'description' => 'دوره چهارم TTC آموزشگاه زبان غزال در شهرری؛ ۶۰ ساعت آموزش حضوری تربیت مدرس برای داوطلبان با سطح Advanced.',
            'focus' => 'دوره چهارم TTC,تربیت مدرس غزال',
        ],
        8047 => [
            'title' => 'نظرسنجی زبان‌آموزان | آموزشگاه زبان غزال شهرری',
            'description' => 'نظرسنجی محرمانه زبان‌آموزان آموزشگاه زبان غزال شهرری برای بررسی کیفیت کلاس‌ها. پاسخ‌ها فقط برای بهبود آموزش استفاده می‌شود.',
            'focus' => 'نظرسنجی زبان آموزان غزال,بازخورد کلاس زبان',
        ],
        6194 => [
            'title' => 'غزال تکنیک | تقویت مکالمه، خواندن و شنیدن | آموزشگاه غزال',
            'description' => 'غزال تکنیک آموزشگاه زبان غزال؛ روش‌های تقویت Speaking، Reading، Writing و Listening برای زبان‌آموز، اولیا و مدرس.',
            'focus' => 'غزال تکنیک,تقویت مهارت زبان',
        ],
    ];
}

function ghazal_seo_redirect_map() {
    return [
        '/login' => '/?login=true',
        '/login/' => '/?login=true',
        '/leaning-german-why-ghazal-academy-articles' => '/learning-german-why-ghazal-academy-articles/',
        '/leaning-german-why-ghazal-academy-articles/' => '/learning-german-why-ghazal-academy-articles/',
        '/leaning-korean-why-ghazal-academy-articles' => '/learning-korean-why-ghazal-academy-articles/',
        '/leaning-korean-why-ghazal-academy-articles/' => '/learning-korean-why-ghazal-academy-articles/',
        '/mindset-ready-for-fce-reday-for-cae' => '/mindset-ready-for-fce-ready-for-cae/',
        '/mindset-ready-for-fce-reday-for-cae/' => '/mindset-ready-for-fce-ready-for-cae/',
        // Deleted WooCommerce book/package 404s reported in Google Search Console
        '/product/پکیج-آموزشی-غزال' => '/پکیج-آموزشی-اختصاصی-غزال/',
        '/product/پکیج-آموزشی-غزال/' => '/پکیج-آموزشی-اختصاصی-غزال/',
        '/product/کتاب-family-and-friends-2/' => '/ghazal-library/',
        '/product/کتاب-family-and-friends-4/' => '/ghazal-library/',
        '/product/کتاب-top-notch-fundamental-b/' => '/top-notch/',
        '/product/کتاب-top-notch-1a/' => '/top-notch/',
        '/product/کتاب-top-notch-2a/' => '/top-notch/',
        '/product/کتاب-ready-for-fce/' => '/mindset-ready-for-fce-ready-for-cae/',
        '/product/پک-کتابهای-زبان-انگلیسی-level-b/' => '/ghazal-library/',
        '/product/پک-کتابهای-زبان-انگلیسی-level-ui/' => '/ghazal-library/',
        '/shop/page/3/' => '/ghazal-library/',
        '/shop/page/2/' => '/ghazal-library/',
    ];
}

function ghazal_seo_slug_fixes() {
    return [
        8432 => 'learning-german-why-ghazal-academy-articles',
        8448 => 'learning-korean-why-ghazal-academy-articles',
        6522 => 'mindset-ready-for-fce-ready-for-cae',
        6692 => 'پکیج-آموزشی-اختصاصی-غزال',
    ];
}

function ghazal_seo_fix_typos($text) {
    if (!is_string($text) || $text === '') {
        return $text;
    }
    $map = [
        'محصوب' => 'محسوب',
        'پکیچ' => 'پکیج',
        'پکیح' => 'پکیج',
        'کتاب هاب' => 'کتاب‌های',
        'راخت بهشون' => 'راحت بهشون',
        'امتیاز محصوب' => 'امتیاز محسوب',
    ];
    return str_replace(array_keys($map), array_values($map), $text);
}

function ghazal_seo_set_rank_math($post_id, $title, $description, $focus = '') {
    $post_id = (int) $post_id;
    if ($post_id < 1) {
        return;
    }
    if ($title !== '') {
        update_post_meta($post_id, 'rank_math_title', $title);
    }
    if ($description !== '') {
        update_post_meta($post_id, 'rank_math_description', $description);
    }
    if ($focus !== '') {
        update_post_meta($post_id, 'rank_math_focus_keyword', $focus);
    }
    update_post_meta($post_id, 'rank_math_robots', ['index', 'follow']);
}

function ghazal_seo_landing_html() {
    $level = home_url('/تعیین-سطح/');
    $courses = home_url('/english-course/');
    $ttc = home_url('/course-ttc/');
    $inperson = home_url('/in-person-class/');
    $online = home_url('/دوره-آنلاین/');
    $school = home_url('/ghazal-school/');
    $contact = home_url('/contact-us/');
    $library = home_url('/ghazal-library/');
    $calendar = home_url('/تقویم-آموزشی/');
    $map = 'https://maps.google.com/?q=' . GHAZAL_SEO_LAT . ',' . GHAZAL_SEO_LNG;
    return '<h1>آموزشگاه زبان شهرری | آموزشگاه زبان‌های خارجه غزال (جنوب تهران)</h1>
<p><strong>آموزشگاه زبان غزال</strong> با مجوز رسمی از وزارت آموزش و پرورش از سال ۱۳۹۵ در قلب <strong>شهرری</strong> (خیابان ۲۴ متری، خیابان شیرمحمدی پلاک ۱۴) فعالیت می‌کند. در غزال، دوره‌های <strong>زبان انگلیسی</strong> (کودکان، نوجوانان، بزرگسالان، آیلتس و تافل)، <strong>زبان آلمانی</strong> (از A1 تا B2) و <strong>دوره تربیت مدرس (TTC)</strong> هم به‌صورت حضوری در شهرری و هم آنلاین با پشتیبانی زنده و پنل اختصاصی زبان‌آموز برگزار می‌شود.</p>

<h2>آدرس، تلفن و مسیر دسترسی به آموزشگاه زبان غزال در شهرری</h2>
<ul>
<li><strong>آدرس دقیق:</strong> تهران، شهرری، خیابان ۲۴ متری (بیست و چهار متری)، خیابان پیلغوش، خیابان شیرمحمدی (آرد ایران)، پلاک ۱۴</li>
<li><strong>تلفن تماس و مشاوره:</strong> <a href="tel:+982155912206">021-55912206</a> — پیام‌رسان ایتا: <bdi dir="ltr">@ghazalteam</bdi></li>
<li><strong>ساعات پاسخگویی و برگزاری کلاس‌ها:</strong> شنبه تا پنجشنبه، ساعت ۹:۰۰ تا ۲۱:۰۰</li>
<li><strong>دسترسی سریع:</strong> دسترسی آسان از میدان شهرری، خیابان فداییان اسلام، مترو شهرری و محله‌های دولت‌آباد، صفائیه، فیروزآبادی، جوانمرد قصاب، باقرشهر و کهریزک.</li>
</ul>
<p><a href="' . esc_url($map) . '" target="_blank" rel="noopener">مشاهده موقعیت آموزشگاه زبان غزال روی نقشه گوگل</a></p>

<h2>دوره‌های آموزشی فعال در آموزشگاه زبان شهرری (غزال)</h2>
<table>
<thead><tr><th>دوره آموزشی</th><th>گروه سنی / هدف</th><th>منابع اصلی</th><th>نوع برگزاری</th></tr></thead>
<tbody>
<tr><td><a href="' . esc_url($school) . '">فونیکس و مدرسه زبان کودکان</a></td><td>کودکان ۵ تا ۱۱ سال</td><td>Phonics، Let\'s Go</td><td>حضوری و آنلاین</td></tr>
<tr><td><a href="' . esc_url(home_url('/kelas-english-shahrrey/')) . '">انگلیسی نوجوانان و بزرگسالان</a></td><td>نوجوانان و بزرگسالان (مبتدی تا پیشرفته)</td><td><a href="' . esc_url(home_url('/wider-world-book-guide/')) . '">Wider World</a>، Teen2Teen، <a href="' . esc_url(home_url('/connectivity-book-guide/')) . '">Connectivity</a>، Top Notch</td><td>حضوری و آنلاین</td></tr>
<tr><td><a href="' . esc_url($courses) . '">آمادگی آزمون‌های بین‌المللی</a></td><td>IELTS، TOEFL، FCE، CAE</td><td>Mindset for IELTS، Ready for FCE/CAE</td><td>حضوری و آنلاین</td></tr>
<tr><td><a href="' . esc_url(home_url('/kelas-almani-shahrrey/')) . '">دپارتمان زبان آلمانی</a></td><td>مهاجرت تحصیلی، کاری و گوته (A1 تا B2)</td><td>Menschen</td><td>حضوری و آنلاین</td></tr>
<tr><td><a href="' . esc_url($ttc) . '">دوره تربیت مدرس (TTC)</a></td><td>علاقه‌مندان به تدریس حرفه‌ای انگلیسی</td><td>کارگاه‌های عملی و استاندارد کمبریج (TKT)</td><td>حضوری در شهرری</td></tr>
</tbody>
</table>

<h2>کلاس حضوری یا آنلاین؟ پنل اختصاصی زبان‌آموزان غزال</h2>
<p>چه در <a href="' . esc_url($inperson) . '">کلاس حضوری شهرری</a> شرکت کنید و چه در <a href="' . esc_url($online) . '">کلاس آنلاین زبان غزال</a>، از پنل اختصاصی زبان‌آموزان برای مشاهده حضور و غیاب، ارسال تکالیف صوتی و تصویری، آزمون‌های کلاسی، کارنامه ترمی و ارتباط مستقیم با استاد بهره‌مند می‌شوید. همچنین فایل‌های صوتی و منابع کمکی از طریق <a href="' . esc_url($library) . '">کتابخانه آنلاین غزال</a> در دسترس است و تاریخ ترم‌ها در <a href="' . esc_url($calendar) . '">تقویم آموزشی</a> اعلام می‌شود.</p>

<h2>چرا زبان‌آموزان شهرری آموزشگاه غزال را انتخاب می‌کنند؟</h2>
<ul>
<li><strong>تعیین سطح دقیق و تخصصی</strong> پیش از شروع تا در کلاس هم‌سطح خودتان قرار بگیرید.</li>
<li><strong>ارزیابی مستمر اساتید (QC) و نظارت آموزشی (Observation)</strong> در طول هر ترم برای تضمین کیفیت تدریس.</li>
<li><strong>تفکیک کامل دپارتمان کودکان</strong> (<a href="' . esc_url($school) . '">مدرسه زبان غزال</a>) از کلاس‌های بزرگسالان.</li>
<li><strong>بیش از ۱۰ سال سابقه مستمر</strong> در شهرری و جنوب تهران بدون نیاز به رفت‌وآمدهای طولانی به مرکز شهر.</li>
</ul>

<h2>سؤالات متداول درباره آموزشگاه زبان شهرری</h2>
<h3>آموزشگاه زبان غزال در کجای شهرری قرار دارد؟</h3>
<p>شعبه اصلی در شهرری، خیابان ۲۴ متری، خیابان پیلغوش، خیابان شیرمحمدی (آرد ایران)، پلاک ۱۴ است. تلفن ثابت: ۰۲۱۵۵۹۱۲۲۰۶.</p>
<h3>آیا قبل از ثبت‌نام باید تعیین سطح بدهم؟</h3>
<p>بله. تعیین سطح به‌صورت تخصصی (حضوری در آموزشگاه یا آنلاین) انجام می‌شود تا دقیقاً از سطح استاندارد خود شروع کنید.</p>
<h3>آیا علاوه بر انگلیسی، کلاس زبان آلمانی هم در شهرری دارید؟</h3>
<p>بله. دپارتمان <a href="' . esc_url(home_url('/kelas-almani-shahrrey/')) . '">زبان آلمانی غزال</a> از سطح پایه A1 تا B2 با منابع استاندارد Menschen برگزار می‌شود.</p>
<h3>کلاس‌های کودکان چه تفاوتی با بزرگسالان دارد؟</h3>
<p>کودکان با متد فونیکس، بازی و آموزش تعاملی در بخش مجزای <a href="' . esc_url($school) . '">مدرسه زبان غزال</a> آموزش می‌بینند. همچنین می‌توانید مقاله <a href="' . esc_url(home_url('/learn-english-kids-ghazal-academy-articles/')) . '">آموزش زبان انگلیسی برای کودکان</a> را مطالعه کنید.</p>

<p><strong>آماده شروع هستید؟</strong> <a href="' . esc_url($level) . '">ثبت‌نام تعیین سطح تخصصی</a> · <a href="' . esc_url($contact) . '">تماس و مشاوره با آموزشگاه زبان غزال شهرری</a></p>';
}

function ghazal_seo_local_box_html() {
    return '';
}

add_filter('widget_text', static function ($text) {
    if (!is_string($text) || strpos($text, '55912206') === false || strpos($text, 'ghazal-seo-footer-links') !== false) {
        return $text;
    }
    $local = home_url('/amoozeshgah-zabane-shahrrey/');
    $en_url = home_url('/kelas-english-shahrrey/');
    $de_url = home_url('/kelas-almani-shahrrey/');
    $kids_url = home_url('/ghazal-school/');
    $level = home_url('/تعیین-سطح/');
    $links = '<p class="ghazal-seo-footer-links" style="margin-top:.55rem;font-size:.88em;opacity:.88"><a href="' . esc_url($local) . '">آموزشگاه زبان غزال شهرری</a> · <a href="' . esc_url($en_url) . '">کلاس انگلیسی شهرری</a> · <a href="' . esc_url($de_url) . '">کلاس آلمانی شهرری</a> · <a href="' . esc_url($kids_url) . '">فونیکس کودکان شهرری</a> · <a href="' . esc_url($level) . '">تعیین سطح زبان</a></p>';
    return $text . $links;
}, 20);

function ghazal_seo_faq_items() {
    return [
        [
            'q' => 'آموزشگاه زبان شهرری کجاست؟',
            'a' => 'آموزشگاه زبان غزال در شهرری، خیابان ۲۴ متری، خیابان شیرمحمدی پلاک ۱۴، جنوب تهران است. تلفن ۰۲۱۵۵۹۱۲۲۰۶.',
        ],
        [
            'q' => 'آیا باید تعیین سطح بدهم؟',
            'a' => 'بله. تعیین سطح حضوری یا آنلاین مشخص می‌کند از کدام کلاس انگلیسی یا آلمانی شروع کنید.',
        ],
        [
            'q' => 'در شهرری کلاس TTC هم دارید؟',
            'a' => 'دوره تربیت مدرس زبان (TTC) در همین آموزشگاه زبان شهرری برگزار می‌شود.',
        ],
        [
            'q' => 'برای کودکان هم کلاس زبان در شهرری هست؟',
            'a' => 'بله. فونیکس و مدرسه زبان غزال برای کودکان و نوجوانان جدا از کلاس بزرگسال است.',
        ],
    ];
}

function ghazal_seo_school_html() {
    $level = home_url('/تعیین-سطح/');
    $local = home_url('/amoozeshgah-zabane-shahrrey/');
    $english = home_url('/kelas-english-shahrrey/');
    $kids_art = home_url('/learn-english-kids-ghazal-academy-articles/');
    return '<h1>کلاس زبان و فونیکس کودکان در شهرری | مدرسه زبان غزال</h1>
<p><strong>مدرسه زبان غزال (Ghazal School)</strong> بخش تخصصی آموزش زبان انگلیسی برای کودکان ۵ تا ۱۱ سال در شهرری است که محیط، منابع و شیوه تدریس آن کاملاً جدا از کلاس‌های بزرگسالان طراحی شده است. هدف ما یادگیری بدون استرس، تقویت مهارت شنیداری و مکالمه طبیعی از سنین پایین است.</p>
<h2>آموزش فونیکس (Phonics) کودکان در شهرری</h2>
<p>در دوره فونیکس غزال، کودکان به‌جای حفظ‌کردن طوطی‌وار کلمات، رابطه بین صداها و حروف انگلیسی را با بازی، داستان و فعالیت‌های تعاملی یاد می‌گیرند و خیلی سریع به مهارت خواندن مستقل (Reading) می‌رسند. پس از پایان فونیکس، مسیر آموزشی با مجموعه استاندارد <strong>Let\'s Go</strong> ادامه پیدا می‌کند.</p>
<h2>مسیر سنی و پیگیری مستمر والدین</h2>
<p>والدین از طریق پنل اختصاصی زبان‌آموزان غزال در جریان حضور و غیاب، تکالیف، فایل‌های صوتی و کارنامه ترمی فرزندشان قرار می‌گیرند. پس از اتمام دوره کودکان، زبان‌آموزان به‌صورت پیوسته وارد <a href="' . esc_url($english) . '">کلاس انگلیسی نوجوانان شهرری</a> (دوره <a href="' . esc_url(home_url('/wider-world-book-guide/')) . '">Wider World</a>) می‌شوند. برای مطالعه بیشتر، مقاله <a href="' . esc_url($kids_art) . '">آموزش زبان انگلیسی برای کودکان</a> را ببینید.</p>
<h2>آدرس و ثبت‌نام تعیین سطح کودک</h2>
<p>کلاس‌های مدرسه زبان غزال در شهرری، خیابان ۲۴ متری، خیابان شیرمحمدی پلاک ۱۴ (حضوری و آنلاین) برگزار می‌شود. تلفن مشاوره: <a href="tel:+982155912206">021-55912206</a>.</p>
<p><a href="' . esc_url($level) . '">ثبت‌نام تعیین سطح تخصصی کودک</a> · <a href="' . esc_url($local) . '">آموزشگاه زبان شهرری</a></p>';
}

function ghazal_seo_english_faq_items() {
    return [
        [
            'q' => 'کلاس انگلیسی شهرری کجاست؟',
            'a' => 'آموزشگاه زبان غزال در شهرری، خیابان ۲۴ متری شیرمحمدی پلاک ۱۴، جنوب تهران. تلفن ۰۲۱۵۵۹۱۲۲۰۶.',
        ],
        [
            'q' => 'قبل از کلاس انگلیسی باید تعیین سطح بدهم؟',
            'a' => 'بله. تعیین سطح حضوری یا آنلاین مشخص می‌کند از کدام سطح انگلیسی شروع کنید تا کلاس برایتان سخت یا خیلی ساده نباشد.',
        ],
        [
            'q' => 'کلاس انگلیسی شهرری حضوری است یا آنلاین؟',
            'a' => 'هر دو. حضوری در خود آموزشگاه شهرری، یا آنلاین با پشتیبانی زنده اگر رفت‌وآمد جور نیست.',
        ],
        [
            'q' => 'برای کودک هم کلاس انگلیسی در شهرری دارید؟',
            'a' => 'خردسال فونیکس را در مدرسه زبان غزال می‌خواند؛ این صفحه کلاس انگلیسی نوجوان و بزرگسال است.',
        ],
    ];
}

function ghazal_seo_german_faq_items() {
    return [
        [
            'q' => 'کلاس آلمانی شهرری کجاست؟',
            'a' => 'غزال در شهرری، شیرمحمدی پلاک ۱۴. برای کلاس آلمانی لازم نیست به مرکز تهران بروید. تلفن ۰۲۱۵۵۹۱۲۲۰۶.',
        ],
        [
            'q' => 'آلمانی را از صفر می‌شود شروع کرد؟',
            'a' => 'بله. تعیین سطح مشخص می‌کند مبتدی هستید یا ادامه می‌دهید؛ بعد سطح و ساعت کلاس آلمانی تعیین می‌شود.',
        ],
        [
            'q' => 'کلاس آلمانی حضوری است یا آنلاین؟',
            'a' => 'هر دو حالت در آموزشگاه زبان غزال شهرری برگزار می‌شود.',
        ],
    ];
}

function ghazal_seo_english_html() {
    $level = home_url('/تعیین-سطح/');
    $local = home_url('/amoozeshgah-zabane-shahrrey/');
    $inperson = home_url('/in-person-class/');
    $online = home_url('/دوره-آنلاین/');
    $german = home_url('/kelas-almani-shahrrey/');
    $school = home_url('/ghazal-school/');
    $courses = home_url('/english-course/');
    $faq = '';
    foreach (ghazal_seo_english_faq_items() as $row) {
        $faq .= '<h3>' . esc_html($row['q']) . '</h3><p>' . esc_html($row['a']) . '</p>';
    }
    return '<h1>کلاس انگلیسی شهرری | دوره‌های مکالمه، نوجوانان و آیلتس آموزشگاه غزال</h1>
<p><strong>کلاس انگلیسی شهرری</strong> در آموزشگاه زبان غزال (خیابان ۲۴ متری، خیابان پیلغوش، شیرمحمدی پلاک ۱۴) با تمرکز بر مکالمه کاربردی، گرامر در بستر واقعی و مهارت‌های چهارگانه برگزار می‌شود. تمام زبان‌آموزان پیش از شروع ترم به‌صورت تخصصی تعیین سطح می‌شوند تا دقیقاً در کلاس متناسب با سن و سطح خود قرار بگیرند.</p>
<h2>جدول دوره‌ها و کتاب‌های کلاس زبان انگلیسی در غزال</h2>
<table>
<thead><tr><th>رده سنی / دوره</th><th>منبع اصلی</th><th>هدف آموزشی</th><th>شیوه برگزاری</th></tr></thead>
<tbody>
<tr><td><strong>کودکان (۷ تا ۱۰ سال)</strong></td><td><a href="' . esc_url($school) . '">فونیکس و Let\'s Go</a></td><td>تلفظ صحیح، خواندن مستقل و علاقه‌مندی بدون فشار</td><td>حضوری شهرری / آنلاین</td></tr>
<tr><td><strong>نوجوانان (۱۱ تا ۱۶ سال)</strong></td><td><a href="' . esc_url(home_url('/wider-world-book-guide/')) . '">Wider World (BBC)</a></td><td>مکالمه واقعی، اعتمادبه‌نفس و گرامر کاربردی</td><td>حضوری شهرری / آنلاین</td></tr>
<tr><td><strong>بزرگسالان (۱۷+ سال)</strong></td><td><a href="' . esc_url(home_url('/connectivity-book-guide/')) . '">Connectivity</a></td><td>مکالمه روان روزمره و کاری از پایه تا پیشرفته</td><td>حضوری شهرری / آنلاین</td></tr>
<tr><td><strong>آیلتس و آزمون‌ها</strong></td><td><a href="' . esc_url(home_url('/connectivity-to-ielts-roadmap/')) . '">مسیر آیلتس ۶.۵+</a></td><td>آمادگی IELTS، TOEFL، FCE و CAE با ماک و بازخورد دقیق</td><td>حضوری شهرری / آنلاین</td></tr>
</tbody>
</table>
<h2>کلاس انگلیسی حضوری در شهرری یا آنلاین؟</h2>
<p>اگر ساکن شهرری، دولت‌آباد، باقرشهر، کهریزک، جوانمرد قصاب، صفائیه یا فیروزآبادی هستید، <a href="' . esc_url($inperson) . '">کلاس حضوری شهرری</a> بهترین گزینه بدون ترافیک مرکز تهران است (شنبه تا پنجشنبه، ۹ تا ۲۱). همچنین اگر برنامه کاری یا تحصیلی شلوغی دارید، <a href="' . esc_url($online) . '">کلاس آنلاین زبان غزال</a> با همان اساتید، پنل تکالیف، مصاحبه پایان ترم و کارنامه ترمی در دسترس است. اگر والدین نوجوان هستید، حتماً <a href="' . esc_url(home_url('/teen-english-shahrrey-guide/')) . '">راهنمای انتخاب کلاس زبان نوجوانان در شهرری</a> را ببینید.</p>
<h2>کلاس کودکان و زبان آلمانی</h2>
<p>برای کودکان ۵ تا ۱۱ سال، بخش مجزای <a href="' . esc_url($school) . '">مدرسه زبان و فونیکس کودکان غزال</a> فعال است. برای یادگیری آلمانی نیز به صفحه <a href="' . esc_url($german) . '">کلاس آلمانی شهرری</a> مراجعه کنید.</p>
<h2>سؤالات رایج کلاس انگلیسی شهرری</h2>
' . $faq . '
<p><a href="' . esc_url($level) . '">ثبت‌نام تعیین سطح تخصصی انگلیسی</a> · <a href="' . esc_url($local) . '">آموزشگاه زبان شهرری</a> · <a href="' . esc_url($courses) . '">دوره‌های زبان انگلیسی</a></p>';
}

function ghazal_seo_german_html() {
    $level = home_url('/تعیین-سطح/');
    $local = home_url('/amoozeshgah-zabane-shahrrey/');
    $inperson = home_url('/in-person-class/');
    $online = home_url('/دوره-آنلاین/');
    $english = home_url('/kelas-english-shahrrey/');
    $why_de = home_url('/learning-german-why-ghazal-academy-articles/');
    $faq = '';
    foreach (ghazal_seo_german_faq_items() as $row) {
        $faq .= '<h3>' . esc_html($row['q']) . '</h3><p>' . esc_html($row['a']) . '</p>';
    }
    return '<h1>کلاس آلمانی شهرری | آموزش زبان آلمانی A1 تا B2 در آموزشگاه غزال</h1>
<p>دپارتمان <strong>کلاس آلمانی شهرری</strong> در آموزشگاه زبان غزال ویژه متقاضیان مهاجرت تحصیلی، آوسبیلدونگ، مهاجرت کاری و آمادگی آزمون‌های رسمی <strong>گوته (Goethe)</strong> و <strong>تست‌داف</strong> طراحی شده است. کلاس‌ها هم به‌صورت حضوری در شهرری (خیابان ۲۴ متری، شیرمحمدی پلاک ۱۴) و هم به‌صورت آنلاین با پشتیبانی کامل برگزار می‌شوند.</p>
<h2>سطح‌بندی دوره‌های زبان آلمانی غزال (CEFR)</h2>
<ul>
<li><strong>سطح پایه (A1 و A2):</strong> آموزش ساختارمند مکالمه روزمره، تلفظ صحیح و گرامر پایه با مجموعه معتبر <strong>Menschen</strong> — مناسب شروع از صفر.</li>
<li><strong>سطح میانی (B1 و B2):</strong> تقویت مهارت نوشتار رسمی، درک مطلب و مکالمه روان برای مصاحبه سفارت، پذیرش دانشگاه و آزمون‌های رسمی گوته.</li>
</ul>
<h2>مزایای کلاس آلمانی در شهرری (بدون رفت‌وآمد به مرکز تهران)</h2>
<p>اگر در جنوب تهران (شهرری، دولت‌آباد، باقرشهر، صفائیه و کهریزک) هستید، می‌توانید با کیفیت اساتید متخصص در <a href="' . esc_url($inperson) . '">کلاس حضوری</a> یا <a href="' . esc_url($online) . '">کلاس آنلاین غزال</a> شرکت کنید. تلفن مشاوره: <a href="tel:+982155912206">021-55912206</a>. همچنین اگر هنوز مطمئن نیستید، مقاله <a href="' . esc_url($why_de) . '">چرا باید زبان آلمانی یاد بگیریم؟</a> را بخوانید. برای زبان انگلیسی هم صفحه <a href="' . esc_url($english) . '">کلاس انگلیسی شهرری</a> را ببینید.</p>
<h2>سؤالات رایج کلاس آلمانی شهرری</h2>
' . $faq . '
<p><a href="' . esc_url($level) . '">ثبت‌نام تعیین سطح تخصصی آلمانی</a> · <a href="' . esc_url($local) . '">آموزشگاه زبان شهرری</a></p>';
}

function ghazal_seo_ensure_page($slug, $title, $html, $meta_title, $meta_desc, $focus) {
    $existing = get_page_by_path($slug);
    if ($existing instanceof WP_Post) {
        wp_update_post([
            'ID' => (int) $existing->ID,
            'post_title' => $title,
            'post_content' => $html,
            'post_status' => 'publish',
            'post_name' => $slug,
        ]);
        ghazal_seo_set_rank_math((int) $existing->ID, $meta_title, $meta_desc, $focus);
        return (int) $existing->ID;
    }
    $id = wp_insert_post([
        'post_title' => $title,
        'post_name' => $slug,
        'post_status' => 'publish',
        'post_type' => 'page',
        'post_content' => $html,
        'post_author' => 1,
    ], true);
    if (is_wp_error($id)) {
        return 0;
    }
    ghazal_seo_set_rank_math((int) $id, $meta_title, $meta_desc, $focus);
    return (int) $id;
}

function ghazal_seo_ensure_landing_page() {
    return ghazal_seo_ensure_page(
        'amoozeshgah-zabane-shahrrey',
        'آموزشگاه زبان شهرری',
        ghazal_seo_landing_html(),
        'آموزشگاه زبان غزال در شهرری | آدرس و ثبت‌نام',
        'آموزشگاه زبان غزال در شهرری، خیابان ۲۴ متری شیرمحمدی پلاک ۱۴؛ کلاس انگلیسی و آلمانی حضوری و آنلاین، تعیین سطح و دوره TTC در جنوب تهران.',
        'آموزشگاه زبان شهرری,آموزشگاه زبان جنوب تهران,کلاس زبان شهرری'
    );
}

function ghazal_seo_ensure_spoke_pages() {
    $ids = [];
    $ids['english'] = ghazal_seo_ensure_page(
        'kelas-english-shahrrey',
        'کلاس انگلیسی شهرری',
        ghazal_seo_english_html(),
        'کلاس انگلیسی شهرری | آموزشگاه زبان غزال',
        'کلاس انگلیسی حضوری و آنلاین در شهرری، جنوب تهران؛ تعیین سطح، برنامه منعطف و آموزشگاه غزال در شیرمحمدی پلاک ۱۴.',
        'کلاس انگلیسی شهرری,آموزشگاه زبان شهرری'
    );
    $ids['german'] = ghazal_seo_ensure_page(
        'kelas-almani-shahrrey',
        'کلاس آلمانی شهرری',
        ghazal_seo_german_html(),
        'کلاس آلمانی شهرری | آموزشگاه زبان غزال',
        'کلاس آلمانی در شهرری، حضوری یا آنلاین؛ تعیین سطح و برنامه در آموزشگاه زبان غزال جنوب تهران.',
        'کلاس آلمانی شهرری,آموزشگاه زبان شهرری'
    );
    return $ids;
}

function ghazal_seo_enable_product_sitemap() {
    $opt = get_option('rank-math-options-sitemap');
    if (!is_array($opt)) {
        $opt = [];
    }
    $opt['pt_product_sitemap'] = 'on';
    $opt['pt_product_include_images'] = 'on';
    update_option('rank-math-options-sitemap', $opt);
}

function ghazal_seo_draft_dummy_teachers() {
    $q = new WP_Query([
        'post_type' => 'any',
        'post_status' => ['publish', 'draft'],
        'posts_per_page' => 20,
        's' => 'شکرینو',
        'fields' => 'ids',
        'suppress_filters' => true,
    ]);
    foreach ($q->posts as $id) {
        $title = get_the_title($id);
        if (is_string($title) && strpos($title, 'شکرینو') !== false) {
            wp_update_post(['ID' => (int) $id, 'post_status' => 'draft']);
        }
    }
}

function ghazal_seo_apply_persisted($force = false) {
    $flag = get_option('ghazal_seo_applied_version');
    if (!$force && $flag === GHAZAL_SEO_VERSION) {
        return ['skipped' => true, 'version' => GHAZAL_SEO_VERSION];
    }

    $done = ['slugs' => [], 'meta' => [], 'landing' => 0, 'spokes' => []];

    foreach (ghazal_seo_slug_fixes() as $id => $slug) {
        $post = get_post((int) $id);
        if (!$post) {
            continue;
        }
        if ($post->post_name !== $slug) {
            wp_update_post(['ID' => (int) $id, 'post_name' => $slug]);
            $done['slugs'][] = (int) $id;
        }
    }

    foreach (ghazal_seo_meta_map() as $id => $row) {
        if (!get_post($id)) {
            continue;
        }
        ghazal_seo_set_rank_math($id, $row['title'], $row['description'], $row['focus']);
        $done['meta'][] = (int) $id;
    }

    $school = get_post(7713);
    if ($school instanceof WP_Post) {
        wp_update_post([
            'ID' => 7713,
            'post_title' => 'فونیکس کودکان شهرری',
            'post_content' => ghazal_seo_school_html(),
        ]);
        ghazal_seo_set_rank_math(
            7713,
            'فونیکس کودکان شهرری | مدرسه زبان غزال',
            'فونیکس و کلاس زبان کودک در شهرری؛ مدرسه زبان غزال جدا از کلاس بزرگسال، در جنوب تهران.',
            'فونیکس کودکان شهرری,آموزش زبان کودکان شهرری'
        );
    }

    $done['landing'] = ghazal_seo_ensure_landing_page();
    $done['spokes'] = ghazal_seo_ensure_spoke_pages();
    ghazal_seo_enable_product_sitemap();
    ghazal_seo_draft_dummy_teachers();

    update_option('ghazal_seo_applied_version', GHAZAL_SEO_VERSION);
    if (function_exists('flush_rewrite_rules')) {
        flush_rewrite_rules(false);
    }
    if (has_action('litespeed_purge_all')) {
        do_action('litespeed_purge_all');
    }

    return $done;
}

function ghazal_seo_watch_targets() {
    return [
        [
            'id' => 'home',
            'url' => home_url('/'),
            'expect_status' => 200,
            'title_contains' => 'غزال',
            'body_contains' => '35.5918532',
            'forbid' => ['محصوب', 'پکیچ'],
        ],
        [
            'id' => 'english-rey',
            'url' => home_url('/kelas-english-shahrrey/'),
            'expect_status' => 200,
            'title_contains' => 'انگلیسی',
            'html_contains' => '<h1',
        ],
        [
            'id' => 'german-rey',
            'url' => home_url('/kelas-almani-shahrrey/'),
            'expect_status' => 200,
            'title_contains' => 'آلمانی',
            'html_contains' => '<h1',
        ],
        [
            'id' => 'landing-rey',
            'url' => home_url('/amoozeshgah-zabane-shahrrey/'),
            'expect_status' => 200,
            'title_contains' => 'شهرری',
            'html_contains' => '<h1',
        ],
        [
            'id' => 'phonics-rey',
            'url' => home_url('/ghazal-school/'),
            'expect_status' => 200,
            'title_contains' => 'فونیکس',
            'html_contains' => '<h1',
        ],
        [
            'id' => 'login',
            'url' => home_url('/login/'),
            'expect_status' => 200,
            'final_contains' => 'login=true',
        ],
        [
            'id' => 'ttc',
            'url' => home_url('/course-ttc/'),
            'expect_status' => 200,
            'title_contains' => 'TTC',
            'html_contains' => 'ghazal-seo',
        ],
        [
            'id' => 'online',
            'url' => home_url('/دوره-آنلاین/'),
            'expect_status' => 200,
            'title_contains' => 'آنلاین',
            'forbid_exact_desc' => '14',
        ],
        [
            'id' => 'contact',
            'url' => home_url('/contact-us/'),
            'expect_status' => 200,
            'title_contains' => 'تماس',
            'forbid_exact_desc' => '14',
        ],
        [
            'id' => 'calendar',
            'url' => home_url('/تقویم-آموزشی/'),
            'expect_status' => 200,
            'title_contains' => 'تقویم',
        ],
        [
            'id' => 'robots',
            'url' => home_url('/robots.txt'),
            'expect_status' => 200,
            'body_contains' => 'sitemap_index.xml',
        ],
        [
            'id' => 'sitemap',
            'url' => home_url('/sitemap_index.xml'),
            'expect_status' => 200,
            'body_contains' => '<sitemapindex',
        ],
        [
            'id' => 'llms',
            'url' => home_url('/llms.txt'),
            'expect_status' => 200,
            'body_contains' => 'ghazalify.com',
        ],
        [
            'id' => 'connectivity',
            'url' => home_url('/connectivity-book-guide/'),
            'expect_status' => 200,
            'title_contains' => 'Connectivity',
            'html_contains' => '<h1',
        ],
        [
            'id' => 'wider-world',
            'url' => home_url('/wider-world-book-guide/'),
            'expect_status' => 200,
            'title_contains' => 'Wider World',
            'html_contains' => '<h1',
        ],
    ];
}

function ghazal_seo_watch_title($html) {
    if (!preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
        return '';
    }
    return trim(html_entity_decode(preg_replace('/\s+/', ' ', $m[1]), ENT_QUOTES, 'UTF-8'));
}

function ghazal_seo_watch_meta_desc($html) {
    if (preg_match('#<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']#is', $html, $m)) {
        return trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
    }
    return '';
}

function ghazal_seo_watch_fetch($url) {
    $response = wp_remote_get($url, [
        'timeout' => 20,
        'redirection' => 5,
        'sslverify' => true,
        'user-agent' => 'GhazalSeoWatch/' . GHAZAL_SEO_VERSION,
        'headers' => ['X-Ghazal-Seo-Watch' => '1'],
    ]);
    if (is_wp_error($response)) {
        return [
            'ok' => false,
            'status' => 0,
            'final' => '',
            'body' => '',
            'error' => $response->get_error_message(),
        ];
    }
    $final = $url;
    if (isset($response['http_response']) && is_object($response['http_response'])
        && method_exists($response['http_response'], 'get_response_object')) {
        $ro = $response['http_response']->get_response_object();
        if (is_object($ro) && !empty($ro->url)) {
            $final = (string) $ro->url;
        }
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    $location = (string) wp_remote_retrieve_header($response, 'location');
    if ($code >= 300 && $code < 400 && $location !== '') {
        $final = $location;
    }
    return [
        'ok' => true,
        'status' => $code,
        'final' => $final,
        'body' => (string) wp_remote_retrieve_body($response),
        'error' => '',
    ];
}

function ghazal_seo_watch_run() {
    $fails = [];
    $oks = [];
    foreach (ghazal_seo_watch_targets() as $t) {
        $got = ghazal_seo_watch_fetch($t['url']);
        $id = $t['id'];
        if (!$got['ok'] || $got['status'] < 1) {
            $fails[] = $id . ': fetch ' . ($got['error'] !== '' ? $got['error'] : 'empty');
            continue;
        }
        if ((int) $got['status'] !== (int) $t['expect_status']) {
            $fails[] = $id . ': HTTP ' . $got['status'] . ' expected ' . $t['expect_status'];
            continue;
        }
        $html = $got['body'];
        $title = ghazal_seo_watch_title($html);
        if (!empty($t['title_contains']) && mb_stripos($title, $t['title_contains']) === false) {
            $fails[] = $id . ': title missing «' . $t['title_contains'] . '»';
            continue;
        }
        if (!empty($t['html_contains']) && strpos($html, $t['html_contains']) === false) {
            $fails[] = $id . ': html missing ' . $t['html_contains'];
            continue;
        }
        if (!empty($t['body_contains']) && strpos($html, $t['body_contains']) === false) {
            $fails[] = $id . ': body missing ' . $t['body_contains'];
            continue;
        }
        if (!empty($t['final_contains']) && strpos($got['final'], $t['final_contains']) === false
            && strpos($html, $t['final_contains']) === false) {
            $fails[] = $id . ': redirect missed ' . $t['final_contains'];
            continue;
        }
        if (!empty($t['forbid']) && is_array($t['forbid'])) {
            foreach ($t['forbid'] as $bad) {
                if ($bad !== '' && strpos($html, $bad) !== false) {
                    $fails[] = $id . ': still has «' . $bad . '»';
                    continue 2;
                }
            }
        }
        if (!empty($t['forbid_exact_desc']) && ghazal_seo_watch_meta_desc($html) === $t['forbid_exact_desc']) {
            $fails[] = $id . ': meta description still «' . $t['forbid_exact_desc'] . '»';
            continue;
        }
        $oks[] = $id;
    }
    return [
        'ok' => $fails === [],
        'checked' => count($oks) + count($fails),
        'passed' => $oks,
        'failed' => $fails,
        'at' => gmdate('c'),
    ];
}

function ghazal_seo_mm_config() {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $paths = [
        WP_CONTENT_DIR . '/ghazal-seo-secret.php',
        dirname(__FILE__) . '/ghazal-seo-secret.php',
    ];
    foreach ($paths as $path) {
        if (is_file($path)) {
            $loaded = include $path;
            if (is_array($loaded)) {
                $cfg = $loaded;
                return $cfg;
            }
        }
    }
    $cfg = [];
    return $cfg;
}

function ghazal_seo_mm_request($method, $path, $payload = null, $token = '') {
    $cfg = ghazal_seo_mm_config();
    $base = rtrim((string) ($cfg['url'] ?? 'https://co.ghazalify.com'), '/');
    $args = [
        'method' => $method,
        'timeout' => 20,
        'headers' => [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ],
    ];
    if ($token !== '') {
        $args['headers']['Authorization'] = 'Bearer ' . $token;
    }
    if ($payload !== null) {
        $args['body'] = wp_json_encode($payload);
    }
    $response = wp_remote_request($base . $path, $args);
    if (is_wp_error($response)) {
        return ['ok' => false, 'error' => $response->get_error_message(), 'status' => 0, 'json' => [], 'token' => ''];
    }
    $raw = (string) wp_remote_retrieve_body($response);
    $json = json_decode($raw, true);
    $hdr_token = (string) wp_remote_retrieve_header($response, 'token');
    return [
        'ok' => wp_remote_retrieve_response_code($response) >= 200 && wp_remote_retrieve_response_code($response) < 300,
        'status' => (int) wp_remote_retrieve_response_code($response),
        'json' => is_array($json) ? $json : [],
        'token' => $hdr_token,
        'error' => '',
    ];
}

function ghazal_seo_mm_login() {
    $cfg = ghazal_seo_mm_config();
    $user = (string) ($cfg['username'] ?? '');
    $pass = (string) ($cfg['password'] ?? '');
    $existing = (string) ($cfg['token'] ?? '');
    if ($existing !== '') {
        return $existing;
    }
    if ($user === '' || $pass === '') {
        return '';
    }
    $got = ghazal_seo_mm_request('POST', '/api/v4/users/login', [
        'login_id' => $user,
        'password' => $pass,
    ]);
    return (string) ($got['token'] ?? '');
}

function ghazal_seo_watch_message($report, $kind = 'هفتگی') {
    $ok = !empty($report['ok']);
    $status = $ok ? 'سبز' : 'قرمز';
    $lines = [
        '**گزارش سئو ghazalify.com** (' . $kind . ')',
        'وضعیت: **' . $status . '** — ' . (int) ($report['checked'] ?? 0) . ' چک',
    ];
    $labels = [
        'home' => 'خانه',
        'landing-rey' => 'لندینگ شهرری',
        'english-rey' => 'کلاس انگلیسی شهرری',
        'german-rey' => 'کلاس آلمانی شهرری',
        'phonics-rey' => 'فونیکس کودکان',
        'login' => 'لاگین',
        'ttc' => 'TTC',
        'online' => 'دوره آنلاین',
        'contact' => 'تماس',
        'calendar' => 'تقویم',
        'robots' => 'robots.txt',
        'sitemap' => 'sitemap',
        'llms' => 'llms.txt',
        'connectivity' => 'مقاله Connectivity',
        'wider-world' => 'مقاله Wider World',
    ];
    foreach ((array) ($report['passed'] ?? []) as $id) {
        $lines[] = '• ' . ($labels[$id] ?? $id) . ' ✓';
    }
    foreach ((array) ($report['failed'] ?? []) as $fail) {
        $lines[] = '• ' . $fail;
    }
    if (!empty($report['at'])) {
        $lines[] = 'زمان: `' . $report['at'] . '`';
    }
    return implode("\n", $lines);
}

function ghazal_seo_mm_post($message) {
    $cfg = ghazal_seo_mm_config();
    $channel = (string) ($cfg['channel_id'] ?? '');
    if ($message === '' || $channel === '') {
        return false;
    }
    $token = ghazal_seo_mm_login();
    if ($token === '') {
        return false;
    }
    $got = ghazal_seo_mm_request('POST', '/api/v4/posts', [
        'channel_id' => $channel,
        'message' => $message,
    ], $token);
    return !empty($got['ok']);
}

add_filter('cron_schedules', static function ($schedules) {
    if (!isset($schedules['weekly'])) {
        $schedules['weekly'] = [
            'interval' => 7 * DAY_IN_SECONDS,
            'display' => 'Once Weekly',
        ];
    }
    return $schedules;
});

add_action('init', static function () {
    $force = isset($_GET['ghazal_seo_apply']);
    ghazal_seo_apply_persisted($force);
    if ($force && !headers_sent()) {
        header('X-Ghazal-Seo-Applied: ' . GHAZAL_SEO_VERSION);
    }
    if (!wp_next_scheduled('ghazal_seo_weekly_apply')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'weekly', 'ghazal_seo_weekly_apply');
    }
    if (!wp_next_scheduled('ghazal_seo_daily_watch')) {
        wp_schedule_event(time() + 1800, 'daily', 'ghazal_seo_daily_watch');
    }
}, 20);

add_action('ghazal_seo_daily_watch', static function () {
    $report = ghazal_seo_watch_run();
    update_option('ghazal_seo_watch_last', $report, false);
    ghazal_seo_mm_post(ghazal_seo_watch_message($report, 'روزانه'));
    if (!$report['ok']) {
        error_log('Ghazal SEO-DAILY-WATCH FAIL: ' . implode(' | ', $report['failed']));
    }
});

add_action('ghazal_seo_weekly_apply', static function () {
    ghazal_seo_apply_persisted(true);
    $report = ghazal_seo_watch_run();
    update_option('ghazal_seo_watch_last', $report, false);
    ghazal_seo_mm_post(ghazal_seo_watch_message($report, 'هفتگی'));
    if (!$report['ok']) {
        error_log('Ghazal SEO-WATCH FAIL: ' . implode(' | ', $report['failed']));
    }
});

add_action('template_redirect', static function () {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $path = $path === '' ? '/' : $path;
    $map = ghazal_seo_redirect_map();
    if (isset($map[$path])) {
        wp_safe_redirect(home_url($map[$path]), 301);
        exit;
    }
    $decoded = urldecode($path);
    if (isset($map[$decoded])) {
        wp_safe_redirect(home_url($map[$decoded]), 301);
        exit;
    }
    if (preg_match('#/پکیچ-آموزشی-اختصاصی-غزال/?$#u', $decoded)) {
        wp_safe_redirect(home_url('/پکیج-آموزشی-اختصاصی-غزال/'), 301);
        exit;
    }
}, 1);

add_filter('rank_math/frontend/description', static function ($description) {
    $id = (int) get_queried_object_id();
    $map = ghazal_seo_meta_map();
    if ($id && isset($map[$id]['description'])) {
        return $map[$id]['description'];
    }
    $description = html_entity_decode((string) $description, ENT_QUOTES, 'UTF-8');
    $description = preg_replace('/^14$/', '', $description);
    return ghazal_seo_fix_typos($description);
});

add_filter('rank_math/frontend/title', static function ($title) {
    $id = (int) get_queried_object_id();
    $map = ghazal_seo_meta_map();
    if ($id && isset($map[$id]['title'])) {
        return $map[$id]['title'];
    }
    return ghazal_seo_fix_typos((string) $title);
});

add_filter('the_content', static function ($content) {
    if (!is_singular()) {
        return $content;
    }
    $content = ghazal_seo_fix_typos((string) $content);
    $content = ghazal_seo_prepend_book_intro($content);
    $id = (int) get_the_ID();
    $h1s = ghazal_seo_h1_map();
    if (isset($h1s[$id]) && !preg_match('/<h1\b/i', $content)) {
        $content = '<h1 class="ghazal-seo-h1">' . esc_html($h1s[$id]) . '</h1>' . $content;
    }
    if (!is_page('amoozeshgah-zabane-shahrrey') && strpos($content, 'ghazal-seo-local') === false) {
        $box_ids = [5783, 9977, 9729, 10103, 7713, 6143, 6812, 8356];
        if (is_front_page() || in_array($id, $box_ids, true)) {
            $content .= ghazal_seo_local_box_html();
        }
    }
    return $content;
}, 12);

add_filter('elementor/frontend/the_content', static function ($content) {
    $content = ghazal_seo_fix_typos((string) $content);
    $content = ghazal_seo_prepend_book_intro($content);
    $id = (int) get_the_ID();
    $h1s = ghazal_seo_h1_map();
    if (isset($h1s[$id]) && !preg_match('/<h1\b/i', $content)) {
        $content = '<h1 class="ghazal-seo-h1">' . esc_html($h1s[$id]) . '</h1>' . $content;
    }
    if (!is_page('amoozeshgah-zabane-shahrrey') && strpos($content, 'ghazal-seo-local') === false) {
        $box_ids = [5783, 9977, 9729, 10103, 7713, 6143, 6812, 8356];
        if (is_front_page() || in_array($id, $box_ids, true)) {
            $content .= ghazal_seo_local_box_html();
        }
    }
    return $content;
}, 12);

add_action('loop_start', static function () {
    if (is_post_type_archive('teacher') && !did_action('ghazal_seo_teacher_h1')) {
        echo '<h1 class="ghazal-seo-h1">مدرسان آموزشگاه زبان غزال</h1>';
        do_action('ghazal_seo_teacher_h1');
    }
});

add_filter('body_class', static function ($classes) {
    $slugs = [
        'amoozeshgah-zabane-shahrrey',
        'kelas-english-shahrrey',
        'kelas-almani-shahrrey',
        'ghazal-school',
    ];
    foreach ($slugs as $slug) {
        if (is_page($slug)) {
            $classes[] = 'ghazal-seo-spoke';
            break;
        }
    }
    return $classes;
});

// Prevent RSS feeds from cluttering Search Console "Crawled - currently not indexed"
add_action('template_redirect', static function () {
    if (is_feed()) {
        header('X-Robots-Tag: noindex, follow', true);
    }
}, 1);

add_action('wp_head', static function () {
    echo "<style id=\"ghazal-seo\">.ghazal-seo-h1{font-size:1.75rem;margin:0 0 1rem}.ghazal-seo-book-intro{margin:0 0 1.25rem;line-height:2}.ghazal-seo-local{margin:1.5rem 0;padding:1rem 1.25rem;border:1px solid #e8e8e8;border-radius:8px;background:#fafafa}.shkrn-archive-title-desc.woocommerce-products-header{display:none!important}.page-id-spoke .page-title-shkrn.entry-title,body.ghazal-seo-spoke .page-title-shkrn.entry-title{display:none!important}</style>\n";
    $local_pages = [
        'amoozeshgah-zabane-shahrrey',
        'kelas-english-shahrrey',
        'kelas-almani-shahrrey',
        'ghazal-school',
    ];
    $is_spoke = false;
    foreach ($local_pages as $slug) {
        if (is_page($slug)) {
            $is_spoke = true;
            break;
        }
    }
    // Emit standalone EducationalOrganization JSON-LD only on spoke pages (front page is enriched inside Rank Math's single graph to avoid duplicate org nodes)
    if ($is_spoke) {
        $payload = [
            '@context' => 'https://schema.org',
            '@type' => 'EducationalOrganization',
            'name' => 'آموزشگاه زبان غزال',
            'url' => home_url('/'),
            'telephone' => '+98-21-55912206',
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => 'خیابان ۲۴ متری، خیابان پیلغوش، خیابان شیرمحمدی، پلاک ۱۴',
                'addressLocality' => 'شهرری',
                'addressRegion' => 'تهران',
                'addressCountry' => 'IR',
            ],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => GHAZAL_SEO_LAT,
                'longitude' => GHAZAL_SEO_LNG,
            ],
            'hasMap' => 'https://maps.google.com/?q=' . GHAZAL_SEO_LAT . ',' . GHAZAL_SEO_LNG,
            'openingHours' => 'Sa-Th 09:00-21:00',
            'areaServed' => ['شهرری', 'دولت‌آباد', 'باقرشهر', 'کهریزک', 'جنوب تهران'],
        ];
        echo '<script type="application/ld+json" class="ghazal-seo-jsonld">'
            . wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "</script>\n";
    }
    // Course schema for key course landing pages
    $course_schemas = [
        'kelas-english-shahrrey' => [
            'name' => 'دوره آموزش زبان انگلیسی در شهرری (حضوری و آنلاین)',
            'description' => 'کلاس زبان انگلیسی نوجوانان، بزرگسالان و آیلتس با کتاب‌های Connectivity، Wider World و تعیین سطح تخصصی در آموزشگاه زبان غزال شهرری.',
        ],
        'kelas-almani-shahrrey' => [
            'name' => 'دوره آموزش زبان آلمانی در شهرری (A1 تا B2)',
            'description' => 'کلاس زبان آلمانی حضوری و آنلاین در شهرری با کتاب Menschen برای مهاجرت تحصیلی، کاری و آزمون گوته.',
        ],
        'ghazal-school' => [
            'name' => 'دوره فونیکس و زبان انگلیسی کودکان در شهرری (مدرسه زبان غزال)',
            'description' => 'آموزش زبان انگلیسی کودکان ۵ تا ۱۱ سال با متد فونیکس (Phonics) و کتاب Let\'s Go در محیطی جدا از بزرگسالان.',
        ],
        'course-ttc' => [
            'name' => 'دوره تربیت مدرس زبان انگلیسی (TTC) در شهرری',
            'description' => 'دوره عملی تربیت مدرس زبان (TTC) در آموزشگاه زبان غزال شهرری با کارگاه‌های تدریس و بازخورد تخصصی.',
        ],
    ];
    foreach ($course_schemas as $c_slug => $c_info) {
        if (is_page($c_slug)) {
            $course_ld = [
                '@context' => 'https://schema.org',
                '@type' => 'Course',
                'name' => $c_info['name'],
                'description' => $c_info['description'],
                'provider' => [
                    '@type' => 'EducationalOrganization',
                    'name' => 'آموزشگاه زبان غزال',
                    'sameAs' => home_url('/'),
                ],
                'inLanguage' => 'fa',
            ];
            echo '<script type="application/ld+json" class="ghazal-seo-course">'
                . wp_json_encode($course_ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                . "</script>\n";
            break;
        }
    }
    $faq_rows = [];
    if (is_page('amoozeshgah-zabane-shahrrey')) {
        $faq_rows = ghazal_seo_faq_items();
    } elseif (is_page('kelas-english-shahrrey')) {
        $faq_rows = ghazal_seo_english_faq_items();
    } elseif (is_page('kelas-almani-shahrrey')) {
        $faq_rows = ghazal_seo_german_faq_items();
    }
    if ($faq_rows !== []) {
        $faq = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => [],
        ];
        foreach ($faq_rows as $row) {
            $faq['mainEntity'][] = [
                '@type' => 'Question',
                'name' => $row['q'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $row['a'],
                ],
            ];
        }
        echo '<script type="application/ld+json" class="ghazal-seo-faq">'
            . wp_json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "</script>\n";
    }
}, 20);

add_filter('woocommerce_page_title', static function ($title) {
    if (function_exists('is_shop') && is_shop()) {
        return 'فروشگاه کتاب آموزشگاه زبان غزال';
    }
    return $title;
});

add_action('send_headers', static function () {
    if (is_admin() || headers_sent()) {
        return;
    }
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
});

add_action('template_redirect', static function () {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }
    $is_spoke = is_page(['amoozeshgah-zabane-shahrrey', 'kelas-english-shahrrey', 'kelas-almani-shahrrey', 'ghazal-school']);
    $hide_theme_h1 = $is_spoke || is_page(ghazal_seo_hide_theme_h1_ids());
    $mapped_h1 = '';
    $queried_id = (int) get_queried_object_id();
    $h1s = ghazal_seo_h1_map();
    if ($queried_id && isset($h1s[$queried_id])) {
        $mapped_h1 = $h1s[$queried_id];
    }
    ob_start(static function ($html) use ($hide_theme_h1, $mapped_h1) {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        // Ensure <html lang="fa-IR" dir="rtl"> is always present (fixes missing lang/dir on blog posts)
        if (preg_match('/<html\b[^>]*>/i', $html, $m) && stripos($m[0], 'lang=') === false) {
            $html = preg_replace('/<html\b/i', '<html lang="fa-IR" dir="rtl"', $html, 1);
        }
        // Remove theme's duplicate title H1 when the page already has an intended H1
        if ($hide_theme_h1) {
            $html = preg_replace('/<h1\b[^>]*class=["\'][^"\']*page-title-shkrn[^"\']*["\'][^>]*>.*?<\/h1>/is', '', $html, 1);
        }
        $html = str_replace(['Ready for fce', 'Reday for cae'], ['Ready for FCE', 'Ready for CAE'], $html);
        // Elementor canvas pages can skip the content filters; add the mapped H1 if the page still has none
        if ($mapped_h1 !== '' && !preg_match('/<h1\b/i', $html)) {
            $h1 = '<h1 class="ghazal-seo-h1">' . esc_html($mapped_h1) . '</h1>';
            $replaced = preg_replace('/(<div[^>]*class=["\'][^"\']*elementor[^"\']*["\'][^>]*>)/i', '$1' . $h1, $html, 1, $count);
            if (is_string($replaced) && !empty($count)) {
                $html = $replaced;
            }
        }
        return ghazal_seo_fix_typos($html);
    });
}, 20);

add_filter('rank_math/frontend/robots', static function ($robots) {
    if (is_singular('post') && in_array((int) get_queried_object_id(), ghazal_seo_expired_event_ids(), true)) {
        $robots['index'] = 'noindex';
        $robots['follow'] = 'follow';
        unset($robots['max-snippet'], $robots['max-video-preview'], $robots['max-image-preview']);
    }
    if (function_exists('is_shop') && is_shop()) {
        $q = new WP_Query([
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        if (!$q->have_posts()) {
            $robots['index'] = 'noindex';
        }
    }
    return $robots;
});

add_filter('rank_math/json_ld', static function ($data, $jsonld = null) {
    unset($jsonld);
    if (!is_array($data)) {
        return $data;
    }
    foreach ($data as $key => $node) {
        if (!is_array($node)) {
            continue;
        }
        $types = isset($node['@type']) ? (array) $node['@type'] : [];
        if (!array_intersect($types, ['Organization', 'EducationalOrganization', 'LocalBusiness'])) {
            continue;
        }
        $data[$key]['geo'] = [
            '@type' => 'GeoCoordinates',
            'latitude' => GHAZAL_SEO_LAT,
            'longitude' => GHAZAL_SEO_LNG,
        ];
        $data[$key]['hasMap'] = 'https://maps.google.com/?q=' . GHAZAL_SEO_LAT . ',' . GHAZAL_SEO_LNG;
        $data[$key]['openingHours'] = 'Sa-Th 09:00-21:00';
        $data[$key]['areaServed'] = ['شهرری', 'دولت‌آباد', 'باقرشهر', 'کهریزک', 'جنوب تهران'];
        if (empty($node['address'])) {
            $data[$key]['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => 'خیابان ۲۴ متری، خیابان پیلغوش، خیابان شیرمحمدی، پلاک ۱۴',
                'addressLocality' => 'شهرری',
                'addressRegion' => 'تهران',
                'addressCountry' => 'IR',
            ];
        }
        if (empty($node['telephone'])) {
            $data[$key]['telephone'] = '+98-21-55912206';
        }
    }
    return $data;
}, 99, 2);

add_filter('rank_math/frontend/canonical', static function ($canonical) {
    if (!is_string($canonical) || $canonical === '') {
        return $canonical;
    }
    $decoded = urldecode($canonical);
    return esc_url_raw($decoded);
});

add_filter('rank_math/sitemap/excluded_post_types', static function ($types) {
    if (is_array($types)) {
        unset($types['product']);
    }
    return $types;
});

add_filter('rank_math/sitemap/posts_to_exclude', static function ($excluded) {
    if (!is_array($excluded)) {
        $excluded = [];
    }
    return array_values(array_unique(array_merge(array_map('intval', $excluded), ghazal_seo_expired_event_ids())));
});

add_filter('rank_math/sitemap/entry', static function ($url, $type, $object) {
    if ($type === 'post' && is_object($object) && isset($object->ID) && in_array((int) $object->ID, ghazal_seo_expired_event_ids(), true)) {
        return false;
    }
    return $url;
}, 10, 3);

add_action('init', static function () {
    if (get_option('ghazal_seo_sitemap_flush') === 'expired-events-1401-1404') {
        return;
    }
    if (class_exists('\RankMath\Sitemap\Cache') && method_exists('\RankMath\Sitemap\Cache', 'invalidate_storage')) {
        \RankMath\Sitemap\Cache::invalidate_storage();
    }
    if (has_action('litespeed_purge_all')) {
        do_action('litespeed_purge_all');
    }
    update_option('ghazal_seo_sitemap_flush', 'expired-events-1401-1404', false);
}, 40);

add_action('init', static function () {
    if (get_option('ghazal_seo_cache_flush') === 'survey-technique-8047-6194') {
        return;
    }
    if (has_action('litespeed_purge_all')) {
        do_action('litespeed_purge_all');
    }
    update_option('ghazal_seo_cache_flush', 'survey-technique-8047-6194', false);
}, 41);

// Prevent RSS feeds from cluttering Search Console "Crawled - currently not indexed"
add_action('template_redirect', static function () {
    if (is_feed()) {
        header('X-Robots-Tag: noindex, follow', true);
    }
}, 1);

add_action('wp_head', static function () {
    if (is_admin() || !is_singular(['post', 'page'])) {
        return;
    }
    echo <<<'CSS'
<style id="gz-editorial-prose">
article.content-single-shkrn,
article.posts-content-shkrn,
.single-page-main-part .content-single-shkrn,
.entry-content,
.elementor-widget-theme-post-content {
  line-height: 2.05 !important;
  font-size: 16px !important;
  color: #1e293b;
}
article.content-single-shkrn p,
article.posts-content-shkrn p,
.single-page-main-part .content-single-shkrn p,
.entry-content p,
.elementor-widget-theme-post-content p {
  margin: 0 0 18px !important;
  line-height: 2.05 !important;
  color: #334155;
}
article.content-single-shkrn h1,
article.posts-content-shkrn h1,
.single-page-main-part .content-single-shkrn h1 {
  margin: 0 0 22px !important;
  font-size: 1.65rem !important;
  font-weight: 800 !important;
  line-height: 1.5 !important;
  color: #0f172a !important;
}
article.content-single-shkrn h2,
article.posts-content-shkrn h2,
.single-page-main-part .content-single-shkrn h2,
.entry-content h2,
.elementor-widget-theme-post-content h2 {
  margin: 36px 0 16px !important;
  padding: 0 0 10px !important;
  border-bottom: 2px solid rgba(225, 29, 72, 0.2) !important;
  font-size: 1.28rem !important;
  font-weight: 800 !important;
  line-height: 1.55 !important;
  color: #0f172a !important;
}
article.content-single-shkrn h3,
article.posts-content-shkrn h3,
.single-page-main-part .content-single-shkrn h3,
.entry-content h3,
.elementor-widget-theme-post-content h3 {
  margin: 26px 0 10px !important;
  font-size: 1.06rem !important;
  font-weight: 800 !important;
  line-height: 1.65 !important;
  color: #1e293b !important;
}
article.content-single-shkrn ul,
article.content-single-shkrn ol,
article.posts-content-shkrn ul,
article.posts-content-shkrn ol,
.entry-content ul,
.entry-content ol {
  margin: 14px 0 22px !important;
  padding-right: 22px !important;
  padding-left: 0 !important;
}
article.content-single-shkrn li,
article.posts-content-shkrn li,
.entry-content li {
  margin: 0 0 11px !important;
  line-height: 1.95 !important;
  color: #334155;
}
article.content-single-shkrn a:not(.button):not(.btn),
article.posts-content-shkrn a:not(.button):not(.btn),
.entry-content a:not(.button):not(.btn) {
  color: #be123c !important;
  text-decoration: underline !important;
  text-underline-offset: 4px !important;
  font-weight: 600;
}
article.content-single-shkrn a:not(.button):not(.btn):hover,
article.posts-content-shkrn a:not(.button):not(.btn):hover {
  color: #881337 !important;
}
article.content-single-shkrn table,
article.posts-content-shkrn table,
.single-page-main-part .content-single-shkrn table,
.entry-content table,
.elementor-widget-theme-post-content table {
  width: 100% !important;
  border-collapse: separate !important;
  border-spacing: 0 !important;
  margin: 26px 0 30px !important;
  border: 1px solid #cbd5e1 !important;
  border-radius: 14px !important;
  overflow: hidden;
  background: #ffffff !important;
  font-size: 0.92rem !important;
  box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
}
article.content-single-shkrn thead th,
article.posts-content-shkrn thead th,
.entry-content thead th {
  background: #0f172a !important;
  color: #ffffff !important;
  font-weight: 700 !important;
  padding: 13px 16px !important;
  text-align: right !important;
  border-bottom: 2px solid #e11d48 !important;
  white-space: nowrap;
}
article.content-single-shkrn tbody td,
article.posts-content-shkrn tbody td,
.entry-content tbody td {
  padding: 13px 16px !important;
  border-bottom: 1px solid #e2e8f0 !important;
  border-left: 1px solid #f1f5f9 !important;
  vertical-align: top !important;
  line-height: 1.85 !important;
  color: #334155 !important;
}
article.content-single-shkrn tbody td:last-child,
article.posts-content-shkrn tbody td:last-child,
.entry-content tbody td:last-child {
  border-left: 0 !important;
}
article.content-single-shkrn tbody tr:nth-child(even) td,
article.posts-content-shkrn tbody tr:nth-child(even) td,
.entry-content tbody tr:nth-child(even) td {
  background: #f8fafc !important;
}
article.content-single-shkrn tbody tr:last-child td,
article.posts-content-shkrn tbody tr:last-child td,
.entry-content tbody tr:last-child td {
  border-bottom: 0 !important;
}
@media (max-width: 768px) {
  article.content-single-shkrn,
  article.posts-content-shkrn { font-size: 15px !important; }
  article.content-single-shkrn h1,
  article.posts-content-shkrn h1 { font-size: 1.35rem !important; }
  article.content-single-shkrn h2,
  article.posts-content-shkrn h2 { font-size: 1.15rem !important; margin-top: 28px !important; }
  article.content-single-shkrn table,
  article.posts-content-shkrn table,
  .entry-content table { display: block !important; overflow-x: auto !important; -webkit-overflow-scrolling: touch; }
  article.content-single-shkrn thead th,
  article.content-single-shkrn tbody td,
  article.posts-content-shkrn thead th,
  article.posts-content-shkrn tbody td { padding: 10px 12px !important; font-size: 0.85rem !important; }
}
/* Homepage course cards (box-flag): clean gap & subtle hover lift without overlapping neighbors */
.elementor-element-aae0bd3 > .elementor-container {
  gap: 18px !important;
}
.elementor-element-aae0bd3 > .elementor-container > .elementor-column {
  flex: 1 1 0 !important;
  width: auto !important;
  padding: 0 !important;
}
.elementor-element-aae0bd3 .box-flag.e-transform > .elementor-widget-container {
  --e-transform-scaleX: 1 !important;
  --e-transform-scaleY: 1 !important;
  transform: translateY(0) !important;
  transition: transform 180ms cubic-bezier(0.23, 1, 0.32, 1), box-shadow 180ms ease !important;
}
@media (hover: hover) and (pointer: fine) {
  .elementor-element-aae0bd3 .box-flag.e-transform:hover > .elementor-widget-container {
    --e-transform-scaleX: 1 !important;
    --e-transform-scaleY: 1 !important;
    transform: translateY(-4px) !important;
    box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12) !important;
  }
}
@media (max-width: 768px) {
  .elementor-element-aae0bd3 > .elementor-container {
    flex-direction: column !important;
    gap: 12px !important;
  }
}
</style>
CSS;
}, 9999);

add_action('wp_footer', static function () {
    if (is_admin()) {
        return;
    }
    echo <<<'JS'
<script>
(function(){
  var boxes=document.querySelectorAll('.elementor-countdown-wrapper');
  boxes.forEach(function(box){
    var nums=box.querySelectorAll('.elementor-countdown-digits');
    if(!nums.length) return;
    var allZero=true;
    nums.forEach(function(n){ if(String(n.textContent||'').replace(/\s+/g,'')!=='0') allZero=false; });
    if(allZero){ var w=box.closest('.elementor-widget-countdown')||box; w.style.display='none'; }
  });
})();
</script>
JS;
}, 99);
