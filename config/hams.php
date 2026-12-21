<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Invite emails (TI2-174)
    |--------------------------------------------------------------------------
    |
    | Invites go only to addresses whose domain has a mail server. The check asks DNS, so it needs
    | an internet connection; the automated tests turn it off in phpunit.xml.
    |
    | Throwaway email services are always refused, a subdomain of one too.
    | shortcut: a short list of the best-known services, extend it when a new one turns up.
    |
    */

    'check_email_domains' => env('HAMS_CHECK_EMAIL_DOMAINS', true),

    'disposable_email_domains' => [
        '10minutemail.com',
        '20minutemail.com',
        'dispostable.com',
        'emailondeck.com',
        'fakeinbox.com',
        'getairmail.com',
        'getnada.com',
        'guerrillamail.com',
        'guerrillamail.net',
        'guerrillamail.org',
        'guerrillamailblock.com',
        'grr.la',
        'harakirimail.com',
        'mailcatch.com',
        'maildrop.cc',
        'mailinator.com',
        'mailnesia.com',
        'mintemail.com',
        'moakt.com',
        'mohmal.com',
        'mytemp.email',
        'sharklasers.com',
        'spamgourmet.com',
        'temp-mail.org',
        'tempail.com',
        'tempmail.com',
        'tempmailo.com',
        'tempr.email',
        'throwawaymail.com',
        'trashmail.com',
        'yopmail.com',
    ],

];
