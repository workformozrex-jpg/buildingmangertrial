<?php

/*
| Settings for the public website's "Available offices" page.
| Set these in .env.
*/
return [
    // Show the asking rent on the website. Off by default: visitors are asked to enquire.
    'show_rent' => (bool) env('WEBSITE_SHOW_RENT', false),

    // Statuses listed on the website. "in_process" offices are shown as "Available soon" when included.
    'statuses' => array_filter(explode(',', env('WEBSITE_STATUSES', 'available'))),
];
