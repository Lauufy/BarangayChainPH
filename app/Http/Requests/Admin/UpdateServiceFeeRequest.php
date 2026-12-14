<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceFeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        $slug = $this->route('slug');
        abort_unless(isset(config('barangay_services.services')[$slug]), 404);

        return [
            $slug => ['bail', 'required', 'string', 'regex:/\\A[0-9]{1,10}(?:\\.[0-9]{1,2})?\\z/'],
            'revision' => ['required', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            '*.regex' => 'Enter a non-negative fee with up to 10 digits and two decimal places.',
            '*.required' => 'Enter a fee or use 0 for a free service.',
        ];
    }
}
