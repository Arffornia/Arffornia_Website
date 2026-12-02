{{-- Site notifications (resources/js/toasts.ts): the flashed ones (App\Support\Toast) and the ones scripts raise
     with window.arfToast(). Validation errors without an error toast of their own get a generic one. --}}
@php
    $toasts = array_values(session(\App\Support\Toast::SESSION_KEY, []));
    // 404s outside the web group have no session errors bag.
    if (isset($errors) && $errors->any() && ! in_array('error', array_column($toasts, 'type'), true)) {
        $toasts[] = ['type' => 'error', 'message' => __('toasts.form_errors')];
    }
    $typeIcons = ['success' => 'check', 'info' => 'info', 'warning' => 'warn', 'error' => 'cross', 'reward' => 'star'];
    $icons = array_unique([...array_values($typeIcons), 'trophy', 'key', 'vkey', 'lkey', 'crate']);
@endphp
<section class="arf-toasts" aria-label="{{ __('toasts.region') }}" data-arf-toasts
    data-labels="{{ json_encode(['types' => __('toasts.types'), 'close' => __('toasts.close')]) }}"
    data-type-icons="{{ json_encode($typeIcons) }}">
    <ol class="arf-toasts__list"></ol>
    <div class="ui-visually-hidden" aria-live="polite" aria-atomic="true" data-arf-toasts-polite></div>
    <div class="ui-visually-hidden" aria-live="assertive" aria-atomic="true" data-arf-toasts-assertive></div>

    <template data-arf-toast-template>
        <li class="arf-toast" tabindex="-1">
            <div class="arf-toast__card">
                <span class="arf-toast__icon"></span>
                <div class="arf-toast__text">
                    <p class="arf-toast__eyebrow"><span data-arf-toast-type></span><span class="arf-toast__count" hidden></span></p>
                    <p class="arf-toast__title" hidden></p>
                    <p class="arf-toast__message"></p>
                </div>
                <button type="button" class="arf-toast__close"><svg viewBox="0 0 10 10" shape-rendering="crispEdges" aria-hidden="true" focusable="false"><path d="M1 1h2v1h1v1h2V2h1V1h2v2H8v1H7v2h1v1h1v2H7V8H6V7H4v1H3v1H1V7h1V6h1V4H2V3H1z"/></svg></button>
                <span class="arf-toast__bar" aria-hidden="true"></span>
            </div>
        </li>
    </template>
    @foreach ($icons as $icon)
        <template data-arf-toast-icon="{{ $icon }}"><x-ui.px-icon :name="$icon" /></template>
    @endforeach
    @if ($toasts !== [])
        <script type="application/json" data-arf-toasts-initial>@json($toasts)</script>
    @endif
</section>
