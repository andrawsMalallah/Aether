<?php

namespace App\Enums;

/** Changes to an administrator that all administrators are told about by email. */
enum AdministratorChange
{
    case Created;
    case Suspended;
    case Restored;

    public function subject(): string
    {
        return match ($this) {
            self::Created => 'Aether has a new administrator',
            self::Suspended => 'An Aether administrator was suspended',
            self::Restored => 'An Aether administrator was restored',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Created => 'A new administrator account was made. It can open the administration of Aether once its owner has set it up.',
            self::Suspended => 'An administrator was suspended and can no longer sign in to Aether.',
            self::Restored => 'A suspended administrator can open the administration of Aether again.',
        };
    }
}
