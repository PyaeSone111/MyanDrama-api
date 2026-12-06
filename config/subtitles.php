<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Allowed subtitle language codes
    |--------------------------------------------------------------------------
    |
    | Myanmar uses "my" (not "mm"). Phase C can extend this list without
    | schema changes.
    |
    */
    'languages' => [
        'en' => 'English',
        'my' => 'မြန်မာ',
        'th' => 'ไทย',
        'zh' => '中文',
    ],

    /*
    |--------------------------------------------------------------------------
    | Languages offered in Phase A admin UI by default
    |--------------------------------------------------------------------------
    */
    'primary' => ['en', 'my'],

    'max_upload_kb' => 2048,

    /*
    |--------------------------------------------------------------------------
    | Push local SRT to Bunny after save (Phase C)
    |--------------------------------------------------------------------------
    */
    'push_to_bunny' => (bool) env('SUBTITLES_PUSH_TO_BUNNY', false),
];
