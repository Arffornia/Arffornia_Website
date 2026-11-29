@extends('admin.layout')

@section('title', __('admin.launcher.title'))

@section('extraHead')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.launcher.title')" :lead="__('admin.launcher.lead')" />

        @include('admin.partials.flash')

        <div class="ui-admin-split">
            <x-ui.panel as="form" lines class="ui-admin-form" action="{{ route('launcherImages.upload') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <h2 class="ui-h3">{{ __('admin.launcher.upload_title') }}</h2>

                <div class="ui-field">
                    <label for="launcher_file">{{ __('admin.launcher.launcher_file') }}</label>
                    <input class="ui-input" type="file" id="launcher_file" name="launcher_file" aria-describedby="launcher_file-hint @error('launcher_file') launcher_file-error @enderror" @error('launcher_file') aria-invalid="true" @enderror>
                    <p class="ui-field__hint" id="launcher_file-hint">{{ __('admin.launcher.launcher_file_hint') }}</p>
                    @error('launcher_file')
                        <p class="ui-field__error" id="launcher_file-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="ui-field">
                    <label for="player_name">{{ __('admin.launcher.player_name') }}</label>
                    <input class="ui-input" type="text" id="player_name" name="player_name" value="{{ old('player_name') }}" aria-describedby="player_name-hint @error('player_name') player_name-error @enderror" @error('player_name') aria-invalid="true" @enderror>
                    <p class="ui-field__hint" id="player_name-hint">{{ __('admin.launcher.player_name_hint') }}</p>
                    @error('player_name')
                        <p class="ui-field__error" id="player_name-error">{{ $message }}</p>
                    @enderror
                </div>

                <label class="ui-check" for="in_prod">
                    <input class="ui-switch" type="checkbox" role="switch" id="in_prod" name="in_prod" value="1" @checked(old('in_prod'))>
                    <span>{{ __('admin.launcher.in_prod') }}</span>
                </label>
                @error('in_prod')
                    <p class="ui-field__error">{{ $message }}</p>
                @enderror

                <div class="ui-admin-form__actions">
                    <x-ui.button type="submit">{{ __('admin.launcher.send') }}</x-ui.button>
                </div>
            </x-ui.panel>

            <x-ui.panel class="ui-admin-list">
                <h2 class="ui-h3 ui-admin-list__title">{{ __('admin.launcher.list_title') }} <span class="ui-tag">{{ $launcherImages->count() }}</span></h2>
                @if ($launcherImages->isEmpty())
                    <div class="ui-empty">
                        <x-ui.hex as="span"><x-ui.px-icon name="image" /></x-ui.hex>
                        <p>{{ __('admin.launcher.empty') }}</p>
                    </div>
                @else
                    <div class="ui-table-wrap images">
                        <table class="ui-table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('admin.launcher.name') }}</th>
                                    <th scope="col">{{ __('admin.launcher.player') }}</th>
                                    <th scope="col">{{ __('admin.launcher.date') }}</th>
                                    <th scope="col">{{ __('admin.launcher.in_prod_short') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($launcherImages as $launcherImage)
                                    <tr class="item">
                                        <td class="name">
                                            <a class="ui-admin-thumb" href="/{{ $launcherImage->path }}">
                                                <img src="/{{ $launcherImage->path }}" alt="" width="64" height="36" loading="lazy">
                                                <b>{{ basename($launcherImage->path) }}</b>
                                            </a>
                                        </td>
                                        <td class="is-dim">{{ $launcherImage->player_name ?: '—' }}</td>
                                        <td class="date is-dim">{{ $launcherImage->created_at }}</td>
                                        <td class="in_prod">
                                            <label class="ui-visually-hidden" for="prod-{{ $launcherImage->id }}">{{ __('admin.launcher.in_prod') }} · {{ basename($launcherImage->path) }}</label>
                                            <input type="checkbox" class="ui-switch prod-toggle-checkbox" role="switch" id="prod-{{ $launcherImage->id }}"
                                                data-id="{{ $launcherImage->id }}" {{ $launcherImage->in_prod ? 'checked' : '' }} />
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panel>
        </div>
    </div>
@endsection

@section('script')
    <script>
        window.AdminI18n = @json(__('admin.js'));
    </script>
    <script src="{{ asset('js/admin_launcher.js') }}" defer></script>
@endsection
