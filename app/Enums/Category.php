<?php

namespace App\Enums;

/**
 * Categoria de um serviço (filtro na listagem de serviços).
 */
enum Category: string
{
    case Hair = 'hair';
    case Beard = 'beard';
    case HairAndBeard = 'hair and beard';
    case Fade = 'fade';
    case Coloring = 'coloring';
}
