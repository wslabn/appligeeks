<?php
// Copy this file to config.php on the server and fill in the real values.
// config.php is ignored by git and blocked from web access by .htaccess.
// Use an SMTP app password and a Twilio API key, not the main account secrets.
return [
    'smtp' => [
        'host'     => 'smtp.gmail.com',
        'port'     => 587,
        'user'     => '',
        'password' => '',
        'from'     => '',
        'from_name' => 'AppliGeeks Website',
        'to'       => 'support@appligeeks.com',
    ],
    'twilio' => [
        'account_sid'    => '',
        'auth_token'     => '',   // use api_key_* below instead when possible
        'api_key_sid'    => '',
        'api_key_secret' => '',
        'from_number'    => '',   // Twilio number used to place calls and send texts
        'notify_number'  => '',   // your number that receives website texts
        'call_twiml_url' => '',   // TwiML Bin URL played when the call connects
    ],
];
