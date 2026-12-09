<?php

namespace App\ClubUnio\Services;

use Illuminate\Validation\ValidationException;

final class ExpenseMatchValidationException extends ValidationException
{
    public string $errorCode;

    public static function forCode(string $code, string $message): self
    {
        $error = static::withMessages(['sfv_match_id' => $message]);
        $error->errorCode = $code;
        return $error;
    }
}
