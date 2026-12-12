<?php

namespace App\ErpApi\Support;

class ErpApiException extends \Exception
{
    /** @var string */
    public $errorCode;
    /** @var int */
    public $status;
    /** @var array */
    public $headers;

    public function __construct(string $errorCode, string $message, int $status = 400, array $headers = [])
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->status    = $status;
        $this->headers   = $headers;
    }

    public function render()
    {
        return response()->json([
            'error' => [
                'code'    => $this->errorCode,
                'message' => $this->getMessage(),
            ],
        ], $this->status, $this->headers);
    }
}
