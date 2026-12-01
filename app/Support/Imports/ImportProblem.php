<?php

namespace App\Support\Imports;

use RuntimeException;

/** Something about an upload the user must fix; the message is shown to them as it is. */
class ImportProblem extends RuntimeException
{
    public function __construct(string $message, private int $status = 422)
    {
        parent::__construct($message);
    }

    /** 409 when the upload was already imported; 422 otherwise. */
    public function status(): int
    {
        return $this->status;
    }
}
