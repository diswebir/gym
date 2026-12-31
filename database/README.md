# پایگاه داده

ویزارد نصب جداول را به‌صورت خودکار می‌سازد؛ نیازی به اجرای دستی SQL نیست.

- روی cPanel: **MySQL / MariaDB** با `utf8mb4`
- برای توسعه محلی: **SQLite** در `storage/gym.sqlite`

جداول اصلی: `users`, `athletes`, `disciplines`, `athlete_disciplines`, `coaches`, `classes`, `enrollments`, `attendance`, `progress_entries`, `activities`, `settings`.

قبل از هر تغییر دستی در ساختار دیتابیس از اطلاعات پشتیبان بگیرید.
