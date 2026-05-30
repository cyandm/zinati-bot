<?php

require_once 'auth.php';
$auth->requireAuth();

require_once __DIR__ . '/../src/UserManager.php';
require_once __DIR__ . '/../src/BroadcastManager.php';
require_once __DIR__ . '/../src/AdminManager.php';
require_once __DIR__ . '/../src/JalaliDate.php';

$userManager = new UserManager();
$broadcastManager = new BroadcastManager();
$adminManager = new AdminManager();
$currentAdmin = $auth->user();

$flashMessage = '';
$flashType = 'info';

if (isset($_GET['logout'])) {
    $auth->logout();
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user_id'])) {
    $userId = (int) $_POST['delete_user_id'];

    if ($userManager->deleteUserById($userId)) {
        $adminManager->logActivity('delete_user', ['user_id' => $userId]);
        header('Location: index.php?deleted=1');
        exit;
    }

    header('Location: index.php?delete_error=1');
    exit;
}

if (isset($_GET['deleted'])) {
    $flashMessage = 'کاربر با موفقیت از دیتابیس حذف شد.';
    $flashType = 'success';
} elseif (isset($_GET['delete_error'])) {
    $flashMessage = 'حذف کاربر ناموفق بود. لطفاً دوباره تلاش کنید.';
    $flashType = 'error';
}

$users = $userManager->getAdminUserList();
$stats = $userManager->getUserStats();
$broadcasts = $broadcastManager->getAllBroadcasts(10);

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="users_' . JalaliDate::today('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($output, ['شناسه', 'نام کاربری', 'نام', 'نام خانوادگی', 'شماره تماس', 'نام کامل', 'سرویس', 'وضعیت شغلی', 'درآمد ماهانه', 'تاریخ ثبت']);

    foreach ($users as $user) {
        fputcsv($output, [
            $user['id'],
            $user['username'],
            $user['first_name'],
            $user['last_name'],
            $user['phone'],
            $user['full_name'],
            $user['services_csv'],
            $user['display_employment'],
            $user['display_income'],
            JalaliDate::format($user['created_at']),
        ]);
    }

    fclose($output);
    exit;
}

