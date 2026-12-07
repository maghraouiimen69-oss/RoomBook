<?php

namespace App\Enums;

/**
 * User roles used for authorization and token abilities.
 * Backed by a string so the value is stored/readable in the DB and JSON.
 */
enum UserRole: string
{
    case Admin = 'admin';
    case User = 'user';
}
