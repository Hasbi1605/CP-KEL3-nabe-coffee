<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AnalyticsFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'period' => ['nullable', 'integer', 'in:7,30'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function branchId(): ?int
    {
        $branchId = $this->validated('branch_id');

        return $branchId !== null ? (int) $branchId : null;
    }

    public function periodDays(): int
    {
        $period = $this->validated('period');

        return (int) $period === 30 ? 30 : 7;
    }

    public function heatmapDate(): string
    {
        $date = $this->validated('date');

        return is_string($date) && $date !== ''
            ? $date
            : today()->format('Y-m-d');
    }
}
