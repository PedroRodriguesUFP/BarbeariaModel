<?php

namespace App\Enums;

/**
 * Papel de um utilizador: define o que pode ver e fazer na aplicação.
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Barber = 'barber';
    case Client = 'client';
}