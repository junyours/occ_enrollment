<?php

/*
 * The SIS mobile app (sis-mobile-app). Its build number is a whole number
 * that goes up with every release (APP_BUILD in src/lib/appInfo.ts), sent
 * with every request in the X-App-Build header.
 */
return [

    // The newest build, for the app's "update available" notice.
    'latest_build' => (int) env('MOBILE_APP_LATEST_BUILD', 1),

    // The oldest build that may still use the API. Older ones are asked to update
    // (426 APP_UPDATE_REQUIRED), so an API version can be retired safely.
    'minimum_build' => (int) env('MOBILE_APP_MINIMUM_BUILD', 1),

    // Where to get the newest build, and what to say about it.
    'update_url' => env('MOBILE_APP_UPDATE_URL'),
    'update_message' => env('MOBILE_APP_UPDATE_MESSAGE', 'A new version of the SIS app is out.'),

    // Pages the app links to; a link left unset isn't shown.
    'links' => [
        'help' => env('MOBILE_APP_HELP_URL'),
        'privacy_policy' => env('MOBILE_APP_PRIVACY_URL'),
        'terms' => env('MOBILE_APP_TERMS_URL'),
    ],

];
