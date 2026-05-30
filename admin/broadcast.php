<?php

require_once 'auth.php';
$auth->requireAuth();

require_once __DIR__ . '/../config/bot.php';
require_once __DIR__ . '/../src/UserManager.php';
require_once __DIR__ . '/../src/BroadcastManager.php';
require_once __DIR__ . '/../src/BroadcastMediaUploader.php';
require_once __DIR__ . '/../src/JalaliDate.php';

$broadcastManager = new BroadcastManager();
$mediaUploader = new BroadcastMediaUploader();
$userManager = new UserManager();
$currentAdmin = $auth->user();
$pickerUsers = $userManager->getUsersForBroadcastPicker();

$message_status = '';
$flashType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_broadcast'])) {
    $caption = trim($_POST['message'] ?? '');
    $filter = $_POST['filter'] ?? 'all';
    $broadcastType = $_POST['broadcast_type'] ?? 'text';
    $selectedChatIds = array_values(array_unique(array_filter(array_map(
        'intval',
        $_POST['selected_chat_ids'] ?? []
    ))));

    if ($filter === 'selected' && $selectedChatIds === []) {
        $message_status = 'حداقل یک کاربر را انتخاب کنید.';
        $flashType = 'error';
    }

    $mediaType = 'text';
    $mediaPath = null;

    if ($broadcastType === 'text') {
        if ($caption === '') {
            $message_status = 'متن پیام نمی‌تواند خالی باشد.';
            $flashType = 'error';
        }
    } else {
        $uploadResult = $mediaUploader->resolveFromUpload($broadcastType, $_FILES);

        if (isset($uploadResult['error'])) {
            $message_status = $uploadResult['error'];
            $flashType = 'error';
        } else {
            $mediaType = $uploadResult['media_type'];
            $mediaPath = $uploadResult['media_path'];
        }
    }

    if ($message_status === '') {
        $result = $broadcastManager->createBroadcast(
            $caption,
            $filter,
            $mediaType,
            $mediaPath,
            $selectedChatIds
        );

        if ($result['broadcast_id']) {
            if ((int) $result['total_users'] === 0) {
                $message_status = 'هیچ کاربری برای ارسال پیام یافت نشد.';
                $flashType = 'error';
            } else {
                set_time_limit(0);
                $report = $broadcastManager->processBroadcast($result['broadcast_id']);

                if ($report === false) {
                    $message_status = 'ارسال ناموفق بود. فایل رسانه یا اتصال به API را بررسی کنید.';
                    $flashType = 'error';
                } else {
                    $typeLabel = $mediaType === 'photo' ? 'عکس' : ($mediaType === 'video' ? 'ویدیو' : 'متن');
                    $message_status = "پیام {$typeLabel} با موفقیت به {$report['sent']} کاربر ارسال شد. (خطا: {$report['failed']})";
                    $flashType = 'success';
                }
            }
        }
    }
}

$broadcasts = $broadcastManager->getAllBroadcasts(20);

$statusLabels = [
    'completed' => 'تکمیل شده',
    'processing' => 'در حال ارسال',
    'pending' => 'در انتظار',
    'failed' => 'ناموفق',
];

$filterLabels = [
    'all' => 'همه کاربران',
    'webinar' => 'وبینار',
    'gift' => 'هدیه',
    'coaching' => 'کوچینگ',
    'today' => 'امروز',
    'week' => 'هفته اخیر',
    'selected' => 'کاربران انتخابی',
];

