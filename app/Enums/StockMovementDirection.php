<?php

namespace App\Enums;

enum StockMovementDirection
{
    case Incoming;
    case Outgoing;
    case Either;
}
