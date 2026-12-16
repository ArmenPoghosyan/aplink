<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Auth\EmailVerificationRequest as BaseEmailVerificationRequest;

class EmailVerificationRequest extends BaseEmailVerificationRequest
{
    /**
     * Determine if the link is the signed-in user's: it names the user by uuid.
     */
    public function authorize(): bool
    {
        return hash_equals((string) $this->user()->uuid, (string) $this->route('uuid'))
            && hash_equals(sha1($this->user()->getEmailForVerification()), (string) $this->route('hash'));
    }
}
