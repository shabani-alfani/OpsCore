<?php

namespace App\Http\Requests;

use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email_enabled' => $this->boolean('email_enabled'),
            'sms_enabled' => $this->boolean('sms_enabled'),
            'status' => 'pending',
            'recurrence' => $this->input('recurrence', 'none'),
        ]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'recipient_email' => [Rule::requiredIf(fn (): bool => $this->boolean('email_enabled')), 'nullable', 'email', 'max:255'],
            'recipient_phone' => [Rule::requiredIf(fn (): bool => $this->boolean('sms_enabled')), 'nullable', 'regex:/^\+[1-9]\d{7,29}$/'],
            'task_date' => ['required', 'date_format:Y-m-d'],
            'task_time' => ['required', 'date_format:H:i'],
            'deadline_date' => ['required', 'date_format:Y-m-d'],
            'deadline_time' => ['required', 'date_format:H:i'],
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
            'status' => ['required', Rule::in(Task::STATUSES)],
            'recurrence' => ['required', Rule::in(Task::RECURRENCES)],
            'repeat_interval' => [Rule::requiredIf(fn (): bool => $this->input('recurrence') !== 'none'), 'nullable', 'integer', 'min:1'],
            'repeat_until' => ['nullable', 'date_format:Y-m-d'],
            'email_enabled' => ['boolean'],
            'sms_enabled' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $timezone = config('tasks.timezone');
            $scheduledAt = Carbon::createFromFormat('Y-m-d H:i', $this->task_date.' '.$this->task_time, $timezone);
            $deadlineAt = Carbon::createFromFormat('Y-m-d H:i', $this->deadline_date.' '.$this->deadline_time, $timezone);

            if ($deadlineAt->lessThanOrEqualTo($scheduledAt)) {
                $validator->errors()->add('deadline_date', 'Deadline must be later than the task scheduled date/time.');
            }

            if ($this->recurrence !== 'none' && $this->filled('repeat_until')) {
                $repeatUntil = Carbon::createFromFormat('Y-m-d', $this->repeat_until, $timezone)->endOfDay();

                if ($repeatUntil->lessThan($scheduledAt)) {
                    $validator->errors()->add('repeat_until', 'Repeat until must be on or after the task scheduled date/time.');
                }
            }
        });
    }
}
