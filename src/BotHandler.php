<?php

/**
 * Bot Handler Class
 */

class BotHandler
{
    private UserManager $userManager;
    private SessionStore $sessionStore;
    private int $chatId;
    private ?array $user;
    private ?array $session;

    private const WAITING_STEPS = [
        'waiting_fullname',
        'waiting_phone',
        'waiting_income',
        'waiting_employment',
    ];

    public function __construct(int $chatId)
    {
        $this->chatId = $chatId;
        $this->userManager = new UserManager();
        $this->sessionStore = new SessionStore();
        $this->user = $this->userManager->getUser($chatId);
        $this->session = $this->sessionStore->get($chatId);
    }

    public function handleMessage(array $message): void
    {
        $text = $message['text'] ?? '';

        if ($text === '/start') {
            $this->handleStart($message);
            return;
        }

        if (isset($message['contact'])) {
            $this->handleContact($message['contact']);
            return;
        }

        if ($this->isInProgress()) {
            $this->handleStep($text);
            return;
        }

        $this->sendMessage(WELCOME_MESSAGE, MessageBuilder::mainMenu());
    }

    public function handleCallback(array $callback): void
    {
        $data = $callback['data'];
        $from = $callback['from'] ?? null;

        if (strpos($data, 'service_') === 0) {
            $service = str_replace('service_', '', $data);
            $this->handleServiceSelection($service, $from);
        } elseif (strpos($data, 'employment_') === 0) {
            $status = str_replace('employment_', '', $data);
            $this->handleEmploymentStatus($status);
        } elseif (strpos($data, 'income_') === 0) {
            $this->handleIncomeCallback($data);
        }

        $this->answerCallbackQuery($callback['id']);
    }

    private function handleIncomeCallback(string $data): void
    {
        switch ($data) {
            case 'income_less_30':
                $incomeText = 'کمتر از ۳۰ میلیون تومان';
                break;
            case 'income_30_60':
                $incomeText = 'بین ۳۰ تا ۶۰ میلیون تومان';
                break;
            case 'income_more_60':
                $incomeText = 'بیش از ۶۰ میلیون تومان';
                break;
            default:
                return;
        }

        $this->handleIncome($incomeText);
    }

    private function handleStart(array $message): void
    {
        $from = $message['from'];
        $this->session = $this->sessionStore->create(
            $this->chatId,
            $from['username'] ?? null,
            $from['first_name'] ?? null,
            $from['last_name'] ?? null
        );

        $this->sendMessage(WELCOME_MESSAGE, MessageBuilder::mainMenu());
    }

    private function handleServiceSelection(string $service, ?array $from = null): void
    {
        if (!in_array($service, ['webinar', 'gift', 'coaching'], true)) {
            return;
        }

        $serviceNames = [
            'webinar' => 'وبینار',
            'gift' => 'هدیه',
            'coaching' => 'کوچینگ و مشاوره',
        ];

        $serviceFa = $serviceNames[$service] ?? $service;
        $existing = $this->userManager->getUserService($this->chatId, $service);

        if ($existing && $existing['status'] === 'completed') {
            $this->sendMessage("*⚠️ شما قبلاً در سرویس «{$serviceFa}» ثبت نام کرده‌اید.*");
            $this->sendMessage(
                "*لطفاً یکی از خدمات زیر را انتخاب کنید:*",
                MessageBuilder::mainMenu()
            );
            return;
        }

        $this->ensureSession($from);

        $this->updateSession([
            'selected_service' => $service,
            'current_step' => 'waiting_fullname',
            'full_name' => null,
            'phone' => null,
            'employment_status' => null,
            'monthly_income' => null,
        ]);

        $this->sendMessage(
            "*لطفاً نام و نام خانوادگی خود را وارد کنید:*",
            MessageBuilder::removeKeyboard()
        );
    }

    private function handleContact(array $contact): void
    {
        if (!$this->isInProgress()) {
            return;
        }

        if ($this->savePhone($contact['phone_number'])) {
            $this->afterPhoneCollected();
        }
    }

    private function handleStep(string $text): void
    {
        if (!$this->session) {
            return;
        }

        switch ($this->session['current_step']) {
            case 'waiting_fullname':
                $this->handleFullName($text);
                break;

            case 'waiting_phone':
                $this->handlePhoneText($text);
                break;

            case 'waiting_income':
                $this->handleIncome($text);
                break;

            case 'waiting_employment':
                $this->handleEmploymentStatus($text);
                break;

            default:
                $this->sendMessage(
                    "*لطفاً از منوی زیر یکی از خدمات را انتخاب کنید:*",
                    MessageBuilder::mainMenu()
                );
                break;
        }
    }

    private function handlePhoneText(string $text): void
    {
        if ($this->savePhone($text)) {
            $this->afterPhoneCollected();
        }
    }

    private function savePhone(string $rawPhone): bool
    {
        $phone = PhoneNormalizer::normalizeIran($rawPhone);

        if (!PhoneNormalizer::isValidIranMobile($phone)) {
            $this->sendMessage(
                "*شماره تماس وارد شده معتبر نیست. لطفاً شماره صحیح (مثلاً 09302365110) را وارد کنید یا از دکمه ارسال شماره استفاده کنید.*"
            );
            return false;
        }

        $this->updateSession(['phone' => $phone]);
        return true;
    }

    private function afterPhoneCollected(): void
    {
        $service = $this->session['selected_service'] ?? null;

        if ($service === 'webinar') {
            $this->completeWebinar();
        } elseif ($service === 'gift') {
            $this->completeGift();
        } elseif ($service === 'coaching') {
            $this->askEmploymentStatus();
        }
    }

