<?php

/**
 * Message Builder Class
 */

class MessageBuilder
{

    public static function mainMenu()
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '📝 ثبت نام وبینار', 'callback_data' => 'service_webinar']
                ],
                [
                    ['text' => '🎁 دریافت هدیه', 'callback_data' => 'service_gift']
                ],
                [
                    ['text' => '💼 دریافت کوچینگ و مشاوره', 'callback_data' => 'service_coaching']
                ]
            ]
        ];
    }

    public static function employmentStatus()
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '👔 کارمند', 'callback_data' => 'employment_employee']
                ],
                [
                    ['text' => '💼 صاحب کسب و کار', 'callback_data' => 'employment_business']
                ],
                [
                    ['text' => '🔍 جویای کار', 'callback_data' => 'employment_jobseeker']
                ]
            ]
        ];
    }

    public static function requestContact()
    {
        return [
            'keyboard' => [
                [
                    ['text' => '📱 ارسال شماره تماس', 'request_contact' => true]
                ]
            ],
            'resize_keyboard' => true,
            'one_time_keyboard' => true
        ];
    }

    public static function incomeRanges()
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => 'کمتر از ۳۰ میلیون تومان', 'callback_data' => 'income_less_30']
                ],
                [
                    ['text' => 'بین ۳۰ تا ۶۰ میلیون تومان', 'callback_data' => 'income_30_60']
                ],
                [
                    ['text' => 'بیش از ۶۰ میلیون تومان', 'callback_data' => 'income_more_60']
                ]
            ]
        ];
    }

    public static function removeKeyboard()
    {
        return ['remove_keyboard' => true];
    }
}
