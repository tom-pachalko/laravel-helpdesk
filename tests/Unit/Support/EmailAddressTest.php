<?php

use App\Support\EmailAddress;

it('trims whitespace and lowercases email addresses', function () {
    expect(EmailAddress::normalize("  Alice.Smith+Tag@Example.COM \t\n"))
        ->toBe('alice.smith+tag@example.com');
});
