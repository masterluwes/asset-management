{{-- What one entry of the asset's timeline is called: "Marked Defective", "Moved from ... to ...", "Edited". --}}
{{ match (true) {
    $event->kind === 'inspection' => trans('hams/assets.marked', ['result' => trans('hams/inspections.results.'.$event->result)]),
    $event->action === 'moved' && filled($event->summary) => $event->summary,
    default => trans('hams/assets.actions.'.$event->action),
} }}
