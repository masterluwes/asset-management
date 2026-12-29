<?php

return [
    'title' => 'Alerts',
    'new_count' => 'Alerts, :count new',
    'intro' => 'Problems to repair and repairs to check.',
    'none' => 'No alerts yet.',
    'none_hint' => 'You get one when a problem is reported or a repair is fixed.',
    'open' => 'Open in HAMS',
    'new' => 'New',
    'problems' => '{1} 1 problem|[2,*] :count problems',
    'kinds' => [
        'reported' => ':name reported a problem.',
        'reopened' => ':name checked the repair. It is still broken.',
        'fixed' => ':name marked it as fixed. Please check it.',
        'fixed_nobody' => ':name marked it as fixed.',
    ],
    // A Property Admin gets the alert when no account of the property does this work.
    'nobody' => [
        'maintenance' => 'You have no active Maintenance account. Add a Maintenance account so it can be repaired.',
        'staff' => 'You have no active Staff account. Inspect the room to check the repair, or add a Staff account.',
    ],
];
