<?php

/*
 * «البوابات الأكاديمية» (PD-038). Today every link is local: `{APP_URL}/p/{school code}/student|teacher`.
 * When the project goes to the server, each portal can get its own address (e.g. https://learn.example.com) by
 * setting PORTAL_STUDENT_LINK / PORTAL_TEACHER_LINK in .env — the links page then shows and copies those instead.
 * PORTAL_BASE_URL replaces only the host of the local links (e.g. the computer's address on the school network,
 * http://192.168.1.10, so phones on the same Wi-Fi can open them).
 */
return [
    'base_url' => env('PORTAL_BASE_URL'),

    'links' => [
        'student' => env('PORTAL_STUDENT_LINK'),
        'teacher' => env('PORTAL_TEACHER_LINK'),
    ],

    // The cookie that keeps «تذكّر هذا الجهاز» (one per portal; HttpOnly, encrypted, SameSite=Lax).
    'device_cookie' => 'sis_portal_device_',
];
