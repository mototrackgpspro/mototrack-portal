<?php

namespace Tobuli\Services\AmarTeam;

/**
 * A webhook request that can not be handled; the message is shown to the Amar Team user on the sale.
 */
class WebhookException extends \RuntimeException
{
    private $status;

    public function __construct(string $message, int $status = 422)
    {
        parent::__construct($message);

        $this->status = $status;
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
