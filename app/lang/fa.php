<?php
// Persian UI strings shared across screens (enums, navigation, flash/validation messages).
// Screen-specific copy lives in the view templates. Keys are dotted: area.meaning.
return [
    // Navigation
    'nav.dashboard'   => 'پیشخوان',
    'nav.athletes'    => 'ورزشکاران',
    'nav.classes'     => 'کلاس‌ها',
    'nav.enrollments' => 'ثبت‌نام کلاس',
    'nav.sports'      => 'رشته‌های ورزشی',
    'nav.coaches'     => 'مربیان',
    'nav.attendance'  => 'حضور و غیاب',
    'nav.account'     => 'حساب کاربری',
    'nav.finance'     => 'شهریه و پرداخت',
    'nav.reports'     => 'گزارش‌ها',
    'nav.users'       => 'مدیران سامانه',
    'nav.settings'    => 'تنظیمات',
    'nav.logout'      => 'خروج',
    'nav.schedule'    => 'برنامه هفتگی',
    'nav.sms'         => 'پیامک',
    'nav.backup'      => 'پشتیبان و داده',
    'nav.audit'       => 'گزارش فعالیت‌ها',
    'nav.kiosk'       => 'کیوسک ورود',
    'nav.plans'       => 'اشتراک‌ها و بسته‌ها',
    'nav.transactions' => 'پرداخت آنلاین',
    'nav.analytics'   => 'تحلیل و حق‌الزحمه',
    'nav.notifications' => 'اعلان‌ها',

    // Roles
    'role.admin' => 'مدیر',
    'role.coach' => 'مربی',

    // Gender
    'gender.male'   => 'آقا',
    'gender.female' => 'خانم',

    // Weekdays, Persian week order (index 0 = Saturday)
    'day.0' => 'شنبه', 'day.1' => 'یکشنبه', 'day.2' => 'دوشنبه', 'day.3' => 'سه‌شنبه',
    'day.4' => 'چهارشنبه', 'day.5' => 'پنجشنبه', 'day.6' => 'جمعه',
    'dayshort.0' => 'ش', 'dayshort.1' => 'ی', 'dayshort.2' => 'د', 'dayshort.3' => 'س',
    'dayshort.4' => 'چ', 'dayshort.5' => 'پ', 'dayshort.6' => 'ج',

    // Fee periods
    'fee.session' => 'هر جلسه',
    'fee.monthly' => 'ماهانه',
    'fee.term'    => 'هر دوره',
    'fee.once'    => 'یک‌بار (ثبت‌نام)',

    // Enrollment status
    'enr.active'    => 'فعال',
    'enr.ended'     => 'پایان‌یافته',
    'enr.cancelled' => 'لغوشده',

    // Attendance status
    'att.present' => 'حاضر',
    'att.late'    => 'با تأخیر',
    'att.absent'  => 'غایب',
    'att.excused' => 'غیبت موجه',

    // Finance
    'pay.cash'     => 'نقدی',
    'pay.card'     => 'کارت‌خوان',
    'pay.transfer' => 'کارت‌به‌کارت / حواله',
    'pay.other'    => 'سایر',
    'pay.online'   => 'درگاه آنلاین',
    'charge.tuition' => 'شهریه',
    'charge.manual'  => 'دستی',
    'charge.plan'    => 'اشتراک',
    'state.paid'    => 'پرداخت‌شده',
    'state.partial' => 'پرداخت ناقص',
    'state.unpaid'  => 'پرداخت‌نشده',
    'state.overdue' => 'معوق',
    'state.void'    => 'باطل‌شده',
    'v.amount'      => 'مبلغ معتبر وارد کنید (فقط عدد، بزرگ‌تر از صفر).',
    'v.discount'    => 'تخفیف نمی‌تواند بیشتر از مبلغ باشد.',
    'v.pct'         => 'درصد باید بین ۰ تا ۱۰۰ باشد.',

    // Generic
    'status.active'   => 'فعال',
    'status.inactive' => 'غیرفعال',
    'common.save'     => 'ذخیره',
    'common.cancel'   => 'انصراف',
    'common.edit'     => 'ویرایش',
    'common.delete'   => 'حذف',
    'common.search'   => 'جستجو',
    'common.none'     => '—',
    'currency.toman'  => 'تومان',

    // Flash messages
    'flash.saved'         => 'تغییرات ذخیره شد.',
    'flash.created'       => 'با موفقیت ثبت شد.',
    'flash.deleted'       => 'حذف شد.',
    'flash.csrf'          => 'نشست فرم منقضی شده است؛ لطفاً دوباره تلاش کنید.',
    'flash.forbidden'     => 'به این بخش دسترسی ندارید.',
    'flash.notfound'      => 'مورد درخواستی پیدا نشد.',
    'flash.in_use'        => 'این مورد در جای دیگری استفاده شده و قابل حذف نیست؛ می‌توانید آن را غیرفعال کنید.',
    'flash.class_full'    => 'ظرفیت این کلاس تکمیل است.',
    'flash.already_enrolled' => 'این ورزشکار هم‌اکنون در این کلاس ثبت‌نام فعال دارد.',
    'flash.login_failed'  => 'نام کاربری یا رمز عبور اشتباه است.',
    'flash.login_locked'  => 'تعداد تلاش‌های ناموفق زیاد بود. لطفاً ۱۵ دقیقه دیگر دوباره امتحان کنید.',
    'flash.password_changed' => 'رمز عبور تغییر کرد.',

    // Validation
    'v.required'     => 'این فیلد الزامی است.',
    'v.date'         => 'تاریخ معتبر نیست (نمونه: ۱۴۰۵/۰۱/۱۵).',
    'v.time'         => 'ساعت معتبر نیست (نمونه: ۱۷:۳۰).',
    'v.mobile'       => 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.',
    'v.mobile_required' => 'شماره موبایل الزامی است؛ ۱۱ رقم و با ۰۹ شروع شود (مثل ۰۹۱۲۱۲۳۴۵۶۷).',
    'v.phone'        => 'شماره تلفن معتبر نیست.',
    'v.ncode'        => 'کد ملی معتبر نیست.',
    'v.ncode_taken'  => 'این کد ملی قبلاً ثبت شده است.',
    'v.number'       => 'عدد معتبر وارد کنید.',
    'v.positive'     => 'عدد باید بزرگ‌تر از صفر باشد.',
    'v.days'         => 'حداقل یک روز هفته را انتخاب کنید.',
    'v.time_order'   => 'ساعت پایان باید بعد از ساعت شروع باشد.',
    'v.date_order'   => 'تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.',
    'v.too_long'     => 'متن وارد شده بیش از حد طولانی است.',
    'v.username'     => 'نام کاربری فقط حروف انگلیسی، عدد، نقطه و خط تیره (۳ تا ۶۰ کاراکتر).',
    'v.username_taken' => 'این نام کاربری قبلاً استفاده شده است.',
    'v.password'     => 'رمز عبور باید حداقل ۸ کاراکتر باشد.',
    'v.password_match' => 'تکرار رمز عبور یکسان نیست.',
    'v.password_current' => 'رمز عبور فعلی اشتباه است.',
    'v.photo'        => 'عکس باید JPG، PNG یا WebP و حداکثر ۲ مگابایت باشد.',
    'v.choice'       => 'گزینه انتخاب‌شده معتبر نیست.',
    'v.metric'       => 'حداقل یکی از وزن، شاخص یا امتیاز را وارد کنید.',
    'v.metric_pair'  => 'نام شاخص و مقدار آن را با هم وارد کنید.',
    'v.score'        => 'امتیاز باید بین ۰ تا ۱۰۰ باشد.',
    'v.form'         => 'لطفاً خطاهای فرم را بررسی کنید.',
];