    private function handleFullName(string $fullName): void
    {
        $fullName = trim($fullName);

        if ($fullName === '') {
            $this->sendMessage("*لطفاً نام و نام خانوادگی معتبر وارد کنید:*");
            return;
        }

        $this->updateSession([
            'full_name' => $fullName,
            'current_step' => 'waiting_phone',
        ]);

        $this->sendMessage(
            "*✅ نام شما ثبت شد.\n\nلطفاً شماره تماس خود را وارد کنید یا با دکمه زیر ارسال نمایید:*",
            MessageBuilder::requestContact()
        );
    }

    private function completeWebinar(): void
    {
        if (!$this->persistRegistration('webinar_completed')) {
            $this->sendMessage("*خطا در ثبت اطلاعات. لطفاً دوباره تلاش کنید.*");
            return;
        }

        $message = "*✅ ثبت نام شما در وبینار تکمیل شد\!*\n\n";
        $message .= "*🔗 توضیحات و دریافت لینک:*\n" . WEBINAR_LINK . "\n";
        $message .= "*🕐 زمان شروع:* " . WEBINAR_TIME;

        $this->sendMessage($message);
        $this->removeReplyKeyboard();
        $this->sendMessage(
            "*برای استفاده از خدمات دیگر، یکی را انتخاب کنید:*",
            MessageBuilder::mainMenu()
        );
    }

    private function completeGift(): void
    {
        if (!$this->persistRegistration('gift_completed')) {
            $this->sendMessage("*خطا در ثبت اطلاعات. لطفاً دوباره تلاش کنید.*");
            return;
        }

        $message = "*✅ هدیه شما آماده است!\n\n*";
        $message .= "*🎁 لینک پیام دوره رایگان:*\n" . GIFT_CHANNEL;

        $this->sendMessage($message);
        $this->removeReplyKeyboard();
        $this->sendMessage(
            "*برای استفاده از خدمات دیگر، یکی را انتخاب کنید:*",
            MessageBuilder::mainMenu()
        );
    }

    private function askEmploymentStatus(): void
    {
        $this->updateSession(['current_step' => 'waiting_employment']);

        $this->sendMessage(
            "*لطفاً وضعیت شغلی خود را انتخاب کنید:*",
            MessageBuilder::employmentStatus()
        );
    }

    private function handleEmploymentStatus(string $status): void
    {
        if (!$this->isInProgress()) {
            return;
        }

        $this->updateSession(['employment_status' => $status]);

        if ($status === 'employee' || $status === 'business') {
            $this->updateSession(['current_step' => 'waiting_income']);
            $this->sendMessage(
                "*لطفاً بازه درآمد ماهانه خود را انتخاب کنید یا مبلغ دقیق را تایپ کنید:*",
                MessageBuilder::incomeRanges()
            );
        } else {
            $this->completeCoaching();
        }
    }

    private function handleIncome(string $income): void
    {
        $income = trim($income);

        if ($income === '') {
            $this->sendMessage("*لطفاً مقدار یا بازه درآمد خود را وارد کنید:*");
            return;
        }

        $this->updateSession(['monthly_income' => $income]);
        $this->completeCoaching();
    }

    private function completeCoaching(): void
    {
        if (!$this->persistRegistration('coaching_completed')) {
            $this->sendMessage("*خطا در ثبت اطلاعات. لطفاً دوباره تلاش کنید.*");
            return;
        }

        $this->sendMessage(CONTACT_MESSAGE, MessageBuilder::removeKeyboard());
        $this->sendMessage(
            "*برای استفاده از خدمات دیگر، یکی را انتخاب کنید:*",
            MessageBuilder::mainMenu()
        );
    }

    private function persistRegistration(string $action): bool
    {
        if (!$this->session || empty($this->session['selected_service'])) {
            return false;
        }

        $saved = $this->userManager->persistCompletedRegistration($this->session);

        if (!$saved) {
            return false;
        }

        $this->userManager->logInteraction(
            $this->chatId,
            $action,
            ['service' => $this->session['selected_service']]
        );

        $this->sessionStore->delete($this->chatId);
        $this->session = null;
        $this->user = $this->userManager->getUser($this->chatId);

        return true;
    }

    private function ensureSession(?array $from = null): void
    {
        if ($this->session) {
            return;
        }

        $this->session = $this->sessionStore->create(
            $this->chatId,
            $from['username'] ?? null,
            $from['first_name'] ?? null,
            $from['last_name'] ?? null
        );
    }

    private function updateSession(array $fields): void
    {
        $this->ensureSession();

        foreach ($fields as $key => $value) {
            $this->session[$key] = $value;
        }

        $this->sessionStore->save($this->chatId, $this->session);
    }

    private function isInProgress(): bool
    {
        return $this->session !== null
            && in_array($this->session['current_step'], self::WAITING_STEPS, true);
    }

    private function sendMessage(string $text, ?array $replyMarkup = null): void
    {
        if ($text === '' && $replyMarkup === null) {
            return;
        }

        $data = [
            'chat_id' => $this->chatId,
            'text' => $text !== '' ? $text : "\u{200C}",
        ];

        if ($text !== '') {
            $data['parse_mode'] = 'Markdown';
        }

        if ($replyMarkup) {
            $data['reply_markup'] = json_encode($replyMarkup);
        }

        $this->apiRequest('sendMessage', $data);
    }

    private function removeReplyKeyboard(): void
    {
        $this->sendMessage("\u{200C}", MessageBuilder::removeKeyboard());
    }

    private function answerCallbackQuery(string $callbackId): void
    {
        $this->apiRequest('answerCallbackQuery', ['callback_query_id' => $callbackId]);
    }

    private function apiRequest(string $method, array $data): ?array
    {
        $ch = curl_init(API_URL . $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

        $result = curl_exec($ch);
        curl_close($ch);

        return json_decode((string) $result, true);
    }
}
