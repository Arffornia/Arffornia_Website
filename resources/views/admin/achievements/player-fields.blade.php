<div class="ui-field">
    <label for="{{ $prefix }}-player">{{ __('achievements_admin.player') }}</label>
    <input class="ui-input" type="text" id="{{ $prefix }}-player" name="player" required autocomplete="off" value="{{ old('player') }}">
    @error('player')<p class="ui-field__error">{{ $message }}</p>@enderror
</div>
@if (count($levels) > 1)
    <div class="ui-field">
        <label for="{{ $prefix }}-level">{{ __('achievements_admin.stats.level') }}</label>
        <select class="ui-input" id="{{ $prefix }}-level" name="level">
            @foreach ($levels as $level)
                <option value="{{ $level['level'] }}" @selected($all ? $loop->first : $loop->last)>{{ $all ? __('achievements_admin.from_level', ['level' => \App\Achievements\AchievementDocument::roman($level['level'])]) : __('achievements_admin.up_to_level', ['level' => \App\Achievements\AchievementDocument::roman($level['level'])]) }}</option>
            @endforeach
        </select>
    </div>
@elseif ($all)
    <input type="hidden" name="level" value="1">
@endif
<div class="ui-field">
    <label for="{{ $prefix }}-reason">{{ __('achievements_admin.reason') }}</label>
    <input class="ui-input" type="text" id="{{ $prefix }}-reason" name="reason" required minlength="3" maxlength="255" value="{{ old('reason') }}">
    @error('reason')<p class="ui-field__error">{{ $message }}</p>@enderror
</div>
