# ربات بله — Zinati Bot

ربات پیام‌رسان **بله** برای جمع‌آوری لید، ثبت‌نام در سرویس‌ها و مدیریت کاربران از طریق پنل ادمین.

## قابلیت‌ها

### ربات (کاربر نهایی)
- ثبت‌نام **وبینار**
- دریافت **هدیه** (لینک دوره)
- درخواست **کوچینگ و مشاوره**
- جمع‌آوری نام، شماره تماس، وضعیت شغلی و درآمد
- ذخیره شماره به فرمت یکسان `09xxxxxxxxx` (تبدیل خودکار از `98...`)
- **فقط کاربرانی که مسیر را کامل کنند** در دیتابیس ذخیره می‌شوند

### پنل مدیریت (`/admin`)
- داشبورد آمار کاربران
- لیست کاربران با **جستجو** و **تاریخ شمسی**
- حذف کاربر
- خروجی **CSV**
- **ارسال همگانی**: متن، عکس، ویدیو + کپشن
- فیلتر مخاطب: همه، سرویس، تاریخ، **کاربران انتخابی**

---

## پیش‌نیازها

| مورد | نسخه |
|------|------|
| PHP | 7.4+ (توصیه: 8.x) |
| MySQL / MariaDB | 5.7+ |
| Apache | با `mod_rewrite` و `AllowOverride` |
| افزونه PHP | `pdo_mysql`, `curl`, `json`, `fileinfo` |

---

## نصب

### 1. آپلود فایل‌ها روی سرور

تمام فایل‌های پروژه را در مسیر وب (مثلاً `public_html/zinati-bot/`) قرار دهید.

### 2. تنظیم config

فایل‌های زیر را بسازید یا ویرایش کنید:

**`config/database.php`**
```php
<?php
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database');
define('DB_USER', 'your_user');
define('DB_PASS', 'your_password');
define('DB_CHARSET', 'utf8mb4');
```

**`config/bot.php`**
```php
<?php
define('BOT_TOKEN', 'YOUR_BALE_BOT_TOKEN');
define('API_URL', 'https://tapi.bale.ai/bot' . BOT_TOKEN . '/');

define('WELCOME_MESSAGE', "*سلام! 👋\n\nبه ربات ما خوش آمدید.*");
define('WEBINAR_LINK', 'توضیحات وبینار...');
define('WEBINAR_TIME', 'نامشخص');
define('GIFT_CHANNEL', 'https://ble.ir/your-link');
define('CONTACT_MESSAGE', "*✅ اطلاعات شما ثبت شد.*");
```

### 3. دسترسی پوشه‌ها

```bash
chmod 755 storage/sessions
chmod 755 storage/uploads
```

### 4. ایجاد دیتابیس

از **ترمینال/SSH** (نه مرورگر):

```bash
php install.php
```

اطلاعات ورود پیش‌فرض ادمین:
- نام کاربری: `admin`
- رمز عبور: `Admin@123`

> ⚠️ بلافاصله بعد از نصب رمز را تغییر دهید.

### 5. به‌روزرسانی دیتابیس (پروژه‌های قبلی)

```bash
php migrate-broadcast-media.php
```

### 6. تنظیم Webhook بله

آدرس webhook:

```
https://yourdomain.com/zinati-bot/webhook.php
```

با API بله یا `@BotFather` در بله، webhook را روی این URL تنظیم کنید.

---

## اسکریپت‌های نگهداری (فقط CLI)

| اسکریپت | کاربرد |
|---------|--------|
| `install.php` | نصب اولیه جداول |
| `migrate-broadcast-media.php` | افزودن ستون‌های media به broadcasts |
| `cleanup.php` | حذف رکوردهای ناقص قدیمی |
| `normalize-phones.php` | یکسان‌سازی شماره‌ها به فرمت `09...` |

> این فایل‌ها از طریق `.htaccess` از دسترسی وب مسدود شده‌اند.

### انتقال فایل‌های آپلود قدیمی

اگر قبلاً فایل‌ها در `uploads/` یا `storage/broadcasts/` بودند:

```bash
mkdir -p storage/uploads
mv uploads/* storage/uploads/ 2>/dev/null
mv storage/broadcasts/* storage/uploads/ 2>/dev/null
chmod 755 storage/uploads
```

---

## ساختار پروژه

```
zinati-bot/
├── webhook.php              # نقطه ورود webhook بله
├── install.php              # نصب دیتابیس
├── config/
│   ├── bot.php              # توکن و پیام‌های ربات
│   └── database.php         # اتصال MySQL
├── src/
│   ├── BotHandler.php       # منطق مکالمه
│   ├── SessionStore.php     # وضعیت موقت (قبل از complete)
│   ├── UserManager.php      # مدیریت کاربران
│   ├── BroadcastManager.php # ارسال همگانی
│   ├── PhoneNormalizer.php  # نرمال‌سازی شماره
│   ├── JalaliDate.php       # تاریخ شمسی
│   └── ...
├── admin/
│   ├── login.php            # ورود پنل
│   ├── index.php            # داشبورد
│   └── broadcast.php        # پیام همگانی
├── assets/
│   └── style.css
└── storage/
    ├── sessions/            # session موقت کاربران
    └── uploads/             # فایل‌های آپلود شده (عکس/ویدیو broadcast)
```

---

## جریان کار ربات

```
/start → منوی سرویس‌ها
  ├── وبینار    → نام → شماره → ✅ تکمیل
  ├── هدیه      → نام → شماره → ✅ تکمیل
  └── کوچینگ    → نام → شماره → وضعیت شغلی → (درآمد) → ✅ تکمیل
```

تا قبل از **تکمیل (complete)**، اطلاعات فقط در `storage/sessions/` نگه‌داری می‌شود.

---

## امنیت

- فایل‌های `.htaccess` دسترسی وب به `config/`، `src/`، `storage/` و اسکریپت‌های CLI را مسدود می‌کنند
- `config/bot.php` و `config/database.php` را در git commit نکنید (در `.gitignore` هستند)
- رمز پیش‌فرض ادمین را حتماً عوض کنید
- در صورت لو رفتن توکن، آن را در پنل بله revoke کنید

---

## پنل ادمین

```
https://yourdomain.com/zinati-bot/admin/login.php
```

---

## API بله

این پروژه از API رسمی بله استفاده می‌کند:

```
https://tapi.bale.ai/bot{TOKEN}/{method}
```

متدهای استفاده‌شده: `sendMessage`, `sendPhoto`, `sendVideo`, `answerCallbackQuery`

---

## عیب‌یابی

| مشکل | راه‌حل |
|------|--------|
| ربات پاسخ نمی‌دهد | webhook را چک کنید، `error_log` سرور را ببینید |
| خطای دیتابیس | `config/database.php` و دسترسی MySQL |
| session ذخیره نمی‌شود | permission پوشه `storage/sessions` |
| عکس/ویدیو ارسال نمی‌شود | permission پوشه `storage/uploads`، حجم فایل |
| Markdown نمایش داده نمی‌شود | از `*` برای bold در متن استفاده کنید |

---

## مجوز

پروژه اختصاصی — استفاده داخلی.
