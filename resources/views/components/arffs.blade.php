@props(['value'])
{{ __('shop.arffs', ['count' => number_format((float) $value, 0, __('common.number.decimal'), __('common.number.thousands'))]) }}
