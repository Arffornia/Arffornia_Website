<?php

// The journal of an evening (`evening:journal`, /admin/journal): pasted in the group's chat the next day, so plain text.
return [
    'title' => 'Journal of :day',
    'day_format' => 'dddd D MMMM',
    'goals' => '{1} :count rocket launched, one goal delivered: :goals.|[2,*] :count rockets launched, one for each goal delivered: :goals.',
    'goals_among' => '{1} :count rocket launched, one goal delivered: :goals.|[2,*] :count rockets launched, one for each goal delivered, among them :goals.',
    'thanks' => ' Thanks to :names.',
    'record' => ' That is a record: never so many in one evening.',
    'stage' => 'stage :stage opened by :name',
    'stage_first' => 'stage :stage opened by :name, a first on the server',
    'contract' => 'Contract of the week completed together: “:name”.',
    'first_times' => '{1} Badge won for the first time on the server: :badges.|[2,*] Badges won for the first time on the server: :badges.',
    'badge' => '“:name” (:description)',
    'badge_by' => ' by :name',
    'accident' => 'Small accident: someone took a long fall. We will not say who.',
    'quiet' => 'A quiet evening, nothing to tell this time.',
    'next' => 'For next time: :goal.',

    'invalid_time' => 'Write the date and time like this: 2026-12-28 20:00.',
    'invalid_length' => 'The end must come after the start, at most :hours hours later.',

    'page' => [
        'title' => 'Evening journal',
        'lead' => 'A few true sentences about the evening, to paste in the group’s chat. Nothing is sent from here.',
        'from' => 'Start',
        'to' => 'End',
        'zone' => 'Paris time. Change nothing for yesterday evening.',
        'show' => 'Write the journal',
        'copy' => 'Copy',
        'copied' => 'Copied',
        'text_in' => ['en' => 'In English', 'fr' => 'In French'],
    ],
];
