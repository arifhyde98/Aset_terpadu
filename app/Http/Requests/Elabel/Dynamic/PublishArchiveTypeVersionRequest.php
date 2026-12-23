<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

class PublishArchiveTypeVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $fields = $this->input('schema_fields');
        if (is_array($fields)) {
            $filtered = array_values(array_filter($fields, static function ($row): bool {
                if (! is_array($row)) {
                    return false;
                }

                return trim((string) ($row['name'] ?? '')) !== '' || trim((string) ($row['label'] ?? '')) !== '';
            }));
            $this->merge(['schema_fields' => $filtered]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'schema_fields' => ['required', 'array', 'min:1', 'max:40'],
            'schema_fields.*.name' => ['required', 'string', 'max:64'],
            'schema_fields.*.label' => ['required', 'string', 'max:120'],
            'schema_fields.*.type' => ['required', 'string', 'max:30'],
            'schema_fields.*.required' => ['sometimes', 'boolean'],
            'schema_fields.*.options' => ['nullable'],
            'schema_fields.*.order' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'schema_fields.required' => 'Minimal satu kolom formulir wajib didefinisikan.',
            'schema_fields.min' => 'Minimal satu kolom formulir wajib didefinisikan.',
        ];
    }
}
