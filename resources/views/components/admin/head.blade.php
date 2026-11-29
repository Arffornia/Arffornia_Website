{{-- Admin page heading: the page head on the left, the page actions (named slot) on the right. --}}
@props(['title', 'lead' => null, 'actions' => null])

<div class="ui-admin-head">
    <x-ui.page-head :eyebrow="__('admin.eyebrow')" :title="$title" :lead="$lead" />
    @if ($actions)
        <div class="ui-admin-head__actions">{{ $actions }}</div>
    @endif
</div>