$statusLabels = [
    'completed' => 'تکمیل شده',
    'processing' => 'در حال ارسال',
    'pending' => 'در انتظار',
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>پنل مدیریت ربات بله</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>
    <div class="admin-container">
        <header class="admin-header">
            <div class="header-right">
                <h1>پنل مدیریت ربات بله</h1>
                <span class="admin-info">خوش آمدید، <?= htmlspecialchars($currentAdmin['full_name']) ?></span>
            </div>
            <div class="header-actions">
                <a href="broadcast.php" class="btn btn-primary">ارسال پیام همگانی</a>
                <a href="?export=1" class="btn btn-success">دانلود CSV</a>
                <a href="?logout=1" class="btn btn-danger">خروج</a>
            </div>
        </header>

        <?php if ($flashMessage): ?>
            <div class="alert alert-<?= htmlspecialchars($flashType) ?>"><?= htmlspecialchars($flashMessage) ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">👥</div>
                <div class="stat-info">
                    <h3><?= number_format($stats['total_users']) ?></h3>
                    <p>کل کاربران</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">📝</div>
                <div class="stat-info">
                    <h3><?= number_format($stats['webinar_count']) ?></h3>
                    <p>ثبت‌نام وبینار</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">🎁</div>
                <div class="stat-info">
                    <h3><?= number_format($stats['gift_count']) ?></h3>
                    <p>دریافت هدیه</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">💼</div>
                <div class="stat-info">
                    <h3><?= number_format($stats['coaching_count']) ?></h3>
                    <p>کوچینگ و مشاوره</p>
                </div>
            </div>
        </div>

        <?php if (!empty($broadcasts)): ?>
            <div class="section-header">
                <h2>آخرین پیام‌های همگانی</h2>
                <a href="broadcast.php" class="btn btn-sm btn-primary">مشاهده همه</a>
            </div>

            <div class="broadcasts-list">
                <?php foreach (array_slice($broadcasts, 0, 3) as $broadcast): ?>
                    <?php
                    $status = $broadcast['status'];
                    $badgeClass = $status === 'completed'
                        ? 'green'
                        : ($status === 'processing' ? 'blue' : 'orange');
                    $statusLabel = $statusLabels[$status] ?? htmlspecialchars($status);
                    $broadcastMediaLabels = ['text' => 'متن', 'photo' => 'عکس', 'video' => 'ویدیو'];
                    $broadcastMediaType = $broadcastMediaLabels[$broadcast['media_type'] ?? 'text'] ?? 'متن';
                    ?>
                    <div class="broadcast-item">
                        <div class="broadcast-header">
                            <span class="broadcast-date"><?= htmlspecialchars(JalaliDate::format($broadcast['created_at'])) ?></span>
                            <span class="badge badge-service"><?= htmlspecialchars($broadcastMediaType) ?></span>
                        </div>
                        <div class="broadcast-message">
                            <?= nl2br(htmlspecialchars(mb_substr($broadcast['message'], 0, 150))) ?>
                            <?= mb_strlen($broadcast['message']) > 150 ? '…' : '' ?>
                        </div>
                        <div class="broadcast-stats">
                            <span class="badge badge-<?= $badgeClass ?>"><?= $statusLabel ?></span>
                            <span>موفق: <?= number_format($broadcast['sent_count']) ?></span>
                            <span>ناموفق: <?= number_format($broadcast['failed_count']) ?></span>
                            <span>کل: <?= number_format($broadcast['total_users']) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="section-header">
            <h2>لیست کاربران</h2>
            <span class="admin-info" id="user-count"><?= number_format(count($users)) ?> کاربر</span>
        </div>

        <?php if (!empty($users)): ?>
            <div class="table-toolbar">
                <input
                    type="search"
                    id="user-list-search"
                    class="table-search"
                    placeholder="جستجو در نام، شماره تماس، سرویس و…"
                    autocomplete="off"
                >
            </div>
        <?php endif; ?>

        <div class="table-container">
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>شناسه</th>
                            <th>نام</th>
                            <th>شماره تماس</th>
                            <th>سرویس</th>
                            <th>وضعیت شغلی</th>
                            <th>درآمد</th>
                            <th>تاریخ ثبت</th>
                            <th class="col-actions">حذف</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="8" class="table-empty">هنوز کاربری ثبت نشده است.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <tr class="user-row">
                                    <td><?= (int) $user['id'] ?></td>
                                    <td><?= htmlspecialchars($user['full_name'] ?: '—') ?></td>
                                    <td dir="ltr" style="text-align: right;"><?= htmlspecialchars($user['phone'] ?: '—') ?></td>
                                    <td>
                                        <div class="service-badges">
                                            <?php if (empty($user['service_labels'])): ?>
                                                <span class="badge badge-service">—</span>
                                            <?php else: ?>
                                                <?php foreach ($user['service_labels'] as $serviceLabel): ?>
                                                    <span class="badge badge-service"><?= htmlspecialchars($serviceLabel) ?></span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($user['display_employment']) ?></td>
                                    <td><?= htmlspecialchars($user['display_income']) ?></td>
                                    <td><?= htmlspecialchars(JalaliDate::format($user['created_at'])) ?></td>
                                    <td class="col-actions">
                                        <form method="post" class="delete-user-form" onsubmit="return confirmDelete(this);">
                                            <input type="hidden" name="delete_user_id" value="<?= (int) $user['id'] ?>">
                                            <button
                                                type="submit"
                                                class="btn-delete"
                                                title="حذف کاربر"
                                                aria-label="حذف کاربر <?= htmlspecialchars($user['full_name'] ?: $user['phone'] ?: '') ?>">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6h14z"/>
                                                    <line x1="10" y1="11" x2="10" y2="17"/>
                                                    <line x1="14" y1="11" x2="14" y2="17"/>
                                                </svg>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="user-search-empty" hidden>
                                <td colspan="8" class="table-empty">نتیجه‌ای برای جستجوی شما یافت نشد.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <footer class="admin-footer">ربات پیام‌رسان بله — پنل مدیریت</footer>
    </div>

    <script>
        function confirmDelete(form) {
            const name = form.closest('tr').querySelector('td:nth-child(2)')?.textContent?.trim() || 'این کاربر';
            return confirm('آیا از حذف «' + name + '» از دیتابیس اطمینان دارید؟\nاین عمل قابل بازگشت نیست.');
        }

        (function () {
            const searchInput = document.getElementById('user-list-search');
            const userCount = document.getElementById('user-count');
            const emptyRow = document.getElementById('user-search-empty');
            const rows = document.querySelectorAll('.user-row');
            const totalUsers = rows.length;

            if (!searchInput || totalUsers === 0) {
                return;
            }

            function normalizeDigits(value) {
                return value
                    .replace(/[۰-۹]/g, function (digit) {
                        return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit));
                    })
                    .toLowerCase();
            }

            function filterUsers() {
                const query = normalizeDigits(searchInput.value.trim());
                let visibleCount = 0;

                rows.forEach(function (row) {
                    const haystack = normalizeDigits(row.textContent || '');
                    const isVisible = query === '' || haystack.includes(query);
                    row.hidden = !isVisible;

                    if (isVisible) {
                        visibleCount++;
                    }
                });

                if (emptyRow) {
                    emptyRow.hidden = visibleCount !== 0;
                }

                if (userCount) {
                    if (query === '') {
                        userCount.textContent = totalUsers.toLocaleString('fa-IR') + ' کاربر';
                    } else {
                        userCount.textContent = visibleCount.toLocaleString('fa-IR') + ' از ' + totalUsers.toLocaleString('fa-IR') + ' کاربر';
                    }
                }
            }

            searchInput.addEventListener('input', filterUsers);
        })();
    </script>
</body>

</html>
