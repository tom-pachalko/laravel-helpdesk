<?php

namespace App\Http\Requests\Concerns;

use App\Support\EmailAddress;

trait NormalizesEmailInput
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge([
                'email' => EmailAddress::normalize($email),
            ]);
        }
    }
}
