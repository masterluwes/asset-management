<?php

return [
    'title' => 'Calendar',
    'intro' => 'What is due and what was done at :property, day by day. Choose a day to see its details.',
    'today' => 'Today',
    'previous' => 'Previous month',
    'next' => 'Next month',
    'show' => 'Show',
    'everything' => 'Everything',
    'kinds' => [
        'due' => 'Inspections due',
        'done' => 'Inspections done',
        'repair' => 'Sent for repair',
        'warranty' => 'Warranty ends',
        'records' => 'Asset records',
    ],
    // In a day's box, after the number.
    'short' => [
        'due' => 'due',
        'done' => 'inspected',
        'repair' => 'for repair',
        'warranty' => 'warranty',
        'records' => '{1} record|[2,*] records',
    ],
    'open_day' => ':kind on :date: :count',
    'nothing' => 'Nothing on this day.',
    'nothing_hint' => 'Choose another day, or show everything.',
    'choose_day' => 'Choose a day to see its details.',
    'empty_month' => 'Nothing in this month.',
    'late_hint' => 'Rooms that are late or were never inspected are listed today until someone inspects them.',
    'inspected_by' => 'Inspected by :name at :time',
    'sent_by' => 'Set by :name at :time',
    'warranty_hint' => 'Claim any repair before this date.',
    'actions' => [
        'registered' => '{1} 1 asset registered|[2,*] :count assets registered',
        'updated' => '{1} 1 asset edited|[2,*] :count edits',
        'moved' => '{1} 1 asset moved|[2,*] :count moves',
        'retired' => '{1} 1 asset retired|[2,*] :count assets retired',
        'reinstated' => '{1} 1 asset reinstated|[2,*] :count assets reinstated',
        'file_added' => '{1} 1 file added|[2,*] :count files added',
    ],
    'see_history' => 'See them in History',
];
