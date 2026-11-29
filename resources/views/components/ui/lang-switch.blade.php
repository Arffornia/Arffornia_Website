{{-- EN/FR switch: POSTs the choice (CSRF protected), stored in the `locale` cookie; works without JavaScript. --}}
<form {{ $attributes->merge(['class' => 'ui-lang']) }} action="{{ route('locale.switch') }}" method="POST" aria-label="{{ __('common.language') }}">
    @csrf
    @foreach (\App\Http\Middleware\SetLocale::supported() as $supportedLocale)
        <button type="submit" name="locale" value="{{ $supportedLocale }}" lang="{{ $supportedLocale }}"
            title="{{ __('common.languages.' . $supportedLocale) }}" aria-pressed="{{ app()->getLocale() === $supportedLocale ? 'true' : 'false' }}">{{ strtoupper($supportedLocale) }}</button>
    @endforeach
</form>
