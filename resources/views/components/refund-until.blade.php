@props(['until'])
{{ __('wardrobe.refund.until', ['until' => $until->copy()->setTimezone('Europe/Paris')->locale(app()->getLocale())->isoFormat(__('wardrobe.refund.until_format'))]) }}
