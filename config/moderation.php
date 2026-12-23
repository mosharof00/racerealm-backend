<?php

return [
    // Open reports from this many different people take a post out of every
    // feed until an admin reviews it. 0 turns automatic hiding off.
    'auto_hide_post_after_reports' => (int) env('MODERATION_AUTO_HIDE_REPORTS', 3),
];
