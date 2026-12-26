<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Falha ao falar com a API do Google Calendar (pedido, token ou rede).
 */
class GoogleCalendarApiException extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
