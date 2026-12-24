<?php

namespace App\Http\Requests;

use App\Economy\PlayerAccess;
use App\Rules\JpegScreenshot;
use Illuminate\Foundation\Http\FormRequest;

/** A problem report relayed by the game server (docs/api/problem-reports.md). */
class StoreProblemReportRequest extends FormRequest
{
    public const MAX_ERROR_LINES = 20;

    private const RESOURCE_ID = 'regex:/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D';

    private const VERSION = 'regex:/^[\w.+-]+$/D';

    /** Only the game server: a player or an admin could otherwise report in someone else's name. */
    public function authorize(): bool
    {
        return PlayerAccess::isGameServer($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id' => ['required', 'string', 'uuid'],
            'player_uuid' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/D'],
            'message' => ['required', 'string', 'min:3', 'max:500', 'regex:/[\p{L}\p{N}]/u'],
            'context' => ['present', 'array'],
            'context.dimension' => ['nullable', 'string', 'max:128', self::RESOURCE_ID],
            'context.x' => ['nullable', 'integer', 'between:-30000000,30000000'],
            'context.y' => ['nullable', 'integer', 'between:-30000000,30000000'],
            'context.z' => ['nullable', 'integer', 'between:-30000000,30000000'],
            'context.held_item' => ['nullable', 'string', 'max:128', self::RESOURCE_ID],
            'context.target_block' => ['nullable', 'string', 'max:128', self::RESOURCE_ID],
            'context.target_position' => ['nullable', 'string', 'max:40', 'regex:/^-?\d{1,8} -?\d{1,8} -?\d{1,8}$/D'],
            'context.machine_state' => ['nullable', 'string', 'max:500'],
            'context.goal' => ['nullable', 'string', 'max:128', 'regex:/^[\w.:\/-]+$/D'],
            'context.server_mod_version' => ['nullable', 'string', 'max:64', self::VERSION],
            'context.client_mod_version' => ['nullable', 'string', 'max:64', self::VERSION],
            'context.launcher_version' => ['nullable', 'string', 'max:64', self::VERSION],
            'context.language' => ['nullable', 'string', 'max:16', 'regex:/^[a-z0-9_]+$/D'],
            'context.fps' => ['nullable', 'integer', 'between:0,10000'],
            'context.memory_used_mb' => ['nullable', 'integer', 'between:0,1048576'],
            'context.memory_max_mb' => ['nullable', 'integer', 'between:0,1048576'],
            'error_lines' => ['nullable', 'array', 'list', 'max:'.self::MAX_ERROR_LINES],
            'error_lines.*' => ['nullable', 'string', 'max:300'],
            'screenshot' => ['nullable', 'string', new JpegScreenshot],
        ];
    }
}
