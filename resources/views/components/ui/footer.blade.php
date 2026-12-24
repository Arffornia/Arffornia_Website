<footer class="ui-footer">
    <div class="ui-wrap">
        <p>{{ __('common.copyright') }} · <span class="minecraft-disclaimer">{{ __('common.minecraft_disclaimer') }}</span></p>
        <nav aria-label="{{ __('common.footer_links') }}">
            <a href="{{ route('legal.notice') }}">{{ __('legal.footer.notice') }}</a>
            <a href="{{ route('legal.privacy') }}">{{ __('legal.footer.privacy') }}</a>
            <a href="{{ route('legal.terms') }}">{{ __('legal.footer.terms') }}</a>
            <a href="{{ route('play') }}">{{ __('play.footer') }}</a>
            <a href="{{ route('faq') }}">{{ __('faq.footer') }}</a>
        </nav>
    </div>
</footer>
