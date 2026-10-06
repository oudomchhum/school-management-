<?php
/**
 * config/sms.php — SMS SERVICE settings (the "SMS Service" box at the
 * bottom-right of the architecture diagram).
 *
 * The system is SMS-gateway-neutral. Pick a driver:
 *   'log'             (DEFAULT, zero config) — every message is written to
 *                     storage/logs/sms.log so you can review exactly what
 *                     "would have been" sent.
 *   'twilio'          — real delivery via Twilio Programmable SMS (REST + cURL).
 *   'africastalking'  — real delivery via Africa's Talking SMS (REST + cURL).
 *
 * Set enabled => true only once a driver + credentials are in place.
 */

return [
    'enabled'    => false,                     // master switch
    'driver'     => 'log',                     // log | twilio | africastalking
    'from'       => 'IELS',                    // sender ID / from-number label

    // Country code prepended to numbers stored without one, e.g. the
    // local format "0772 123 456" → "+256772123456". Digits only (no
    // leading '+' or zeros). Numbers already starting with '+' or '00'
    // are treated as international and left untouched.
    'default_country_code' => '256',

    // Twilio (driver = 'twilio')
    'twilio' => [
        'account_sid'   => '',
        'auth_token'    => '',
        'from_number'   => '',
    ],

    // Africa's Talking (driver = 'africastalking')
    'africastalking' => [
        'username'  => 'sandbox',
        'api_key'   => '',
        'sender_id' => '',
    ],
];
