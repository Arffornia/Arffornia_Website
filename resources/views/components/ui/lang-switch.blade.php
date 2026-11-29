{{--
    EN/FR switch: POSTs the choice (CSRF protected), stored in the `locale` cookie; works without JavaScript.
    Without a session (error pages of unmatched URLs) there is no CSRF token, so it reloads the page with
    `?locale=` instead.
--}}
@php($hasSession = request()->hasSession())
<form {{ $attributes->merge(['class' => 'ui-lang']) }} action="{{ $hasSession ? route('locale.switch') : url()->current() }}" method="{{ $hasSession ? 'POST' : 'GET' }}" aria-label="{{ __('common.language') }}">
    @if ($hasSession)
        @csrf
    @endif
    @foreach (\App\Http\Middleware\SetLocale::supported() as $supportedLocale)
        <button type="submit" name="locale" value="{{ $supportedLocale }}" lang="{{ $supportedLocale }}"
            title="{{ __('common.languages.' . $supportedLocale) }}" aria-pressed="{{ app()->getLocale() === $supportedLocale ? 'true' : 'false' }}">{{ strtoupper($supportedLocale) }}</button>
    @endforeach
</form>
