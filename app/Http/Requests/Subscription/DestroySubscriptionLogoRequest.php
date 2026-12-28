<?php

namespace App\Http\Requests\Subscription;

use Illuminate\Foundation\Http\FormRequest;

class DestroySubscriptionLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->roles()->exists();
    }

    public function rules(): array
    {
        return [];
    }
}
