<?php

namespace App\Http\Requests;

use App\Support\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The answer an admin gives to a problem or crash report; its author reads both fields on /reports. */
class AnswerReportRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ReportStatus::class)],
            'staff_reply' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array{status: string, staff_reply: string|null} */
    public function answer(): array
    {
        return ['status' => $this->validated('status'), 'staff_reply' => $this->validated('staff_reply')];
    }
}