$mediaTypeLabels = [
    'text' => 'متن',
    'photo' => 'عکس',
    'video' => 'ویدیو',
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ارسال پیام همگانی — مدیریت ربات</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>
    <div class="admin-container">
        <header class="admin-header">
            <div class="header-right">
                <h1>ارسال پیام همگانی</h1>
                <a href="index.php" class="btn btn-secondary btn-sm" style="align-self: flex-start; margin-top: 4px;">بازگشت به پنل</a>
            </div>
            <div class="header-actions">
                <span class="admin-info">مدیر: <?= htmlspecialchars($currentAdmin['full_name']) ?></span>
            </div>
        </header>

        <?php if ($message_status): ?>
            <div class="alert alert-<?= htmlspecialchars($flashType) ?>"><?= htmlspecialchars($message_status) ?></div>
        <?php endif; ?>

        <div class="form-container">
            <form method="post" enctype="multipart/form-data" id="broadcast-form">
                <div class="form-group">
                    <label>نوع پیام</label>
                    <select name="broadcast_type" id="broadcast_type">
                        <option value="text">فقط متن</option>
                        <option value="photo">عکس + توضیحات (کپشن)</option>
                        <option value="video">ویدیو + توضیحات (کپشن)</option>
                    </select>
                </div>

                <div class="form-group" id="media-file-group" hidden>
                    <label id="media-file-label">فایل</label>
                    <input type="file" name="media_file" id="media_file" accept="image/jpeg,image/png,image/webp">
                    <p class="form-hint" id="media-hint">فرمت‌های مجاز: JPG, PNG, WebP — حداکثر ۱۰ مگابایت</p>
                </div>

                <div class="form-group">
                    <label id="message-label">متن پیام</label>
                    <textarea
                        name="message"
                        id="message"
                        placeholder="متن یا توضیحات زیر عکس/ویدیو را اینجا بنویسید…"
                    ></textarea>
                    <p class="form-hint" id="caption-hint" hidden>این متن به‌عنوان کپشن زیر عکس یا ویدیو نمایش داده می‌شود (اختیاری).</p>
                </div>

                <div class="form-group">
                    <label>ارسال به</label>
                    <select name="filter" id="filter">
                        <option value="all">همه کاربران</option>
                        <option value="webinar">ثبت‌نام‌کنندگان وبینار</option>
                        <option value="gift">دریافت‌کنندگان هدیه</option>
                        <option value="coaching">درخواست‌دهندگان کوچینگ</option>
                        <option value="today">ثبت‌نامی‌های امروز</option>
                        <option value="week">ثبت‌نامی‌های هفته اخیر</option>
                        <option value="selected">کاربران انتخابی</option>
                    </select>
                </div>

                <div class="form-group user-picker" id="user-picker" hidden>
                    <div class="user-picker-header">
                        <label>انتخاب کاربران</label>
                        <span class="user-picker-count" id="selected-count">۰ کاربر انتخاب شده</span>
                    </div>

                    <?php if (empty($pickerUsers)): ?>
                        <p class="form-hint">هنوز کاربری در دیتابیس ثبت نشده است.</p>
                    <?php else: ?>
                        <input
                            type="search"
                            id="user-search"
                            class="user-search"
                            placeholder="جستجو بر اساس نام یا شماره…"
                        >

                        <div class="user-picker-actions">
                            <button type="button" class="btn btn-secondary btn-sm" id="select-all-users">انتخاب همه</button>
                            <button type="button" class="btn btn-secondary btn-sm" id="clear-all-users">لغو انتخاب</button>
                        </div>

                        <div class="user-picker-list" id="user-picker-list">
                            <?php foreach ($pickerUsers as $pickerUser): ?>
                                <?php
                                $displayName = $pickerUser['full_name'] ?: 'بدون نام';
                                $displayPhone = $pickerUser['phone'] ?: '—';
                                $displayService = $pickerUser['selected_service'] ?: '—';
                                ?>
                                <label
                                    class="user-picker-item"
                                    data-search="<?= htmlspecialchars(mb_strtolower($displayName . ' ' . $displayPhone)) ?>"
                                >
                                    <input
                                        type="checkbox"
                                        name="selected_chat_ids[]"
                                        value="<?= (int) $pickerUser['chat_id'] ?>"
                                        class="user-picker-checkbox"
                                    >
                                    <span class="user-picker-info">
                                        <strong><?= htmlspecialchars($displayName) ?></strong>
                                        <span dir="ltr"><?= htmlspecialchars($displayPhone) ?></span>
                                        <span class="badge badge-service"><?= htmlspecialchars($displayService) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <button
                    type="submit"
                    name="send_broadcast"
                    class="btn btn-primary"
                    onclick="return confirmBroadcast()"
                >شروع ارسال پیام</button>
            </form>
        </div>

        <div class="section-header">
            <h2>تاریخچه پیام‌های ارسالی</h2>
        </div>

        <div class="table-container">
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>تاریخ</th>
                            <th>نوع</th>
                            <th>متن / کپشن</th>
                            <th>هدف</th>
                            <th>وضعیت</th>
                            <th>آمار (موفق / کل)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($broadcasts)): ?>
                            <tr>
                                <td colspan="6" class="table-empty">هنوز پیامی ارسال نشده است.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($broadcasts as $b): ?>
                                <?php
                                $status = $b['status'];
                                $badgeClass = $status === 'completed'
                                    ? 'completed'
                                    : ($status === 'processing' ? 'processing' : ($status === 'failed' ? 'pending' : 'pending'));
                                $statusLabel = $statusLabels[$status] ?? $status;
                                $filterLabel = BroadcastManager::formatTargetFilterLabel($b, $filterLabels);
                                $typeKey = $b['media_type'] ?? 'text';
                                $typeLabel = $mediaTypeLabels[$typeKey] ?? $typeKey;
                                $preview = $b['message'] ?? '';
                                if ($preview === '' && $typeKey !== 'text') {
                                    $preview = '— (بدون کپشن)';
                                }
                                ?>
                                <tr>
                                    <td style="white-space: nowrap; color: var(--text-muted); font-size: 0.8rem;"><?= htmlspecialchars(JalaliDate::format($b['created_at'])) ?></td>
                                    <td><span class="badge badge-service"><?= htmlspecialchars($typeLabel) ?></span></td>
                                    <td title="<?= htmlspecialchars($b['message'] ?? '') ?>">
                                        <?= htmlspecialchars(mb_substr($preview, 0, 50)) ?><?= mb_strlen($preview) > 50 ? '…' : '' ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-service"><?= htmlspecialchars($filterLabel) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= $badgeClass ?>"><?= htmlspecialchars($statusLabel) ?></span>
                                    </td>
                                    <td>
                                        <strong style="color: var(--text);"><?= number_format((int) $b['sent_count']) ?></strong>
                                        <span style="color: var(--text-muted);">از <?= number_format((int) $b['total_users']) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const typeSelect = document.getElementById('broadcast_type');
        const mediaGroup = document.getElementById('media-file-group');
        const mediaInput = document.getElementById('media_file');
        const mediaLabel = document.getElementById('media-file-label');
        const mediaHint = document.getElementById('media-hint');
        const messageInput = document.getElementById('message');
        const messageLabel = document.getElementById('message-label');
        const captionHint = document.getElementById('caption-hint');
        const filterSelect = document.getElementById('filter');
        const userPicker = document.getElementById('user-picker');
        const userSearch = document.getElementById('user-search');
        const selectedCount = document.getElementById('selected-count');
        const selectAllBtn = document.getElementById('select-all-users');
        const clearAllBtn = document.getElementById('clear-all-users');

        function updateSelectedCount() {
            if (!selectedCount) {
                return;
            }

            const checked = document.querySelectorAll('.user-picker-checkbox:checked').length;
            selectedCount.textContent = checked.toLocaleString('fa-IR') + ' کاربر انتخاب شده';
        }

        function updateFilterForm() {
            if (!filterSelect || !userPicker) {
                return;
            }

            const isSelected = filterSelect.value === 'selected';
            userPicker.hidden = !isSelected;
        }

        function filterUserList() {
            if (!userSearch) {
                return;
            }

            const query = userSearch.value.trim().toLowerCase();
            document.querySelectorAll('.user-picker-item').forEach(function (item) {
                const haystack = item.getAttribute('data-search') || '';
                item.hidden = query !== '' && !haystack.includes(query);
            });
        }

        function setAllVisibleUsers(checked) {
            document.querySelectorAll('.user-picker-item:not([hidden]) .user-picker-checkbox').forEach(function (checkbox) {
                checkbox.checked = checked;
            });
            updateSelectedCount();
        }

        function updateBroadcastForm() {
            const type = typeSelect.value;

            if (type === 'text') {
                mediaGroup.hidden = true;
                mediaInput.removeAttribute('required');
                messageInput.setAttribute('required', 'required');
                messageLabel.textContent = 'متن پیام';
                captionHint.hidden = true;
            } else {
                mediaGroup.hidden = false;
                mediaInput.setAttribute('required', 'required');
                messageInput.removeAttribute('required');

                if (type === 'photo') {
                    mediaLabel.textContent = 'فایل عکس';
                    mediaInput.accept = 'image/jpeg,image/png,image/webp';
                    mediaHint.textContent = 'فرمت‌های مجاز: JPG, PNG, WebP — حداکثر ۱۰ مگابایت';
                } else {
                    mediaLabel.textContent = 'فایل ویدیو';
                    mediaInput.accept = 'video/mp4,video/quicktime';
                    mediaHint.textContent = 'فرمت‌های مجاز: MP4, MOV — حداکثر ۵۰ مگابایت';
                }

                messageLabel.textContent = 'توضیحات (کپشن)';
                captionHint.hidden = false;
            }
        }

        function confirmBroadcast() {
            const type = typeSelect.value;
            const labels = { text: 'متن', photo: 'عکس', video: 'ویدیو' };

            if (filterSelect && filterSelect.value === 'selected') {
                const checked = document.querySelectorAll('.user-picker-checkbox:checked').length;
                if (checked === 0) {
                    alert('حداقل یک کاربر را انتخاب کنید.');
                    return false;
                }
            }

            return confirm('آیا از ارسال پیام ' + labels[type] + ' برای کاربران انتخاب‌شده اطمینان دارید؟');
        }

        typeSelect.addEventListener('change', updateBroadcastForm);
        if (filterSelect) {
            filterSelect.addEventListener('change', updateFilterForm);
        }
        if (userSearch) {
            userSearch.addEventListener('input', filterUserList);
        }
        if (selectAllBtn) {
            selectAllBtn.addEventListener('click', function () {
                setAllVisibleUsers(true);
            });
        }
        if (clearAllBtn) {
            clearAllBtn.addEventListener('click', function () {
                setAllVisibleUsers(false);
            });
        }
        document.querySelectorAll('.user-picker-checkbox').forEach(function (checkbox) {
            checkbox.addEventListener('change', updateSelectedCount);
        });

        updateBroadcastForm();
        updateFilterForm();
        updateSelectedCount();
    </script>
</body>

</html>
