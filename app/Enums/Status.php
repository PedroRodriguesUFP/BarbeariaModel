<?php

namespace App\Enums;

/**
 * Estado de uma marcação, do pedido à conclusão.
 */
enum Status: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
}
