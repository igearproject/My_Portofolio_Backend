<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Contact Email
    |--------------------------------------------------------------------------
    |
    | Only this address may be used as the recipient of a contact message.
    | This prevents the public message endpoint from being abused to send
    | arbitrary content to any address (spam / phishing).
    |
    */

    'contact_email' => env('CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'hello@example.com')),

];
